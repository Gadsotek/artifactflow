<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Application\Identity\EffectiveWorkspaceMembershipResolver;
use App\Application\Mcp\McpEffectiveAuthority;
use App\Domain\Identity\WorkspaceRole;
use App\Domain\PageCatalog\PageAccessMode;
use App\Domain\PageCatalog\PageAccessSubjectType;
use App\Models\Page;
use App\Models\PageAccessGrant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * Set-based counterpart to PageAccess::canView for visible rows and totals.
 * Effective workspace memberships are resolved once under the current token
 * scope. A view grant needs any valid role, so its role ceiling affects edit
 * authority but cannot turn a valid view grant into a denial.
 */
final readonly class PageVisibilityQuery
{
    public function __construct(
        private McpEffectiveAuthority $mcpAuthority,
        private EffectiveWorkspaceMembershipResolver $memberships,
    ) {
    }

    /**
     * @param Builder<Page> $query
     */
    public function apply(Builder $query, User $actor): PageVisibilityScope
    {
        [$workspaceUids, $adminWorkspaceUids] = $this->workspaceUidsFor($actor);
        $adminWorkspaceUids = $this->mcpAuthority->adminWorkspaceUids($adminWorkspaceUids);
        $scopeUids = $this->mcpAuthority->workspaceScopeUids();

        if ($scopeUids !== null) {
            $query->whereIn('pages.workspace_uid', $scopeUids);
        }

        $directGrantPageUids = $this->directGrantPageUids($actor);
        $query->where(static function (Builder $query) use ($actor, $workspaceUids, $adminWorkspaceUids, $directGrantPageUids): void {
            if ($workspaceUids !== []) {
                $query->where(static function (Builder $memberPages) use ($workspaceUids, $actor): void {
                    $memberPages->whereIn('pages.workspace_uid', $workspaceUids)
                        ->where(static function (Builder $readable) use ($actor): void {
                            $readable->where('pages.access_mode', PageAccessMode::Inherited)
                                ->orWhere('pages.owner_user_uid', $actor->uid);
                        });
                });
            }

            if ($adminWorkspaceUids !== []) {
                $query->orWhereIn('pages.workspace_uid', $adminWorkspaceUids);
            }

            $query->orWhereIn('pages.uid', $directGrantPageUids);
            if ($workspaceUids !== []) {
                $workspaceGrantPageUids = PageAccessGrant::query()->select('page_uid')
                    ->where('subject_type', PageAccessSubjectType::Workspace)
                    ->whereIn('subject_uid', $workspaceUids);
                $query->orWhereIn('pages.uid', $workspaceGrantPageUids);
            }
        });

        return new PageVisibilityScope($workspaceUids);
    }

    /** @return Builder<PageAccessGrant> */
    private function directGrantPageUids(User $actor): Builder
    {
        // Join the grant's current workspace inside this subquery so PostgreSQL
        // can resolve the caller's grant set once for the outer catalog scan.
        return PageAccessGrant::query()->select('page_access_grants.page_uid')
            ->where('page_access_grants.subject_type', PageAccessSubjectType::User)
            ->where('page_access_grants.subject_uid', $actor->uid)
            ->join('pages as granted_pages', 'granted_pages.uid', '=', 'page_access_grants.page_uid')
            ->leftJoin('workspace_membership_removals as removals', static function (JoinClause $join): void {
                $join->on('removals.workspace_uid', '=', 'granted_pages.workspace_uid')
                    ->on('removals.user_uid', '=', 'page_access_grants.subject_uid')
                    ->on('removals.removed_at', '>=', 'page_access_grants.created_at');
            })
            ->whereNull('removals.uid');
    }

    /**
     * @return array{list<string>, list<string>}
     */
    private function workspaceUidsFor(User $actor): array
    {
        $effectiveMemberships = $this->memberships->effectiveWorkspacesFor($actor->uid);
        $adminWorkspaceUids = [];

        foreach ($effectiveMemberships as $workspaceUid => $membership) {
            if ($membership->role === WorkspaceRole::Admin) {
                $adminWorkspaceUids[] = $workspaceUid;
            }
        }

        return [
            $this->mcpAuthority->filterWorkspaceUids(array_keys($effectiveMemberships)),
            $this->mcpAuthority->filterWorkspaceUids($adminWorkspaceUids),
        ];
    }
}
