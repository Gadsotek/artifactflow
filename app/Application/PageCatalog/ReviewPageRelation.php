<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Application\Mcp\McpRequestContext;
use App\Domain\DomainRuleViolation;
use App\Domain\Events\DomainEventType;
use App\Domain\PageCatalog\PageRelationState;
use App\Domain\PageCatalog\PageRelationType;
use App\Domain\PageCatalog\PageStatus;
use App\Models\Page;
use App\Models\PageRelation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final readonly class ReviewPageRelation
{
    public function __construct(
        private PageRelations $relations,
        private PageAccess $access,
        private McpRequestContext $mcp,
        private DeprecatePage $deprecate,
    ) {
    }

    public function allowed(User $actor, PageRelation $relation, Page $source, Page $target): bool
    {
        if ($source->status === PageStatus::Archived || $target->status === PageStatus::Archived
            || !$this->access->canEdit($actor, $source) || !$this->access->canEdit($actor, $target)) {
            return false;
        }
        if ($this->mcp->isActive()) {
            return config()->boolean('pages.mcp_self_confirm_supersession')
                && $this->mcp->accessTokenUid() === $relation->mcp_access_token_uid
                && $actor->uid === $source->owner_user_uid && $actor->uid === $target->owner_user_uid;
        }

        return !$actor->is_service_account
            && ($actor->uid === $target->owner_user_uid || $this->access->canManageAccess($actor, $target));
    }

    public function handle(User $actor, string $uid, string $decision, ?string $snapshot = null): void
    {
        DB::transaction(function () use ($actor, $uid, $decision, $snapshot): void {
            $this->relations->lockGraph();
            $relation = PageRelation::query()->find($uid);
            if ($relation === null) {
                throw new AuthorizationException('The page relation is unavailable.');
            }
            $pages = $this->relations->lockPages([$relation->source_page_uid, $relation->target_page_uid]);
            $source = $pages[$relation->source_page_uid] ?? null;
            $target = $pages[$relation->target_page_uid] ?? null;
            $this->access->flushCache();
            if ($source === null || $target === null || !$this->allowed($actor, $relation, $source, $target)) {
                throw new AuthorizationException('The page relation is unavailable.');
            }
            $relation->refresh();
            if (!$this->mcp->isActive() && in_array($decision, ['accept', 'complements', 'conflicts_with'], true)
                && $snapshot !== self::snapshot($relation, $source, $target)) {
                throw new DomainRuleViolation('This proposal or one of its pages changed. Review the current versions before deciding.');
            }
            if ($decision === 'remove' || ($decision === 'reject' && $relation->state === PageRelationState::Proposed)) {
                $relation->delete();
            } elseif ($relation->state === PageRelationState::Proposed && $decision === 'accept') {
                $this->accept($actor, $relation, $source, $target);
            } elseif ($relation->state === PageRelationState::Proposed && in_array($decision, ['complements', 'conflicts_with'], true)) {
                $this->relations->persist($actor, $source, [new PageRelationDeclaration(PageRelationType::from($decision), $target->uid, $relation->note)], $pages);
                $relation->delete();
            } else {
                throw new DomainRuleViolation('The requested relation decision is unavailable.');
            }
            $this->relations->record($actor, $relation, DomainEventType::PageRelationReviewed, 'Page relation reviewed.', $decision);
        });
    }

    public static function snapshot(PageRelation $relation, Page $source, Page $target): string
    {
        return hash('sha256', implode('|', [
            $relation->uid, $relation->state->value, $relation->note,
            $source->current_version_uid, $source->metadata_revision, $source->status->value,
            $target->current_version_uid, $target->metadata_revision, $target->status->value,
        ]));
    }

    private function accept(User $actor, PageRelation $relation, Page $source, Page $target): void
    {
        $this->relations->ensureAcyclic($source->uid, $target->uid);
        if (PageRelation::query()->where('target_page_uid', $target->uid)->where('type', PageRelationType::Supersedes)
            ->where('state', PageRelationState::Confirmed)->exists()) {
            throw new DomainRuleViolation('This page already has a confirmed successor.');
        }
        $relation->forceFill(['state' => PageRelationState::Confirmed])->save();
        if (config()->boolean('pages.supersession_deprecates') && $target->status !== PageStatus::Deprecated) {
            $this->deprecate->handle($actor, new DeprecatePageCommand($target->uid), allowDraft: true);
        }
    }
}
