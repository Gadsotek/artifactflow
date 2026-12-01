<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Models\Page;
use App\Models\User;

final readonly class VisibleWorkspacePageCounts
{
    public function __construct(
        private PageVisibilityQuery $visibility,
    ) {
    }

    /**
     * @param list<string> $workspaceUids
     * @return array<string, int>
     */
    public function forWorkspaces(User $actor, array $workspaceUids): array
    {
        if ($workspaceUids === []) {
            return [];
        }

        $query = Page::query()
            ->whereIn('pages.workspace_uid', $workspaceUids)
            ->whereIn('pages.status', PageSearchFilters::activeStatuses());
        $this->visibility->apply($query, $actor);

        $rows = $query->toBase()->select('pages.workspace_uid')->selectRaw('count(*) as visible_count')
            ->groupBy('pages.workspace_uid')->pluck('visible_count', 'workspace_uid')
            ->all();
        $counts = [];
        foreach ($rows as $uid => $count) {
            if (is_string($uid) && is_numeric($count)) {
                $counts[$uid] = (int) $count;
            }
        }

        return $counts;
    }
}
