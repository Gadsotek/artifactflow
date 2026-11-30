<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\ExternalSharing\ExternalShareInventoryItem;
use App\Application\ExternalSharing\ExternalShareInventoryPage;
use App\Application\Mcp\McpWirePayload;

final readonly class McpExternalShareInventory implements McpWirePayload
{
    public function __construct(private ExternalShareInventoryPage $inventory)
    {
    }

    /** @return array<string, mixed> */
    public function toWire(): array
    {
        $shares = $this->inventory->items;
        $last = end($shares);

        return [
            'shares' => array_map(static fn (ExternalShareInventoryItem $share): array => [
                'share_uid' => $share->uid,
                'mode' => $share->mode->value,
                'status' => $share->status->value,
                'pinned_version_uid' => $share->pinnedVersionUid,
                'created_at' => $share->createdAt->toISOString(),
                'expires_at' => $share->expiresAt?->toISOString(),
                'revoked_at' => $share->revokedAt?->toISOString(),
                'view_session_count' => $share->viewSessionCount,
                'has_open_view_session' => $share->hasOpenViewSession,
            ], $shares),
            'active_count' => $this->inventory->activeCount,
            'next_cursor' => $this->inventory->hasMore && $last !== false ? $last->uid : null,
        ];
    }
}
