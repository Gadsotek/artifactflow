<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Application\Mcp\Input\McpFindRelatedInput;
use App\Application\Mcp\Output\McpRelatedPageResults;
use App\Application\Mcp\Output\McpUntrustedText;
use App\Application\PageCatalog\RelatedPageMatch;
use App\Application\PageCatalog\RelatedPages;
use App\Application\PageCatalog\RelatedPageSeed;
use App\Application\Provenance\VersionGrounding;
use App\Models\McpAccessToken;
use App\Models\Page;
use App\Models\PageVersion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final readonly class McpRelatedPages
{
    public function __construct(
        private RelatedPages $related,
        private McpPageResolver $pages,
        private McpWorkspaceListing $workspaces,
        private McpRelationDetailsPayload $relationDetails,
    ) {
    }

    public function find(User $actor, McpFindRelatedInput $input): McpToolResult
    {
        $seed = $input->seed;
        if ($input->pageUid !== null) {
            $page = $this->pages->viewablePage($actor, $input->pageUid);
            if ($page === null) {
                return McpToolResult::notFound();
            }
            $seed = RelatedPageSeed::fromPage($page, $page->currentVersion, $this->related->canUseText($page->type));
        }
        if ($seed === null) {
            return McpToolResult::notFound();
        }
        try {
            $results = $this->collect($actor, $seed, $input->format);

            return $results === null ? McpToolResult::notFound(McpNotFoundResource::Workspace) : McpToolResult::success($results);
        } catch (QueryException) {
            return McpToolResult::error(McpToolError::temporarilyUnavailable('Related pages are temporarily unavailable.', 1));
        }
    }

    public function forWrite(User $actor, McpAccessToken $token, Page $page, PageVersion $version, McpUntrustedFormat $format, bool $include): ?McpRelatedPageResults
    {
        if (!$include || !$token->hasScope(McpAccessTokenIssuer::SCOPE_READ) || !$token->hasScope(McpAccessTokenIssuer::SCOPE_SEARCH)) {
            return null;
        }
        try {
            return $this->collect($actor, RelatedPageSeed::fromPage($page, $version, $this->related->canUseText($page->type)), $format);
        } catch (QueryException) {
            // The lookup is advisory and must not invalidate a successful write.
            return null;
        }
    }

    private function collect(User $actor, RelatedPageSeed $seed, McpUntrustedFormat $format): ?McpRelatedPageResults
    {
        return DB::transaction(function () use ($actor, $seed, $format): ?McpRelatedPageResults {
            $timeout = DB::scalar("SELECT current_setting('statement_timeout')");
            DB::statement("SET LOCAL statement_timeout = '650ms'");
            $matches = $this->related->find($actor, $seed);
            $result = $matches === null ? null : $this->wire($actor, $seed, $matches, $format);
            DB::select("SELECT set_config('statement_timeout', ?, true)", [$timeout]);

            return $result;
        });
    }

    /** @param list<RelatedPageMatch> $matches */
    private function wire(User $actor, RelatedPageSeed $seed, array $matches, McpUntrustedFormat $format): McpRelatedPageResults
    {
        $paths = $this->workspaces->pathsFor($actor, array_values(array_unique(array_map(
            static fn (RelatedPageMatch $match): string => $match->page->workspace_uid,
            $matches,
        ))));
        $views = [];
        foreach ($matches as $match) {
            $page = $match->page;
            $views[] = [
                'uid' => $page->uid,
                'title' => (new McpUntrustedText($page->title))->toWire(),
                'status' => $page->status->value,
                'type' => $page->type->value,
                'document_date' => $page->document_date?->toDateString(),
                'updated_at' => $page->updated_at?->toISOString(),
                'category' => $page->category === null ? null : (new McpUntrustedText($page->category->name))->toWire(),
                'score' => round($match->score / (25 + $match->score), 2),
                'match_reasons' => $match->reasons,
                'excerpt' => $match->excerpt === null ? null : (new McpUntrustedText($match->excerpt))->toWire(),
                'grounding' => VersionGrounding::forVersion($page->currentVersion)?->summary(),
                ...$this->relationDetails->forPage($actor, $page)->toWire(),
                ...(($paths[$page->workspace_uid] ?? null)?->toWire() ?? []),
            ];
        }
        $best = $matches[0] ?? null;
        $sameDocument = $best !== null && $seed->type === $best->page->type && $best->score >= 100
            && (!in_array('filename_reference', $best->reasons, true) || mb_strtolower($seed->title) === mb_strtolower($best->page->title))
            && $best->score - ($matches[1]->score ?? 0) >= 25 ? $best->page->uid : null;

        return new McpRelatedPageResults($views, $sameDocument, $format);
    }
}
