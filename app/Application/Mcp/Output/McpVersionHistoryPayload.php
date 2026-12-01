<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpUntrustedFormat;
use App\Application\Mcp\McpWirePayload;
use App\Models\PageVersion;

final readonly class McpVersionHistoryPayload implements McpWirePayload
{
    /** @param list<PageVersion> $versions */
    public function __construct(
        private string $pageUid,
        private ?string $currentVersionUid,
        private array $versions,
        private ?string $nextCursor,
        private McpUntrustedFormat $format,
    ) {
    }

    /** @return array<string, mixed> */
    public function toWire(): array
    {
        return McpDeclaredText::format([
            'page_uid' => $this->pageUid,
            'current_version_uid' => $this->currentVersionUid,
            'next_cursor' => $this->nextCursor,
            'versions' => array_map(static fn (PageVersion $version): array => [
                'uid' => $version->uid,
                'version_number' => $version->version_number,
                'created_at' => $version->created_at?->toISOString(),
                'source' => $version->source->value,
                'change_summary' => $version->change_summary === null ? null : (new McpUntrustedText($version->change_summary))->toWire(),
            ], $this->versions),
        ], $this->format, ['versions[].change_summary']);
    }
}
