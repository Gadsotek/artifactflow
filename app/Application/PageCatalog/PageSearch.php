<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Application\Mcp\McpEffectiveAuthority;
use App\Domain\PageCatalog\PageStatus;
use App\Domain\PageCatalog\PageType;
use App\Domain\Provenance\ProvenanceSearchScope;
use App\Models\Page;
use App\Models\User;
use App\Models\WorkspaceAncestry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;

final class PageSearch
{
    public const int LIBRARY_PAGE_SIZE = 25;

    private const int RESULT_LIMIT = 100;
    private const int MAX_QUERY_CHARACTERS = 200;
    private const string SEARCH_RANK_SQL = <<<'SQL'
        (
            CASE WHEN lower(pages.title) = lower(?) THEN 1000.0 ELSE 0.0 END
            + CASE WHEN strpos(lower(pages.title), lower(?)) > 0 THEN 750.0 ELSE 0.0 END
            + CASE WHEN pages.uid IN (
                SELECT page_tag.page_uid
                FROM page_tag
                INNER JOIN tags ON tags.uid = page_tag.tag_uid
                WHERE lower(tags.name) = lower(?) OR lower(tags.slug) = lower(?)
            ) THEN 500.0 ELSE 0.0 END
            + (greatest(
                ts_rank(pages.search_vector, websearch_to_tsquery('simple', ?), 32),
                ts_rank(pages.stemmed_search_vector, websearch_to_tsquery('english', ?), 32)
            ) * 100.0)
        ) AS search_rank
        SQL;
    private const string SEARCH_MATCH_SQL = <<<'SQL'
        numnode(websearch_to_tsquery('english', ?)) > 0
        AND (
            pages.search_vector @@ websearch_to_tsquery('simple', ?)
            OR pages.stemmed_search_vector @@ websearch_to_tsquery('english', ?)
        )
        SQL;
    private const string ANY_TERMS_QUERY = <<<'SQL'
        (SELECT string_agg(quote_literal(term), ' | ')::tsquery
         FROM unnest(tsvector_to_array(to_tsvector('english', ?))) AS terms(term)
         HAVING count(*) > 1)
        SQL;
    private const string ANY_TERMS_MATCH_SQL = 'pages.stemmed_search_vector @@ ' . self::ANY_TERMS_QUERY;
    private const string ANY_TERMS_RANK_SQL = 'ts_rank(pages.stemmed_search_vector, ' . self::ANY_TERMS_QUERY . ', 32) AS search_rank';
    private const string TITLE_TERM_COUNT_SQL = <<<'SQL'
        (SELECT count(*) FROM unnest(tsvector_to_array(to_tsvector('english', ?))) AS terms(term)
         WHERE term = ANY(tsvector_to_array(to_tsvector('english', pages.title)))) AS title_term_matches
        SQL;
    private const string PREFERRED_TAG_RANK_SQL = <<<'SQL'
        (SELECT count(*) FROM page_tag
         INNER JOIN tags ON tags.uid = page_tag.tag_uid
         WHERE page_tag.page_uid = pages.uid
           AND tags.name IN (SELECT jsonb_array_elements_text(CAST(? AS jsonb)))) AS preferred_tag_matches
        SQL;

    public function __construct(
        private readonly PageAccess $access,
        private readonly McpEffectiveAuthority $mcpAuthority,
        private readonly PageVisibilityQuery $visibility,
        private readonly PageNewness $pageNewness,
        private readonly PageTitleSpelling $spelling,
        private readonly PageRelationReadModel $pageRelations,
    ) {
    }

    /**
     * @return list<PageSearchResult>
     */
    public function search(
        User $actor,
        PageSearchFilters $filters,
        bool $includeSnippets = true,
    ): array {
        $query = Page::query()
            ->select('pages.*')
            ->with(['accessGrants', 'category', 'currentVersion', 'owner', 'tags', 'workspace']);
        $visibilityScope = $this->prepareOrderedQuery($query, $actor, $filters);
        $results = [];
        $now = CarbonImmutable::now();

        foreach ($query->lazy(100) as $page) {
            if (!$this->access->canView($actor, $page)) {
                continue;
            }

            $results[] = $this->result($page, $filters, $visibilityScope, $includeSnippets, $now);

            if (count($results) === self::RESULT_LIMIT) {
                break;
            }
        }

        return $results;
    }

    public function window(User $actor, PageSearchFilters $filters, int $pageNumber): PageSearchCountedWindow
    {
        return $this->countedWindow(
            actor: $actor,
            filters: $filters,
            includeSnippets: true,
            offset: (max(1, $pageNumber) - 1) * self::LIBRARY_PAGE_SIZE,
            limit: self::LIBRARY_PAGE_SIZE,
            includeLibraryRelations: true,
        );
    }

    public function countedWindow(
        User $actor,
        PageSearchFilters $filters,
        bool $includeSnippets,
        int $offset,
        int $limit,
        bool $includeLibraryRelations = false,
        bool $includeMatchContext = false,
        bool $includeCatalogContext = false,
        bool $fallbackToAnyTerms = false,
        ?string $aliasQuery = null,
    ): PageSearchCountedWindow {
        $query = Page::query()->select([
            'pages.uid',
            'pages.workspace_uid',
            'pages.owner_user_uid',
            'pages.parent_page_uid',
            'pages.current_version_uid',
            'pages.access_mode',
            'pages.metadata_revision',
            'pages.title',
            'pages.type',
            'pages.status',
            'pages.document_date',
            'pages.created_at',
            'pages.updated_at',
        ])->with('accessGrants');

        if ($includeSnippets || $includeCatalogContext) {
            $query->addSelect('pages.description');
        }

        if ($includeLibraryRelations || $includeCatalogContext) {
            $query->addSelect('pages.category_uid');
        }
        if ($includeCatalogContext) {
            $query->addSelect('pages.is_hub', 'pages.hub_scope');
        }

        $visibilityScope = $this->prepareFilteredQuery($query, $actor, $filters);
        $search = $this->normalizedSearch($filters->query);
        $matching = clone $query;
        if ($search !== null) {
            $matching->whereRaw(self::SEARCH_MATCH_SQL, [$search, $search, $search]);
        }
        $totalCount = $matching->count();
        $matchMode = PageSearchMatchMode::Primary;
        if ($totalCount === 0 && $aliasQuery !== null) {
            $alternate = (clone $query)->whereRaw(self::SEARCH_MATCH_SQL, [$aliasQuery, $aliasQuery, $aliasQuery]);
            $totalCount = $alternate->count();
            if ($totalCount > 0) {
                $matching = $alternate;
                $search = $aliasQuery;
                $matchMode = PageSearchMatchMode::Alias;
            }
        }
        if ($fallbackToAnyTerms && $totalCount === 0 && $search !== null && $this->canLoosen($search)) {
            $matching = (clone $query)->whereRaw(self::ANY_TERMS_MATCH_SQL, [$search]);
            $totalCount = $matching->count();
            if ($totalCount > 0) {
                $matchMode = PageSearchMatchMode::Any;
            }
        }
        if ($totalCount <= $offset) {
            $hint = $fallbackToAnyTerms && $offset === 0 ? $this->spelling->suggest($actor, $query, $search) : null;

            return new PageSearchCountedWindow([], $totalCount, $matchMode, $hint);
        }

        $this->access->flushCache();
        $this->orderQuery($matching, $actor, $filters, $search, $matchMode);
        $pages = [];
        // The query already restricts visibility, so PostgreSQL can skip earlier
        // results without hydrating them. Keep the live check on returned rows.
        $matching->offset($offset)->chunk($limit, function (Collection $batch) use ($actor, $limit, &$pages): bool {
            foreach ($batch as $page) {
                if (!$this->access->canView($actor, $page)) {
                    continue;
                }
                $pages[] = $page;
                if (count($pages) >= $limit) {
                    return false;
                }
            }

            return true;
        });

        // Load text and result metadata only for the selected window.
        $relations = [
            $includeSnippets ? 'currentVersion:uid,extracted_text,grounding_sources,grounding_verified_at' : 'currentVersion:uid,grounding_sources,grounding_verified_at',
            'tags',
            'workspace:uid,name',
        ];

        if ($includeLibraryRelations || $includeCatalogContext) {
            $relations[] = 'category:uid,name';
        }
        if ($includeLibraryRelations) {
            $relations[] = 'owner:uid,name';
        }

        (new Collection($pages))->load($relations);
        $now = CarbonImmutable::now();

        return new PageSearchCountedWindow(
            array_map(
                fn (Page $page): PageSearchResult => $this->result(
                    $page,
                    $filters,
                    $visibilityScope,
                    $includeSnippets,
                    $now,
                    $includeMatchContext,
                    $search,
                ),
                $pages,
            ),
            $totalCount,
            $matchMode,
        );
    }

    /** @param Builder<Page> $query */
    private function prepareOrderedQuery(Builder $query, User $actor, PageSearchFilters $filters): PageVisibilityScope
    {
        $visibilityScope = $this->prepareFilteredQuery($query, $actor, $filters);
        $search = $this->normalizedSearch($filters->query);
        if ($search !== null) {
            $query->whereRaw(self::SEARCH_MATCH_SQL, [$search, $search, $search]);
        }
        $this->orderQuery($query, $actor, $filters, $search);

        return $visibilityScope;
    }

    /** @param Builder<Page> $query */
    private function prepareFilteredQuery(Builder $query, User $actor, PageSearchFilters $filters): PageVisibilityScope
    {
        $visibilityScope = $this->visibility->apply($query, $actor);
        $this->applyFilters($query, $filters, $visibilityScope);
        $this->pageRelations->filter($actor, $query, $filters);

        return $visibilityScope;
    }

    /** @param Builder<Page> $query */
    private function orderQuery(
        Builder $query,
        User $actor,
        PageSearchFilters $filters,
        ?string $search,
        PageSearchMatchMode $mode = PageSearchMatchMode::Primary,
    ): void {
        if ($filters->includeSuperseded && $this->pageRelations->hasConfirmedSuccessors()) {
            $query->orderBy($this->pageRelations->successorRank($actor), 'desc');
        }
        if ($filters->sort === PageSearchSort::Relevance && ($filters->categoryUids !== [] || $filters->categoryName !== null)) {
            $hubs = (clone $query)->whereRaw("pages.is_hub AND pages.hub_scope = 'category' AND pages.status <> 'archived'");
            if ($hubs->exists()) {
                $query->orderByRaw("(pages.is_hub AND pages.hub_scope = 'category' AND pages.status <> 'archived') DESC");
            }
        } elseif ($search !== null && $filters->sort === PageSearchSort::Relevance && $filters->workspaceUid !== null) {
            $hubs = (clone $query)->whereRaw("pages.is_hub AND pages.hub_scope = 'workspace' AND pages.status <> 'archived'")
                ->where('pages.workspace_uid', $filters->workspaceUid);
            if ($hubs->exists()) {
                $query->orderByRaw("(pages.is_hub AND pages.hub_scope = 'workspace' AND pages.status <> 'archived' AND pages.workspace_uid = ?) DESC", [$filters->workspaceUid]);
            }
        }
        $rankTitleTerms = false;
        if ($search !== null && $filters->sort === PageSearchSort::Relevance) {
            if ($mode === PageSearchMatchMode::Any) {
                $query->selectRaw(self::ANY_TERMS_RANK_SQL, [$search]);
            } else {
                $query->selectRaw(self::SEARCH_RANK_SQL, [$search, $search, $search, $search, $search, $search]);
            }
            $rankTitleTerms = $this->canLoosen($search);
            if ($rankTitleTerms) {
                $query->selectRaw(self::TITLE_TERM_COUNT_SQL, [$search]);
            }
        }
        $this->applySort($query, $filters, $rankTitleTerms);
        $query->orderBy('pages.uid');
    }

    private function canLoosen(string $search): bool
    {
        return preg_match('/\s/u', $search) === 1
            && preg_match('/"|(?:^|\s)-|\bor\b/iu', $search) === 0;
    }

    private function result(
        Page $page,
        PageSearchFilters $filters,
        PageVisibilityScope $visibilityScope,
        bool $includeSnippets,
        CarbonImmutable $now,
        bool $includeMatchContext = false,
        ?string $matchContextQuery = null,
    ): PageSearchResult {
        $searchRank = $page->getAttribute('search_rank');

        return new PageSearchResult(
            page: $page,
            snippet: $includeSnippets ? $this->snippet($page, $matchContextQuery ?? $filters->query, $includeMatchContext) : null,
            rank: is_numeric($searchRank) ? (float) $searchRank : 0.0,
            workspaceName: $this->mcpAuthority->canExposeWorkspaceName(
                $page->workspace_uid,
                $visibilityScope->membershipWorkspaceUids,
            )
                ? $page->workspace->name
                : null,
            isNew: $this->pageNewness->isNew($page, $now),
        );
    }

    /**
     * @param Builder<Page> $query
     */
    public function applyFilters(Builder $query, PageSearchFilters $filters, PageVisibilityScope $visibility): void
    {
        $workspaceUid = $filters->workspaceUid;
        if ($workspaceUid !== null && $workspaceUid !== PageSearchFilters::ALL_WORKSPACES) {
            if ($filters->includeDescendants && in_array($workspaceUid, $visibility->membershipWorkspaceUids, true)) {
                $descendants = WorkspaceAncestry::query()->select('descendant_workspace_uid')
                    ->where('ancestor_workspace_uid', $workspaceUid);
                $query->where(static fn (Builder $scope): Builder => $scope
                    ->where('pages.workspace_uid', $workspaceUid)
                    ->orWhereIn('pages.workspace_uid', $descendants));
            } else {
                $query->where('pages.workspace_uid', $workspaceUid);
            }
        }

        if ($filters->type !== null) {
            $query->where('type', $filters->type);
        }

        if ($filters->excludedTypes !== []) {
            $query->whereNotIn('type', $filters->excludedTypes);
        }

        if (count($filters->statuses) < count(PageStatus::cases())) {
            $query->whereIn('status', $filters->statuses);
        }

        if ($filters->categoryUids !== []) {
            $query->whereIn('category_uid', $filters->categoryUids);
        }
        if ($filters->categoryName !== null) {
            $query->whereHas('category', static fn (Builder $category): Builder => $category
                ->whereRaw('lower(categories.name) = lower(?)', [$filters->categoryName]));
        }

        if ($filters->ownerUserUid !== null) {
            $query->where('owner_user_uid', $filters->ownerUserUid);
        }

        if ($filters->documentDateFrom !== null) {
            $query->where('pages.document_date', '>=', $filters->documentDateFrom->toDateString());
        }
        if ($filters->documentDateTo !== null) {
            $query->where('pages.document_date', '<=', $filters->documentDateTo->toDateString());
        }

        if ($filters->tagUids !== []) {
            $uids = array_unique($filters->tagUids);
            $query->whereHas(
                'tags',
                static fn (Builder $tags): Builder => $tags->whereIn('tags.uid', $uids),
                '>=',
                $filters->matchAllTags ? count($uids) : 1
            );
        }
        if ($filters->tagNames !== []) {
            $names = array_unique(array_map(static fn (string $tag): string => trim(mb_strtolower($tag)), $filters->tagNames));
            $query->whereHas(
                'tags',
                static fn (Builder $tags): Builder => $tags->whereIn('tags.name', $names),
                '>=',
                $filters->matchAllTags ? count($names) : 1
            );
        }

        $this->applyProvenanceFilters($query, $filters);
    }

    /**
     * @param Builder<Page> $query
     */
    private function applyProvenanceFilters(Builder $query, PageSearchFilters $filters): void
    {
        $providers = array_values(array_unique(array_filter(array_map(
            static fn (string $provider): string => Str::slug($provider),
            $filters->aiProviders,
        ))));
        $modelIds = array_values(array_unique(array_filter(array_map('trim', $filters->aiModelIds))));
        $modelQuery = $this->normalizedSearch($filters->aiModelQuery);

        if ($providers === [] && $modelIds === [] && $modelQuery === null) {
            return;
        }

        $query->whereExists(static function (QueryBuilder $provenance) use (
            $filters,
            $modelIds,
            $modelQuery,
            $providers,
        ): void {
            $provenance
                ->selectRaw('1')
                ->from('producer_assertions as matching_assertions')
                ->join(
                    'page_version_ingests as matching_ingests',
                    'matching_ingests.uid',
                    '=',
                    'matching_assertions.page_version_ingest_uid',
                )
                ->whereColumn('matching_ingests.page_uid', 'pages.uid')
                ->whereNotExists(static function (QueryBuilder $superseding): void {
                    $superseding
                        ->selectRaw('1')
                        ->from('producer_assertions as superseding_assertions')
                        ->whereColumn(
                            'superseding_assertions.supersedes_assertion_uid',
                            'matching_assertions.uid',
                        );
                });

            if ($filters->provenanceScope === ProvenanceSearchScope::PageOrigin) {
                $provenance->where('matching_ingests.version_number', 1);
            } elseif ($filters->provenanceScope === ProvenanceSearchScope::CurrentVersion) {
                $provenance->whereColumn('matching_ingests.page_version_uid', 'pages.current_version_uid');
            }

            if ($providers !== []) {
                $provenance->whereIn('matching_assertions.provider_key', $providers);
            }

            if ($modelIds !== []) {
                $provenance->where(static function (QueryBuilder $models) use ($modelIds): void {
                    $models
                        ->whereIn('matching_assertions.model_id', $modelIds)
                        ->orWhereIn('matching_assertions.model_label', $modelIds);
                });
            }

            if ($modelQuery !== null) {
                $provenance->where(static function (QueryBuilder $models) use ($modelQuery): void {
                    $models
                        ->whereRaw(
                            "strpos(lower(coalesce(matching_assertions.model_id, '')), ?) > 0",
                            [$modelQuery],
                        )
                        ->orWhereRaw(
                            "strpos(lower(coalesce(matching_assertions.model_label, '')), ?) > 0",
                            [$modelQuery],
                        );
                });
            }
        });
    }

    /**
     * @param Builder<Page> $query
     */
    private function applySort(Builder $query, PageSearchFilters $filters, bool $rankTitleTerms): void
    {
        if ($filters->sort === PageSearchSort::DocumentDate) {
            if ($filters->documentDateAscending) {
                $query->orderByRaw('pages.document_date ASC NULLS LAST');
            } else {
                $query->orderByRaw('pages.document_date DESC NULLS LAST');
            }
            $query->orderByDesc('pages.updated_at')
                ->orderBy('pages.title');

            return;
        }

        if ($filters->sort === PageSearchSort::Title) {
            $query->orderByRaw('lower(pages.title) ASC')
                ->orderByDesc('pages.updated_at');

            return;
        }

        if ($filters->sort === PageSearchSort::RecentlyUpdated || !$filters->hasQuery()) {
            $query->orderByDesc('pages.updated_at')
                ->orderBy('pages.title');

            return;
        }

        if ($filters->preferredTagNames !== []) {
            $preferred = array_values(array_unique(array_map(
                static fn (string $tag): string => trim(mb_strtolower($tag)),
                $filters->preferredTagNames,
            )));
            $query->selectRaw(self::PREFERRED_TAG_RANK_SQL, [json_encode($preferred, JSON_THROW_ON_ERROR)])
                ->orderByDesc('preferred_tag_matches');
        }
        if ($rankTitleTerms) {
            $query->orderByDesc('title_term_matches');
        }
        $query->orderByDesc('search_rank')
            ->orderByDesc('pages.updated_at')
            ->orderBy('pages.title');
    }

    private function snippet(Page $page, ?string $rawSearch, bool $includeMatchContext): ?string
    {
        $search = $this->normalizedSearch($rawSearch);
        $body = $page->currentVersion?->extracted_text;

        if ($search !== null && $includeMatchContext) {
            $descriptionMatch = $this->matchContext($page->description, $search);
            $bodyMatch = $this->matchContext($body, $search);
            $match = $page->type === PageType::HtmlArtifact
                ? $descriptionMatch ?? $bodyMatch
                : $bodyMatch ?? $descriptionMatch;
            if ($match !== null) {
                return $match;
            }
        }

        if ($page->description !== null) {
            return $this->shorten($page->description);
        }

        return $body !== null && ($search === null || mb_stripos($body, $search) !== false) ? $this->shorten($body) : null;
    }

    private function matchContext(?string $text, string $search): ?string
    {
        if ($text === null) {
            return null;
        }

        $offset = mb_stripos($text, $search);
        if ($offset === false && preg_match_all('/[\p{L}\p{N}]+(?:[_.-][\p{L}\p{N}]+)*/u', $search, $terms) > 0) {
            $words = array_unique($terms[0]);
            usort($words, static fn (string $left, string $right): int => mb_strlen($right) <=> mb_strlen($left));
            $alternatives = array_map(static fn (string $word): string => preg_quote($word, '/'), $words);
            $boundary = '/(?<![\p{L}\p{N}_])(?:%s)(?![\p{L}\p{N}_])/iu';
            if (preg_match(sprintf($boundary, $alternatives[0]), $text, $hit, PREG_OFFSET_CAPTURE) === 1
                || preg_match(sprintf($boundary, implode('|', $alternatives)), $text, $hit, PREG_OFFSET_CAPTURE) === 1) {
                $offset = mb_strlen(substr($text, 0, $hit[0][1]));
            }
        }

        if ($offset === false) {
            return null;
        }

        $start = max(0, $offset - 50);
        $prefix = $start > 0 ? '…' : '';
        $available = 180 - mb_strlen($prefix);
        $suffix = mb_strlen($text) - $start > $available ? '…' : '';
        $slice = mb_substr($text, $start, $available - mb_strlen($suffix));
        $normalized = preg_replace('/\s+/u', ' ', trim($slice)) ?? '';

        return $prefix . $normalized . $suffix;
    }

    private function shorten(string $text): string
    {
        $normalized = preg_replace('/\s+/', ' ', trim($text));

        if (!is_string($normalized)) {
            return '';
        }

        if (mb_strlen($normalized) <= 180) {
            return $normalized;
        }

        return mb_substr($normalized, 0, 177) . '...';
    }

    private function normalizedSearch(?string $search): ?string
    {
        if ($search === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($search));

        return $normalized === '' ? null : mb_substr($normalized, 0, self::MAX_QUERY_CHARACTERS);
    }
}
