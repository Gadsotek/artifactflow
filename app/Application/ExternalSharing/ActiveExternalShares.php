<?php

declare(strict_types=1);

namespace App\Application\ExternalSharing;

use App\Domain\ExternalSharing\ExternalShareMode;
use App\Domain\ExternalSharing\ExternalShareSessionKind;
use App\Domain\PageCatalog\PageStatus;
use App\Models\ExternalShare;
use App\Models\ExternalShareSession;
use App\Models\PageVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class ActiveExternalShares
{
    public function countForPage(string $pageUid, CarbonImmutable $now): int
    {
        return $this->activeLinks($now)->where('external_shares.page_uid', $pageUid)->count();
    }

    public function countForInstallation(CarbonImmutable $now): int
    {
        return $this->activeLinks($now)->count();
    }

    /**
     * @return Builder<ExternalShare>
     */
    private function activeLinks(CarbonImmutable $now): Builder
    {
        return $this->eligibleLinks($now)->whereNull('external_shares.redeemed_at');
    }

    /**
     * A redeemed link no longer counts against the creation limit, but a
     * manager still needs to see and revoke its surviving view session.
     *
     * @return Builder<ExternalShare>
     */
    public function currentAccessForPage(string $pageUid, CarbonImmutable $now): Builder
    {
        return $this->eligibleLinks($now)
            ->select('external_shares.uid')
            ->where('external_shares.page_uid', $pageUid)
            ->whereNotNull('pages.current_version_uid')
            ->where(static fn (Builder $links): Builder => $links->whereNull('external_shares.redeemed_at')
                ->orWhereExists(ExternalShareSession::query()->select('external_share_sessions.uid')
                    ->whereColumn('external_share_sessions.external_share_uid', 'external_shares.uid')
                    ->where('external_share_sessions.kind', ExternalShareSessionKind::View->value)
                    ->whereNull('external_share_sessions.consumed_at')
                    ->whereNull('external_share_sessions.expires_at')));
    }

    /**
     * @return Builder<ExternalShare>
     */
    private function eligibleLinks(CarbonImmutable $now): Builder
    {
        return ExternalShare::query()
            ->join('pages', 'pages.uid', '=', 'external_shares.page_uid')
            ->whereNull('external_shares.revoked_at')
            ->where('pages.status', '!=', PageStatus::Archived)
            ->whereColumn('pages.workspace_uid', 'external_shares.page_workspace_uid')
            ->whereColumn('pages.preview_access_revision', 'external_shares.page_access_revision')
            ->where(static fn (Builder $pins): Builder => $pins->whereNull('external_shares.pinned_version_uid')
                ->orWhereExists(PageVersion::query()->select('page_versions.uid')
                    ->whereColumn('page_versions.uid', 'external_shares.pinned_version_uid')
                    ->whereColumn('page_versions.page_uid', 'external_shares.page_uid')))
            ->where(function (Builder $query) use ($now): void {
                $query
                    ->where('external_shares.mode', ExternalShareMode::OneTime)
                    ->orWhere(function (Builder $expiring) use ($now): void {
                        $expiring
                            ->where('external_shares.mode', ExternalShareMode::ExpiresAt)
                            ->where('external_shares.expires_at', '>', $now);
                    });
            });
    }
}
