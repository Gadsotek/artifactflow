<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpUntrustedFormat;
use App\Application\Mcp\McpWirePayload;

final readonly class McpWorkspaceListPayload implements McpWirePayload
{
    /**
     * @param list<McpWorkspaceView> $workspaces
     */
    public function __construct(
        public array $workspaces,
        private bool $tree = false,
        private McpUntrustedFormat $format = McpUntrustedFormat::Wrapped,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        return McpDeclaredText::format($this->wrapped(), $this->format, [
            'workspaces[].name',
            'workspaces[].children[].name',
            'workspaces[].children[].children[].name',
        ]);
    }

    /** @return array{workspaces: list<array<string, mixed>>} */
    private function wrapped(): array
    {
        if ($this->tree) {
            $childrenByParent = [];

            foreach ($this->workspaces as $workspace) {
                $childrenByParent[$workspace->parentWorkspaceUid ?? ''][] = $workspace;
            }

            return ['workspaces' => $this->branchesToWire($childrenByParent, null)];
        }

        return [
            'workspaces' => array_map(
                static fn (McpWorkspaceView $workspace): array => $workspace->toWire(),
                $this->workspaces,
            ),
        ];
    }

    /**
     * @param array<string, list<McpWorkspaceView>> $childrenByParent
     * @return list<array<string, mixed>>
     */
    private function branchesToWire(array $childrenByParent, ?string $parentUid): array
    {
        return array_map(
            fn (McpWorkspaceView $workspace): array => [
                ...$workspace->toWire(),
                'children' => $this->branchesToWire($childrenByParent, $workspace->uid),
            ],
            $childrenByParent[$parentUid ?? ''] ?? [],
        );
    }
}
