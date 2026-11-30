<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Domain\DomainRuleViolation;
use App\Domain\PageCatalog\PageHubScope;
use App\Domain\PageCatalog\PageStatus;
use App\Models\Page;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;

final readonly class PageHubs
{
    public function __construct(private PageAccess $access, private PageVisibilityQuery $visibility)
    {
    }

    public function canChange(User $actor, Page $page): bool
    {
        return $page->status !== PageStatus::Archived && $this->access->canEdit($actor, $page)
            && ($page->owner_user_uid === $actor->uid || $this->access->canManageAccess($actor, $page));
    }

    /** @return array{is_hub?: bool, hub_scope?: PageHubScope} */
    public function changes(User $actor, Page $page, ?string $categoryUid, ?bool $designate, ?PageHubScope $requestedScope): array
    {
        $scope = $requestedScope ?? ($page->is_hub ? $page->hub_scope : PageHubScope::Workspace);
        $active = $designate ?? $page->is_hub;
        if (!$active) {
            $scope = PageHubScope::Workspace;
        }
        if ($active && $scope === PageHubScope::Category && $categoryUid === null) {
            if ($designate === true) {
                throw new DomainRuleViolation('A category hub requires a category.');
            }
            $active = false;
        }
        $movingCategoryHub = $active && $scope === PageHubScope::Category && $categoryUid !== $page->category_uid;
        if ($page->is_hub === $active && $page->hub_scope === $scope && !$movingCategoryHub) {
            return [];
        }
        Workspace::query()->whereKey($page->workspace_uid)->lockForUpdate()->firstOrFail(['uid']);
        $this->access->flushCache();
        if (!$this->canChange($actor, $page)) {
            throw new AuthorizationException('You cannot change this page’s hub designation.');
        }
        if ($active) {
            $query = Page::query()->where('workspace_uid', $page->workspace_uid)->where('is_hub', true)
                ->where('hub_scope', $scope)->where('status', '<>', PageStatus::Archived)->where('uid', '<>', $page->uid);
            if ($scope === PageHubScope::Category) {
                $query->where('category_uid', $categoryUid);
            }
            if ($query->exists()) {
                throw new DomainRuleViolation('The hub designation could not be assigned in this scope.');
            }
        }

        return ['is_hub' => $active, 'hub_scope' => $scope];
    }

    /**
     * @param list<string> $workspaces
     * @return array<string, string>
     */
    public function workspaceHubUids(User $actor, array $workspaces): array
    {
        if ($workspaces === []) {
            return [];
        }
        $query = Page::query()->whereIn('workspace_uid', $workspaces)->where('is_hub', true)
            ->where('hub_scope', PageHubScope::Workspace)->where('status', '<>', PageStatus::Archived);
        $this->visibility->apply($query, $actor);
        $hubs = [];
        foreach ($query->get(['uid', 'workspace_uid', 'owner_user_uid', 'access_mode']) as $page) {
            if ($this->access->canView($actor, $page)) {
                $hubs[$page->workspace_uid] = $page->uid;
            }
        }

        return $hubs;
    }
}
