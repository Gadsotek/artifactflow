<?php

declare(strict_types=1);

namespace App\Application\ExternalSharing;

use App\Domain\ExternalSharing\ExternalShareStatus;

enum ExternalShareInventoryView: string
{
    case Current = 'current';
    case Past = 'past';

    public function statusLabel(ExternalShareInventoryItem $share): string
    {
        $canResume = $share->status === ExternalShareStatus::Active
            || ($share->status === ExternalShareStatus::Redeemed && $share->hasOpenViewSession);

        return $this === self::Past && $canResume
            ? 'Temporarily unavailable'
            : ucfirst($share->status->value);
    }

    public function showsOpenSession(ExternalShareInventoryItem $share): bool
    {
        return $this === self::Current
            && $share->status === ExternalShareStatus::Redeemed
            && $share->hasOpenViewSession;
    }
}
