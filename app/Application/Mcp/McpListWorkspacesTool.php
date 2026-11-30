<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Application\Mcp\Output\McpWorkspaceListPayload;
use App\Application\Mcp\Output\McpWorkspaceView;
use App\Application\PageCatalog\VisibleWorkspacePageCounts;
use App\Models\McpAccessToken;
use App\Models\User;

/**
 * MCP list_workspaces tool: the workspaces the actor belongs to, narrowed to
 * the token's workspace scope.
 */
final readonly class McpListWorkspacesTool
{
    public function __construct(
        private McpWorkspaceListing $workspaceListing,
        private VisibleWorkspacePageCounts $pageCounts,
    ) {
    }

    public function handle(User $actor, McpAccessToken $token, bool $tree, McpUntrustedFormat $format, bool $includePageCounts = false): McpToolResult
    {
        $workspaces = $this->workspaceListing->forActor($actor, $token);
        return McpToolResult::success(new McpWorkspaceListPayload(
            $includePageCounts ? $this->withCounts($actor, $workspaces) : $workspaces,
            $tree,
            $format,
        ));
    }

    /**
     * @param list<McpWorkspaceView> $workspaces
     * @return list<McpWorkspaceView>
     */
    private function withCounts(User $actor, array $workspaces): array
    {
        $own = $this->pageCounts->forWorkspaces($actor, array_column($workspaces, 'uid'));
        $parents = array_column($workspaces, 'parentWorkspaceUid', 'uid');
        $subtrees = [];
        foreach ($own as $uid => $count) {
            for ($current = $uid; $current !== null; $current = $parents[$current] ?? null) {
                $subtrees[$current] = ($subtrees[$current] ?? 0) + $count;
            }
        }

        return array_map(static fn (McpWorkspaceView $workspace): McpWorkspaceView => new McpWorkspaceView(
            $workspace->uid,
            $workspace->name,
            $workspace->parentWorkspaceUid,
            $own[$workspace->uid] ?? 0,
            $subtrees[$workspace->uid] ?? 0,
            $workspace->hubPageUid,
        ), $workspaces);
    }
}
