<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Application\Identity\EffectiveWorkspaceMembershipResolver;
use App\Application\Mcp\McpAccessTokenIssuer;
use App\Application\Mcp\McpRequestContext;
use App\Domain\DomainRuleViolation;
use App\Domain\Identity\WorkspaceRole;
use App\Models\McpAccessToken;
use App\Models\McpPageDeletionRequest;
use App\Models\Page;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final readonly class McpPageDeletionApprovals
{
    public function __construct(
        private PageAccess $access,
        private McpRequestContext $context,
        private EffectiveWorkspaceMembershipResolver $memberships,
    ) {
    }

    public function canRequest(User $actor, Page $page): bool
    {
        return $this->access->canManageOwnedPageViaMcp($actor, $page);
    }

    public function issue(User $actor, string $pageUid): McpPageDeletionRequest
    {
        return DB::transaction(function () use ($actor, $pageUid): McpPageDeletionRequest {
            $page = Page::query()->whereKey($pageUid)->lockForUpdate()->first();
            $this->access->flushCache();
            $tokenUid = $this->context->accessTokenUid();
            if ($page === null || $tokenUid === null || !$this->canRequest($actor, $page)) {
                throw new AuthorizationException();
            }

            // A fresh operation replaces any prior approval for this page and token.
            McpPageDeletionRequest::query()->where('page_uid', $page->uid)->where('token_uid', $tokenUid)->delete();

            return McpPageDeletionRequest::query()->forceCreate([
                'page_uid' => $page->uid,
                'token_uid' => $tokenUid,
                'page_workspace_uid' => $page->workspace_uid,
                'version_uid' => $page->current_version_uid,
                'metadata_revision' => $page->metadata_revision,
                'preview_access_revision' => $page->preview_access_revision,
                'page_status' => $page->status,
                'expires_at' => now()->addMinutes(10),
            ]);
        });
    }

    public function review(User $admin, string $requestUid, ?string $confirmation = null): McpPageDeletionReview
    {
        return DB::transaction(function () use ($admin, $requestUid, $confirmation): McpPageDeletionReview {
            $request = McpPageDeletionRequest::query()->findOrFail($requestUid);
            $page = PageFinder::requireLockedByUid($request->page_uid);
            $request = McpPageDeletionRequest::query()->lockForUpdate()->findOrFail($requestUid);

            if ($this->context->isActive() || !$this->isWorkspaceAdmin($admin, $page)) {
                throw (new AuthorizationException())->asNotFound();
            }

            $token = McpAccessToken::query()->with('principal')->find($request->token_uid);
            if (!$this->matches($request, $page) || $token === null
                || $token->revoked_at !== null || $token->isExpired()
                || !$token->hasScope(McpAccessTokenIssuer::SCOPE_DELETE)
                || $token->principal_user_uid !== $page->owner_user_uid
                || !McpAccessTokenIssuer::principalCanUseMcp($token->principal)) {
                throw new DomainRuleViolation('The deletion request has expired or the page has changed.');
            }

            if ($confirmation !== null) {
                if ($confirmation !== $page->title) {
                    throw new DomainRuleViolation('Type the page title exactly to authorize permanent deletion.');
                }

                $request->forceFill(['approved_by_user_uid' => $admin->uid])->save();
            }

            return new McpPageDeletionReview($request, $page, $token);
        });
    }

    /** Called inside the page deletion transaction with the page and workspace locked. */
    public function requireApproval(Page $page, string $requestUid): string
    {
        $request = McpPageDeletionRequest::query()->where('page_uid', $page->uid)
            ->where('token_uid', $this->context->accessTokenUid())->lockForUpdate()->find($requestUid);
        if ($request === null || !$this->matches($request, $page) || $request->approved_by_user_uid === null) {
            throw new DomainRuleViolation('A current workspace administrator approval is required for this deletion.');
        }

        $admin = User::query()->find($request->approved_by_user_uid);
        if ($admin === null || !$this->isWorkspaceAdmin($admin, $page)) {
            throw new DomainRuleViolation('A current workspace administrator approval is required for this deletion.');
        }

        return $admin->uid;
    }

    private function matches(McpPageDeletionRequest $request, Page $page): bool
    {
        return $request->expires_at->isFuture()
            && $request->page_workspace_uid === $page->workspace_uid
            && $request->version_uid === $page->current_version_uid
            && $request->metadata_revision === $page->metadata_revision
            && $request->preview_access_revision === $page->preview_access_revision
            && $request->page_status === $page->status;
    }

    private function isWorkspaceAdmin(User $admin, Page $page): bool
    {
        return !$admin->is_service_account
            && $this->memberships->resolve($admin->uid, $page->workspace_uid)->role === WorkspaceRole::Admin;
    }
}
