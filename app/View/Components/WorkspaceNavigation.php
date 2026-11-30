<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Application\Identity\WorkspaceNavigationItem;
use App\Application\PageCatalog\VisibleWorkspacePageCounts;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class WorkspaceNavigation extends Component
{
    /** @var array<string, list<WorkspaceNavigationItem>> */
    public array $childrenByParent = [];

    /** @var array<string, true> */
    public array $expanded = [];

    /** @var array<string, int> */
    public readonly array $pageCounts;

    /** @param list<WorkspaceNavigationItem> $workspaces */
    public function __construct(
        VisibleWorkspacePageCounts $visiblePages,
        User $actor,
        array $workspaces,
        public readonly ?string $currentWorkspaceUid,
        public readonly string $createDialog,
        public readonly bool $dashboard = false,
    ) {
        $counts = $visiblePages->forWorkspaces(
            $actor,
            array_map(static fn (WorkspaceNavigationItem $workspace): string => $workspace->uid, $workspaces),
        );
        $parents = [];

        foreach ($workspaces as $workspace) {
            $parent = $workspace->depth === 0 ? null : $workspace->parentWorkspaceUid;
            $this->childrenByParent[$parent ?? ''][] = $workspace;
            $parents[$workspace->uid] = $parent;
        }

        $countsWithDescendants = $counts;
        foreach ($counts as $uid => $count) {
            for ($parent = $parents[$uid] ?? null; $parent !== null; $parent = $parents[$parent] ?? null) {
                $countsWithDescendants[$parent] = ($countsWithDescendants[$parent] ?? 0) + $count;
            }
        }
        $this->pageCounts = $countsWithDescendants;

        for ($uid = $currentWorkspaceUid; $uid !== null; $uid = $parents[$uid] ?? null) {
            $this->expanded[$uid] = true;
        }
    }

    public function render(): View
    {
        return view('components.workspace-navigation');
    }
}
