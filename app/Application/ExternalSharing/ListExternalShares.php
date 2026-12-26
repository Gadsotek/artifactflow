<?php

declare(strict_types=1);

namespace App\Application\ExternalSharing;

use App\Application\PageCatalog\PageAccess;
use App\Application\PageCatalog\PageFinder;
use App\Domain\DomainRuleViolation;
use App\Domain\ExternalSharing\ExternalShareSessionKind;
use App\Models\ExternalShare;
use App\Models\ExternalShareSession;
use App\Models\Page;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

final readonly class ListExternalShares
{
    public function __construct(
        private PageAccess $access,
        private ExternalShareStatusResolver $statuses,
        private ActiveExternalShares $activeShares,
    ) {
    }

    /**
     * @throws AuthorizationException
     */
    public function forPage(
        User $actor,
        string $pageUid,
        int $pageSize = 50,
        ?CarbonImmutable $beforeCreatedAt = null,
        ?string $beforeUid = null,
        bool $forMcp = false,
    ): ExternalShareInventoryPage {
        if ($pageSize < 1 || $pageSize > 100) {
            throw new InvalidArgumentException('External share inventory page size must be between 1 and 100.');
        }

        if (($beforeCreatedAt === null) !== ($beforeUid === null)) {
            throw new InvalidArgumentException('External share inventory cursor fields must be supplied together.');
        }

        $page = PageFinder::requireByUid($pageUid);
        if ($forMcp) {
            $this->ensureMcpOwner($actor, $page);
        } else {
            $this->ensureHumanAccessManager($actor, $page);
        }

        return $this->paginate(
            ExternalShare::query()->where('page_uid', $page->uid),
            $page,
            CarbonImmutable::now(),
            $pageSize,
            $beforeCreatedAt,
            $beforeUid,
        );
    }

    public function forBrowser(
        User $actor,
        string $pageUid,
        ExternalShareInventoryView $view,
        ?string $cursorUid,
        bool $sharingAvailable,
    ): ExternalShareInventoryPage {
        $page = PageFinder::requireByUid($pageUid);
        $this->ensureHumanAccessManager($actor, $page);
        $now = CarbonImmutable::now();
        $query = ExternalShare::query()->where('page_uid', $page->uid);
        $current = $sharingAvailable ? $this->activeShares->currentAccessForPage($page->uid, $now) : [];

        if ($view === ExternalShareInventoryView::Current) {
            $query->whereIn('external_shares.uid', $current);
        } else {
            $query->whereNotIn('external_shares.uid', $current);
        }

        $cursor = $cursorUid === null
            ? null
            : (clone $query)->whereKey($cursorUid)->firstOrFail(['uid', 'created_at']);

        return $this->paginate($query, $page, $now, 50, $cursor?->created_at, $cursor?->uid);
    }

    /**
     * @param Builder<ExternalShare> $query
     */
    private function paginate(
        Builder $query,
        Page $page,
        CarbonImmutable $now,
        int $pageSize,
        ?CarbonImmutable $beforeCreatedAt,
        ?string $beforeUid,
    ): ExternalShareInventoryPage {
        $items = [];

        if ($beforeCreatedAt instanceof CarbonImmutable && is_string($beforeUid)) {
            $query->where(function (Builder $cursor) use ($beforeCreatedAt, $beforeUid): void {
                $cursor
                    ->where('created_at', '<', $beforeCreatedAt)
                    ->orWhere(function (Builder $sameTimestamp) use ($beforeCreatedAt, $beforeUid): void {
                        $sameTimestamp
                            ->where('created_at', '=', $beforeCreatedAt)
                            ->where('uid', '<', $beforeUid);
                    });
            });
        }

        $shares = $query
            ->with(['creator:uid,name', 'revoker:uid,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('uid')
            ->limit($pageSize + 1)
            ->get();
        $hasMore = $shares->count() > $pageSize;
        $visibleShares = $shares->take($pageSize);
        $shareUids = $visibleShares
            ->map(static fn (ExternalShare $share): string => $share->uid)
            ->values()
            ->all();
        $openViewSessionShareUids = ExternalShareSession::query()
            ->whereIn('external_share_uid', $shareUids)
            ->where('kind', ExternalShareSessionKind::View->value)
            ->whereNull('consumed_at')
            ->whereNull('expires_at')
            ->distinct()
            ->get(['external_share_uid'])
            ->map(static fn (ExternalShareSession $session): string => $session->external_share_uid)
            ->all();
        $openViewSessions = array_fill_keys($openViewSessionShareUids, true);

        foreach ($visibleShares as $share) {
            $items[] = new ExternalShareInventoryItem(
                uid: $share->uid,
                mode: $share->mode,
                status: $this->statuses->resolve($share, $page, $now),
                expiresAt: $share->expires_at,
                createdByUserUid: $share->created_by_user_uid,
                createdByName: $share->creator->name,
                createdAt: $share->created_at,
                redeemedAt: $share->redeemed_at,
                revokedAt: $share->revoked_at,
                revokedByUserUid: $share->revoked_by_user_uid,
                revokedByName: $share->revoker?->name,
                firstViewedAt: $share->first_viewed_at,
                lastViewedAt: $share->last_viewed_at,
                viewSessionCount: $share->view_session_count,
                hasOpenViewSession: isset($openViewSessions[$share->uid]),
                pinnedVersionUid: $share->pinned_version_uid,
            );
        }

        return new ExternalShareInventoryPage(
            items: $items,
            hasMore: $hasMore,
            activeCount: $this->activeShares->countForPage($page->uid, $now),
        );
    }

    public function forMcp(User $actor, string $pageUid, int $limit, ?string $cursorUid): ExternalShareInventoryPage
    {
        $page = PageFinder::requireByUid($pageUid);
        $this->ensureMcpOwner($actor, $page);
        $cursor = $cursorUid === null ? null : ExternalShare::query()->whereKey($cursorUid)->where('page_uid', $pageUid)->first(['uid', 'created_at']);
        if ($cursorUid !== null && $cursor === null) {
            throw new DomainRuleViolation('Invalid external share cursor.');
        }

        return $this->forPage($actor, $pageUid, $limit, $cursor?->created_at, $cursor?->uid, forMcp: true);
    }

    private function ensureMcpOwner(User $actor, Page $page): void
    {
        if (!$this->access->canManageOwnedPageViaMcp($actor, $page)) {
            throw new AuthorizationException('The page is unavailable.');
        }
    }

    private function ensureHumanAccessManager(User $actor, Page $page): void
    {
        if ($actor->is_service_account) {
            throw new AuthorizationException('Only human access managers can inspect external shares.');
        }

        $this->access->ensureCanManageAccess($actor, $page);
    }
}
