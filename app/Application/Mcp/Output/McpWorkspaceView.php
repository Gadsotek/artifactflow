<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpWirePayload;

final readonly class McpWorkspaceView implements McpWirePayload
{
    public function __construct(
        public string $uid,
        public McpUntrustedText $name,
        public ?string $parentWorkspaceUid = null,
        public ?int $pageCount = null,
        public ?int $subtreePageCount = null,
        public ?string $hubPageUid = null,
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
            'parent_workspace_uid' => $this->parentWorkspaceUid,
        ];
        if ($this->pageCount !== null) {
            $payload['page_count'] = $this->pageCount;
            $payload['subtree_page_count'] = $this->subtreePageCount;
        }
        if ($this->hubPageUid !== null) {
            $payload['hub_page_uid'] = $this->hubPageUid;
        }

        return $payload;
    }
}
