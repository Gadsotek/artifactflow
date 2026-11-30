<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Models\Page;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Bounded spelling hints from titles the caller can view in the same search scope. */
final readonly class PageTitleSpelling
{
    public function __construct(private PageAccess $access)
    {
    }

    /** @param Builder<Page> $query */
    public function suggest(User $actor, Builder $query, ?string $term): ?string
    {
        if ($term === null || preg_match('/\A[a-z]{5,32}\z/D', $term) !== 1) {
            return null;
        }
        $prefix = substr($term, 0, 3);
        $candidates = (clone $query)
            ->select(['pages.uid', 'pages.title', 'pages.workspace_uid', 'pages.owner_user_uid', 'pages.access_mode'])
            ->with('accessGrants')
            ->whereRaw("pages.search_vector @@ to_tsquery('simple', ?)", [$prefix . ':*'])
            ->whereRaw('lower(pages.title) ~ ?', ['(^|[^[:alnum:]_])' . $prefix])
            ->orderBy('pages.uid')->limit(40)->get();

        $best = null;
        $maxDistance = strlen($term) >= 8 ? 2 : 1;
        foreach ($candidates as $page) {
            if (!$this->access->canView($actor, $page)) {
                continue;
            }
            preg_match_all('/(?<![\p{L}\p{N}_])[a-z]{5,32}(?![\p{L}\p{N}_])/u', mb_strtolower($page->title), $matches);
            foreach ($matches[0] as $word) {
                if (!str_starts_with($word, $prefix) || $word === $term) {
                    continue;
                }
                $distance = levenshtein($term, $word);
                if ($distance <= $maxDistance && ($best === null || [$distance, $word] < $best)) {
                    $best = [$distance, $word];
                }
            }
        }

        return $best[1] ?? null;
    }
}
