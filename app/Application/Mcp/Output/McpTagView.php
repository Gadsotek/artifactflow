<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpWirePayload;

final readonly class McpTagView implements McpWirePayload
{
    public function __construct(
        public string $uid,
        public McpUntrustedText $name,
        public McpUntrustedText $slug,
        public ?int $pageCount = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        $payload = [
            'uid' => $this->uid,
            'name' => $this->name->toWire(),
            'slug' => $this->slug->toWire(),
        ];
        if ($this->pageCount !== null) {
            $payload['page_count'] = $this->pageCount;
        }

        return $payload;
    }
}
