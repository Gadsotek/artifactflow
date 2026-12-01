<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Application\Identity\EffectiveWorkspaceMembershipResolver;
use App\Application\Mcp\Output\McpUntrustedText;
use App\Application\Mcp\Output\McpWorkspacePath;
use App\Application\Mcp\Output\McpWorkspaceView;
use App\Models\McpAccessToken;
use App\Models\User;
use App\Models\Workspace;

/**
 * Read query for the MCP list_workspaces tool: the workspaces an actor belongs
 * to, narrowed to the token's workspace scope.
 */
final readonly class McpWorkspaceListing
{
    public function __construct(
        private EffectiveWorkspaceMembershipResolver $memberships,
        private McpRequestContext $context,
        private \App\Application\PageCatalog\PageHubs $hubs,
    ) {
    }

    /**
     * @return list<McpWorkspaceView>
     */
    public function forActor(User $actor, McpAccessToken $token): array
    {
        return array_values($this->visibleByUid($actor, $token->workspaceUids(), includeHubs: true));
    }

    /**
     * Only membership-visible workspaces in the exact token scope contribute
     * names. A direct page grant alone does not disclose workspace metadata.
     *
     * @param list<string> $workspaceUids
     * @return array<string, McpWorkspacePath>
     */
    public function pathsFor(User $actor, array $workspaceUids): array
    {
        if ($workspaceUids === []) {
            return [];
        }

        $visible = $this->visibleByUid($actor, $this->context->workspaceUids());
        $paths = [];

        foreach ($workspaceUids as $uid) {
            $names = [];

            for ($current = $visible[$uid] ?? null; $current !== null && !isset($names[$current->uid]);) {
                $names[$current->uid] = $current->name;
                $current = $visible[$current->parentWorkspaceUid ?? ''] ?? null;
            }

            if ($names !== []) {
                $paths[$uid] = new McpWorkspacePath($uid, array_reverse(array_values($names)));
            }
        }

        return $paths;
    }

    /**
     * @param list<string>|null $tokenWorkspaceUids
     * @return array<string, McpWorkspaceView>
     */
    private function visibleByUid(User $actor, ?array $tokenWorkspaceUids, bool $includeHubs = false): array
    {
        $workspaceUids = $this->memberships->workspaceUidsFor($actor->uid);
        if ($tokenWorkspaceUids !== null) {
            $workspaceUids = array_values(array_intersect($workspaceUids, $tokenWorkspaceUids));
        }

        $workspacesByUid = Workspace::query()
            ->whereIn('uid', $workspaceUids)
            ->orderBy('name')
            ->get(['uid', 'name', 'parent_workspace_uid'])
            ->keyBy('uid');

        $visible = [];
        $hubs = $includeHubs ? $this->hubs->workspaceHubUids($actor, $workspaceUids) : [];

        foreach ($workspacesByUid as $workspace) {
            $visible[$workspace->uid] = new McpWorkspaceView(
                uid: $workspace->uid,
                name: new McpUntrustedText($workspace->name),
                parentWorkspaceUid: $workspacesByUid->get($workspace->parent_workspace_uid ?? '')?->uid,
                hubPageUid: $hubs[$workspace->uid] ?? null,
            );
        }

        return $visible;
    }
}
