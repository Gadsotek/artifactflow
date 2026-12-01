<?php

declare(strict_types=1);

namespace App\Application\PassageRetrieval;

use App\Application\Mcp\Input\McpPassageSearchInput;
use App\Application\Mcp\McpRelationDetailsPayload;
use App\Application\Mcp\McpToolError;
use App\Application\Mcp\McpToolResult;
use App\Application\Mcp\McpWorkspaceListing;
use App\Application\Mcp\Output\McpPassageResults;
use App\Application\PageCatalog\ArtifactContentReader;
use App\Application\PageCatalog\PageAccess;
use App\Application\PageCatalog\PageRelationReadModel;
use App\Application\PageCatalog\PageSearch;
use App\Application\PageCatalog\PageVisibilityQuery;
use App\Application\Provenance\VersionGrounding;
use App\Models\IndexedPassage;
use App\Models\Page;
use App\Models\PageVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final readonly class PassageSearch
{
    private const int BATCH = 24;
    private const int BUDGET_MS = 2000;

    public function __construct(
        private PagePassageIndex $index,
        private PageVisibilityQuery $visibility,
        private PageSearch $catalog,
        private PageAccess $access,
        private ArtifactContentReader $reader,
        private McpWorkspaceListing $workspaces,
        private PassageSources $sources,
        private PageRelationReadModel $pageRelations,
        private McpRelationDetailsPayload $relationDetails,
    ) {
    }

    public function handle(User $actor, McpPassageSearchInput $input): McpToolResult
    {
        try {
            return DB::transaction(function () use ($actor, $input): McpToolResult {
                $deadline = hrtime(true) + self::BUDGET_MS * 1_000_000;
                // Bound the ranking statement itself, including a query with no candidates.
                $previousTimeout = DB::scalar("SELECT current_setting('statement_timeout')");
                DB::select("SELECT set_config('statement_timeout', ?, true)", [(string) self::BUDGET_MS]);
                $generation = $this->index->activeGeneration(lock: true);
                $result = $generation === null ? $this->unavailable() : $this->search($actor, $input, $generation, $deadline);
                DB::select("SELECT set_config('statement_timeout', ?, true)", [$previousTimeout]);

                return $result;
            });
        } catch (QueryException) {
            // A timeout discards all hits. QueryException can contain private query bindings.
            return $this->unavailable();
        }
    }

    private function search(User $actor, McpPassageSearchInput $input, int $generation, int $deadline): McpToolResult
    {
        $terms = new PassageSearchTerms($input->query);
        $termCount = $terms->count();
        $results = new McpPassageResults($termCount, $input->untrustedFormat, $input->includeLocator);
        if ($termCount === 0) {
            return McpToolResult::success($results);
        }
        $base = Page::query()
            ->join('page_versions as v', 'v.uid', '=', 'pages.current_version_uid')->whereColumn('v.page_uid', 'pages.uid')
            ->join('passage_sets', 'passage_sets.page_version_uid', '=', 'v.uid')
            ->join('passages as p', 'p.passage_set_uid', '=', 'passage_sets.uid')
            ->where('passage_sets.generation', $generation)->where('passage_sets.extractor_revision', PassageExtractor::REVISION)
            ->whereIn('pages.type', $this->sources->enabledTypes())
            ->where(static fn (Builder $eligible): Builder => $eligible
                ->where(fn (Builder $authored): Builder => $authored->whereIn('pages.type', PassageSources::AUTHORED)
                    ->whereColumn('passage_sets.source_hash', 'v.content_hash'))
                ->orWhere(fn (Builder $documents): Builder => $documents->whereIn('pages.type', PassageSources::DOCUMENTS)
                    ->whereNotNull('v.extracted_text')));

        $terms->restrict($base, min(2, $termCount));
        $visibility = $this->visibility->apply($base, $actor);
        $this->catalog->applyFilters($base, $input->filters, $visibility);
        $this->pageRelations->filter($actor, $base, $input->filters);
        if ($input->pageUid !== null) {
            $base->where('pages.uid', $input->pageUid);
        }

        $candidates = (clone $base)->select(['pages.uid', 'pages.workspace_uid', 'pages.owner_user_uid', 'pages.access_mode', 'pages.type', 'pages.current_version_uid', 'p.uid as passage_uid']);
        if ($input->filters->includeSuperseded && $this->pageRelations->hasConfirmedSuccessors()) {
            $candidates->selectSub($this->pageRelations->successorRank($actor), 'supersession_rank');
        } else {
            $candidates->selectRaw('NULL AS supersession_rank');
        }
        $ordered = $terms->rank($candidates, $input->maxPerPage);
        $seen = [];
        $perPage = [];
        foreach ($ordered->lazy(self::BATCH) as $candidate) {
            if (hrtime(true) >= $deadline) {
                return $this->unavailable();
            }
            $pageCount = $perPage[$candidate->uid] ?? 0;
            if ($pageCount >= $input->maxPerPage) {
                continue;
            }

            $id = $candidate->getAttribute('passage_uid');
            if (is_string($id) && !isset($seen[$id]) && $this->access->canView($actor, $candidate)) {
                $before = $results->count();
                if (!$this->collectWithinBudget($actor, $candidate, $id, $base, $results)) {
                    return McpToolResult::success($results);
                }
                if ($before !== $results->count()) {
                    $seen[$id] = true;
                    $perPage[$candidate->uid] = $pageCount + 1;
                }
                if ($results->count() === $input->limit) {
                    break;
                }
            }
        }

        return hrtime(true) >= $deadline ? $this->unavailable() : McpToolResult::success($results);
    }

    /**
     * @param Builder<Page> $base
     * @return bool Whether to keep collecting candidates
     */
    private function collectWithinBudget(User $actor, Page $candidate, string $id, Builder $base, McpPassageResults $results): bool
    {
        $version = PageVersion::query()->whereKey($candidate->current_version_uid)->where('page_uid', $candidate->uid)
            ->first(['uid', 'page_uid', 'version_number', 'content_storage_path', 'content_hash']);
        if (!$version instanceof PageVersion) {
            return true;
        }
        if (in_array($candidate->type, PassageSources::AUTHORED, true)) {
            // Authored locators refer to the exact retained source. Document
            // locators refer to the stored extraction and require no blob read.
            $source = $this->reader->read($version->content_storage_path);
            if ($source === null || hash('sha256', $source) !== $version->content_hash) {
                return true;
            }
        }

        $live = (clone $base)->where('p.uid', $id)->where('v.uid', $version->uid)
            ->whereRaw(PassageSources::CURRENT_HASH_MATCH);
        $page = (clone $live)->with('category:uid,name')->first([
            'pages.uid', 'pages.workspace_uid', 'pages.owner_user_uid', 'pages.access_mode', 'pages.title',
            'pages.type', 'pages.status', 'pages.metadata_revision', 'pages.preview_access_revision',
            'pages.document_date', 'pages.category_uid', 'pages.description', 'passage_sets.outcome',
        ]);
        $this->access->flushCache();
        if (!$page instanceof Page || !$this->access->canView($actor, $page)) {
            return true;
        }

        $paths = $this->workspaces->pathsFor($actor, [$page->workspace_uid]);

        // Catalog and access mutations advance these revisions. If either commits
        // after canView(), this final SELECT cannot materialize the old decision.
        $live->where('pages.preview_access_revision', $page->preview_access_revision)
            ->where('pages.metadata_revision', $page->metadata_revision);
        $passage = IndexedPassage::query()->whereIn('uid', $live->select('p.uid'))->first(['heading_path', 'source_locator', 'excerpt']);
        if (!$passage instanceof IndexedPassage) {
            return true;
        }

        $keywords = $candidate->getAttribute('matched_keywords');
        $identifiers = $candidate->getAttribute('matched_identifiers');
        $matchedTerms = (is_numeric($keywords) ? (int) $keywords : 0) + (is_numeric($identifiers) ? (int) $identifiers : 0);

        $groundedVersion = PageVersion::query()->whereKey($version->uid)->first(['grounding_sources', 'grounding_verified_at']);

        return $results->tryAppend(
            $page,
            $version,
            $passage,
            $page->getAttribute('outcome') === 'limited',
            $paths[$page->workspace_uid] ?? null,
            $matchedTerms,
            $this->relationDetails->forPage($actor, $page),
            VersionGrounding::forVersion($groundedVersion)
        );
    }

    private function unavailable(): McpToolResult
    {
        return McpToolResult::error(McpToolError::temporarilyUnavailable('Passage search is temporarily unavailable.', 1));
    }
}
