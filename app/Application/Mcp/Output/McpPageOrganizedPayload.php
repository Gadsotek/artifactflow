<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpUntrustedFormat;
use App\Application\Mcp\McpWirePayload;

final readonly class McpPageOrganizedPayload implements McpWirePayload
{
    public function __construct(
        public McpPageView $page,
        public ?string $currentVersionUid,
        public ?string $parentPageUid,
        public ?string $categoryUid,
        private McpUntrustedFormat $format = McpUntrustedFormat::Wrapped,
        private ?bool $isHub = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        $payload = $this->page->toWire();
        $payload['current_version_uid'] = $this->currentVersionUid;
        $payload['parent_page_uid'] = $this->parentPageUid;
        $payload['category_uid'] = $this->categoryUid;
        if ($this->isHub !== null) {
            $payload['is_hub'] = $this->isHub;
        }

        if ($this->format === McpUntrustedFormat::Declared && $this->categoryUid === null) {
            $payload['category'] = null;
        }

        return McpDeclaredText::format($payload, $this->format, ['title', 'description', 'tags[]', 'category']);
    }
}
