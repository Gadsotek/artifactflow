<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpUntrustedFormat;
use App\Application\Mcp\McpWirePayload;

final readonly class McpCategoryCreatedPayload implements McpWirePayload
{
    public function __construct(
        public McpCategoryView $category,
        private McpUntrustedFormat $format = McpUntrustedFormat::Wrapped,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        return McpDeclaredText::format([
            'uid' => $this->category->uid,
            'workspace_uid' => $this->category->workspaceUid,
            'name' => $this->category->name->toWire(),
            'slug' => $this->category->slug->toWire(),
        ], $this->format, ['name', 'slug']);
    }
}
