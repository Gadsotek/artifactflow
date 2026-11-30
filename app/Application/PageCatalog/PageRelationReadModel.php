<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Domain\PageCatalog\PageRelationState;
use App\Domain\PageCatalog\PageRelationType;
use App\Domain\PageCatalog\PageStatus;
use App\Models\Page;
use App\Models\PageRelation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final readonly class PageRelationReadModel
{
    public function __construct(private PageVisibilityQuery $visibility, private PageAccess $access)
    {
    }

    /** @return Builder<Page> */
    public function visiblePages(User $actor): Builder
    {
        $pages = Page::query()->select('pages.uid')->where('pages.status', '<>', PageStatus::Archived);
        $this->visibility->apply($pages, $actor);

        return $pages;
    }

    /** @return Builder<PageRelation> */
    public function visibleRelations(User $actor, PageRelationState $state): Builder
    {
        $pages = $this->visiblePages($actor);

        return PageRelation::query()->where('state', $state)->whereIn('source_page_uid', clone $pages)->whereIn('target_page_uid', $pages);
    }

    /** @return Builder<PageRelation> */
    public function visibleSuccessions(User $actor): Builder
    {
        return $this->visibleRelations($actor, PageRelationState::Confirmed)->where('type', PageRelationType::Supersedes);
    }

    /** @param Builder<Page> $query */
    public function filter(User $actor, Builder $query, PageSearchFilters $filters): void
    {
        if (!$filters->includeSuperseded) {
            $query->whereNotIn('pages.uid', $this->visibleSuccessions($actor)->select('target_page_uid'));
        }
        if ($filters->relationState !== null) {
            $query->whereIn('pages.uid', $this->visibleRelations($actor, $filters->relationState)->select('source_page_uid'));
        }
    }

    /** @return Builder<PageRelation> */
    public function successorRank(User $actor): Builder
    {
        return $this->visibleSuccessions($actor)->selectRaw('1')->whereColumn('target_page_uid', 'pages.uid')->limit(1);
    }

    public function hasConfirmedSuccessors(): bool
    {
        return PageRelation::query()->where('type', PageRelationType::Supersedes)->where('state', PageRelationState::Confirmed)->exists();
    }

    /**
     * @param list<string> $uids
     * @return array<string, Page>
     */
    public function pages(User $actor, array $uids): array
    {
        $pages = [];
        foreach (Page::query()->whereKey($uids)->get() as $page) {
            if ($page->status !== PageStatus::Archived && $this->access->canView($actor, $page)) {
                $pages[$page->uid] = $page;
            }
        }

        return $pages;
    }

    public function successor(User $actor, string $uid): ?Page
    {
        $last = null;
        // Stop at an inaccessible endpoint and never reveal a hidden bridge.
        for ($hops = 0; $hops < 50; $hops++) {
            $nextUid = PageRelation::query()->where('target_page_uid', $uid)->where('type', PageRelationType::Supersedes)
                ->where('state', PageRelationState::Confirmed)->value('source_page_uid');
            if (!is_string($nextUid)) {
                break;
            }
            $next = $this->pages($actor, [$nextUid])[$nextUid] ?? null;
            if ($next === null) {
                break;
            }
            $last = $next;
            $uid = $nextUid;
        }

        return $last;
    }
}
