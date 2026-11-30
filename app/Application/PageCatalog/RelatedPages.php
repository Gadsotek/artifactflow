<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Application\PassageRetrieval\PagePassageIndex;
use App\Application\PassageRetrieval\PassageExtractor;
use App\Application\PassageRetrieval\PassageSources;
use App\Domain\PageCatalog\PageType;
use App\Models\Page;
use App\Models\User;
use App\Models\WorkspaceAncestry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class RelatedPages
{
    private const int CANDIDATE_LIMIT = 24;
    private const string TERMS = <<<'SQL'
        (SELECT string_agg(quote_literal(term), ' | ')::tsquery FROM (
            SELECT term FROM unnest(tsvector_to_array(to_tsvector('english', ?))) AS terms(term)
            ORDER BY length(term) DESC, term LIMIT 20
        ) AS distinctive)
        SQL;
    private const string BODY_MATCH = 'pages.stemmed_search_vector @@ ' . self::TERMS;
    private const string EXACT_TITLE = 'lower(pages.title) = lower(?)';
    private const string EXACT_TITLE_ORDER = self::EXACT_TITLE . ' DESC';
    private const string TITLE_COUNT = <<<'SQL'
        (SELECT count(*) FROM unnest(tsvector_to_array(to_tsvector('english', ?))) AS terms(term)
         WHERE term = ANY(tsvector_to_array(to_tsvector('english', pages.title))))
        SQL;
    private const string TITLE_SCORE = 'CASE WHEN ' . self::EXACT_TITLE . ' THEN 200 ELSE 12 * ' . self::TITLE_COUNT . ' END AS title_score';
    private const string QUALIFY_TITLE = self::EXACT_TITLE . ' OR ' . self::TITLE_COUNT . ' >= 2';
    private const string PASSAGE_MATCH = 'p.stemmed_search_vector @@ ' . self::TERMS;
    private const string PASSAGE_RANK = 'ts_rank(p.stemmed_search_vector, ' . self::TERMS . ') DESC';
    private const string FILENAME_REFERENCES = 'jsonb_to_recordset(CAST(? AS jsonb)) AS reference(phrase text, weight int)';
    private const string FILENAME_TITLE_MATCH = "to_tsvector('english', pages.title) @@ plainto_tsquery('english', reference.phrase)";

    public function __construct(
        private PageVisibilityQuery $visibility,
        private PageAccess $access,
        private PassageSources $sources,
        private XlsxProcessorConfiguration $xlsx,
        private PagePassageIndex $index,
    ) {
    }

    public function canUseText(PageType $type): bool
    {
        return in_array($type, $this->sources->enabledTypes(), true)
            || ($type === PageType::Xlsx && $this->xlsx->enabled());
    }

    /** @return list<RelatedPageMatch>|null Null when the requested draft workspace is inaccessible. */
    public function find(User $actor, RelatedPageSeed $seed): ?array
    {
        $references = array_values(array_unique(array_filter(
            array_map('mb_strtolower', $seed->tags),
            static fn (string $tag): bool => preg_match('/\A[a-z][a-z0-9]{1,15}-[0-9]{1,12}\z/D', $tag) === 1
        )));
        $terms = $seed->title . ' ' . mb_substr($seed->text ?? '', 0, 1_600);
        $generation = $seed->text === null ? null : $this->index->activeGeneration();
        $filenames = $this->filenameReferences($seed->text ?? '');
        $candidates = Page::query()->select([
            'pages.uid', 'pages.workspace_uid', 'pages.owner_user_uid', 'pages.access_mode', 'pages.type', 'pages.status',
            'pages.title', 'pages.document_date', 'pages.updated_at', 'pages.current_version_uid', 'pages.category_uid',
        ])->with(['accessGrants', 'category:uid,name', 'currentVersion:uid,grounding_sources,grounding_verified_at']);
        $scope = $this->visibility->apply($candidates, $actor);
        $hasWorkspace = in_array($seed->workspaceUid, $scope->membershipWorkspaceUids, true);
        if (!$hasWorkspace && $seed->pageUid === null) {
            return null;
        }

        $candidates->whereIn('pages.status', PageSearchFilters::activeStatuses());
        if ($seed->pageUid !== null) {
            $candidates->where('pages.uid', '<>', $seed->pageUid);
        }
        $referenceTags = static fn (Builder $tags): Builder => $tags->whereIn('tags.name', $references);
        $candidates->where(static function (Builder $reach) use ($seed, $hasWorkspace, $references, $referenceTags): void {
            $reach->where('pages.workspace_uid', $seed->workspaceUid);
            if ($hasWorkspace) {
                $reach->orWhereIn('pages.workspace_uid', WorkspaceAncestry::query()->select('descendant_workspace_uid')
                    ->where('ancestor_workspace_uid', $seed->workspaceUid));
            }
            if ($references !== []) {
                $reach->orWhereHas('tags', $referenceTags);
            }
        });
        if ($filenames !== []) {
            $referenceScores = DB::query()->fromRaw(self::FILENAME_REFERENCES, [json_encode($filenames, JSON_THROW_ON_ERROR)])
                ->whereRaw(self::FILENAME_TITLE_MATCH)->selectRaw('max(reference.weight) as score');
            $candidates->leftJoinLateral($referenceScores, 'filename_reference')
                ->selectRaw('filename_reference.score AS filename_score')
                ->orderByRaw(self::EXACT_TITLE_ORDER, [$seed->title])
                ->orderByRaw('filename_reference.score DESC NULLS LAST');
        }
        $candidates->where(static function (Builder $match) use ($seed, $terms, $references, $referenceTags, $generation, $filenames): void {
            $match->whereRaw(self::QUALIFY_TITLE, [$seed->title, $seed->title]);
            if ($references !== []) {
                $match->orWhereHas('tags', $referenceTags);
            }
            if ($generation !== null) {
                $match->orWhereRaw(self::BODY_MATCH, [$terms]);
            }
            if ($filenames !== []) {
                $match->orWhereNotNull('filename_reference.score');
            }
        });
        $candidates->selectRaw(self::TITLE_SCORE, [$seed->title, $seed->title])
            ->withCount(['tags as reference_matches' => $referenceTags])
            ->orderByDesc('title_score')->orderByDesc('reference_matches')
            ->orderByDesc('pages.updated_at')->orderBy('pages.uid');

        $matches = [];
        $this->access->flushCache();
        foreach ($candidates->limit(self::CANDIDATE_LIMIT)->get() as $candidate) {
            if (!$this->access->canView($actor, $candidate)) {
                continue;
            }
            $title = $candidate->getAttribute('title_score');
            $referenceCount = $candidate->getAttribute('reference_matches');
            $filename = $candidate->getAttribute('filename_score');
            $titleScore = is_numeric($title) ? (int) $title : 0;
            $referencesScore = is_numeric($referenceCount) ? 35 * (int) $referenceCount : 0;
            $filenameScore = is_numeric($filename) ? (int) $filename : 0;
            $categoryMatch = $seed->categoryUid !== null && $candidate->category_uid === $seed->categoryUid;
            $excerpt = $generation === null || !$this->canUseText($candidate->type)
                ? null : $this->passage($candidate, $terms, $generation);
            $score = $titleScore + $referencesScore + $filenameScore + ($categoryMatch ? 3 : 0) + ($excerpt !== null ? 20 : 0);
            if ($score < 20) {
                continue;
            }
            $reasons = [];
            if ($titleScore > 0) {
                $reasons[] = 'title';
            }
            if ($referencesScore > 0) {
                $reasons[] = 'reference_tags';
            }
            if ($filenameScore > 0) {
                $reasons[] = 'filename_reference';
            }
            if ($categoryMatch) {
                $reasons[] = 'category';
            }
            if ($excerpt !== null) {
                $reasons[] = 'passage';
            }
            $matches[] = new RelatedPageMatch($candidate, $score, $reasons, $excerpt);
        }

        usort($matches, static fn (RelatedPageMatch $a, RelatedPageMatch $b): int => $b->score <=> $a->score);

        return array_slice($matches, 0, 5);
    }

    /** @return list<array{phrase: string, weight: int}> */
    private function filenameReferences(string $text): array
    {
        // Markdown text projection can replace filename separators with spaces.
        preg_match_all('/\b((?i:[a-z0-9]+(?:[_-][a-z0-9]+){1,5})|[A-Z0-9]+(?: [A-Z0-9]+){1,5})\.(?i:html?|md|pdf|docx|xlsx)\b/', mb_substr($text, 0, 1_600), $matches);
        $references = [];
        foreach (array_slice(array_unique(array_map('strtolower', $matches[1])), 0, 6) as $stem) {
            $words = array_unique(explode(' ', str_replace(['_', '-'], ' ', $stem)));
            if (count($words) < 2) {
                continue;
            }
            $references[] = ['phrase' => implode(' ', $words), 'weight' => 20 + 25 * min(count($words), 4)];
        }

        return $references;
    }

    private function passage(Page $page, string $terms, int $generation): ?string
    {
        $excerpt = DB::table('passages as p')->join('passage_sets', 'passage_sets.uid', '=', 'p.passage_set_uid')
            ->join('page_versions as v', 'v.uid', '=', 'passage_sets.page_version_uid')
            ->join('pages', 'pages.current_version_uid', '=', 'v.uid')
            ->where('pages.uid', $page->uid)->where('v.uid', $page->current_version_uid)
            ->where('passage_sets.generation', $generation)->where('passage_sets.extractor_revision', PassageExtractor::REVISION)
            ->whereRaw(PassageSources::CURRENT_HASH_MATCH)
            ->whereRaw(self::PASSAGE_MATCH, [$terms])->orderByRaw(self::PASSAGE_RANK, [$terms])->orderBy('p.ordinal')->value('p.excerpt');

        return is_string($excerpt) ? Str::limit($excerpt, 297, '…') : null;
    }
}
