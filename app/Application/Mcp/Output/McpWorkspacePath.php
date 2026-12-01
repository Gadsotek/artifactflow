<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

final readonly class McpWorkspacePath
{
    /** @param list<McpUntrustedText> $names */
    public function __construct(public string $uid, public array $names)
    {
    }

    /** @return array{workspace_uid: string, workspace_path: list<array<string, mixed>>} */
    public function toWire(bool $includeNotice = true): array
    {
        return [
            'workspace_uid' => $this->uid,
            'workspace_path' => array_map(
                static fn (McpUntrustedText $name): array => $name->toWire($includeNotice),
                $this->names,
            ),
        ];
    }
}
