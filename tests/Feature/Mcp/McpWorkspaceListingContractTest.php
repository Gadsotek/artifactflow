<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Application\Identity\CreateSharedWorkspace;
use App\Application\Mcp\McpAccessTokenIssuer;
use App\Domain\Identity\WorkspaceRole;
use App\Domain\PageCatalog\PageStatus;
use Illuminate\Support\Facades\Storage;

final class McpWorkspaceListingContractTest extends McpTestCase
{
    public function test_lists_direct_parents_in_the_flat_response_and_can_return_a_tree(): void
    {
        $owner = $this->createUser('Workspace Owner', 'workspace-list-owner@example.test');
        $agent = $this->createServiceAccount('Workspace Agent', 'workspace-list-agent@example.test');
        $create = app(CreateSharedWorkspace::class);
        $company = $create->handle($owner, 'Zeta Company');
        $department = $create->handle($owner, 'Beta Department', $company->uid);
        $project = $create->handle($owner, 'Alpha Project', $department->uid);
        $standalone = $create->handle($owner, 'Gamma Standalone');
        $this->addMember($company, $agent, WorkspaceRole::Reader);
        $this->addMember($standalone, $agent, WorkspaceRole::Reader);
        $token = $this->issueToken($agent, [McpAccessTokenIssuer::SCOPE_SEARCH])->plainTextToken;

        $flat = $this->successfulToolPayload($this->callTool($token, 'list_workspaces'));
        $workspaces = $this->payloadList($flat, 'workspaces');
        $this->assertSame(
            [$project->uid, $department->uid, $standalone->uid, $company->uid],
            array_column($workspaces, 'uid'),
        );
        $this->assertSame(
            [$department->uid, $company->uid, null, null],
            array_column($workspaces, 'parent_workspace_uid'),
        );
        $name = $this->payloadArray($workspaces[0], 'name');
        $this->assertSame('Alpha Project', $name['data']);
        $this->assertSame('artifactflow.untrusted_data', $name['kind']);
        $this->assertArrayNotHasKey('children', $workspaces[0]);
        $this->assertSame($flat, $this->successfulToolPayload($this->callTool($token, 'list_workspaces', ['tree' => false])));

        $tree = $this->successfulToolPayload($this->callTool($token, 'list_workspaces', ['tree' => true]));
        $this->assertSame(['workspaces' => [
            [...$workspaces[2], 'children' => []],
            [...$workspaces[3], 'children' => [
                [...$workspaces[1], 'children' => [
                    [...$workspaces[0], 'children' => []],
                ]],
            ]],
        ]], $tree);
    }

    public function test_a_scoped_token_hides_the_direct_parent_even_when_the_principal_can_access_it(): void
    {
        $owner = $this->createUser('Workspace Owner', 'workspace-scope-owner@example.test');
        $agent = $this->createServiceAccount('Workspace Agent', 'workspace-scope-agent@example.test');
        $create = app(CreateSharedWorkspace::class);
        $root = $create->handle($owner, 'Alpha Company');
        $hidden = $create->handle($owner, 'Hidden Department', $root->uid);
        $project = $create->handle($owner, 'Zeta Project', $hidden->uid);
        $this->addMember($root, $agent, WorkspaceRole::Reader);
        $token = $this->issueToken(
            $agent,
            [McpAccessTokenIssuer::SCOPE_SEARCH],
            workspaceUids: [$root->uid, $project->uid],
        )->plainTextToken;

        $flat = $this->successfulToolPayload($this->callTool($token, 'list_workspaces'));
        $workspaces = $this->payloadList($flat, 'workspaces');
        $this->assertSame([$root->uid, $project->uid], array_column($workspaces, 'uid'));
        $this->assertSame([null, null], array_column($workspaces, 'parent_workspace_uid'));
        $this->assertSame(['workspaces' => [
            [...$workspaces[0], 'children' => []],
            [...$workspaces[1], 'children' => []],
        ]], $this->successfulToolPayload($this->callTool($token, 'list_workspaces', ['tree' => true])));

        Storage::fake('artifacts');
        $this->createPageWithApprovedStatus($owner, $root, 'Root page', '# Root page');
        $this->createPageWithApprovedStatus($owner, $hidden, 'Hidden page', '# Hidden page');
        $this->createPageWithApprovedStatus($owner, $project, 'Project page', '# Project page');
        $archived = $this->createPageWithApprovedStatus($owner, $project, 'Archived page', '# Archived page');
        $archived->forceFill(['status' => PageStatus::Archived])->save();

        $counts = $this->successfulToolPayload($this->callTool($token, 'list_workspaces', [
            'tree' => true, 'include_page_counts' => true,
        ]));
        $this->assertSame([1, 1], array_column($this->payloadList($counts, 'workspaces'), 'page_count'));
        $this->assertSame([1, 1], array_column($this->payloadList($counts, 'workspaces'), 'subtree_page_count'));
    }

    public function test_an_all_workspaces_token_hides_parents_the_principal_cannot_access(): void
    {
        $owner = $this->createUser('Workspace Owner', 'workspace-member-owner@example.test');
        $agent = $this->createServiceAccount('Workspace Agent', 'workspace-member-agent@example.test');
        $create = app(CreateSharedWorkspace::class);
        $hidden = $create->handle($owner, 'Hidden Company');
        $department = $create->handle($owner, 'Department', $hidden->uid);
        $project = $create->handle($owner, 'Project', $department->uid);
        $token = $this->issueToken($agent, [McpAccessTokenIssuer::SCOPE_SEARCH])->plainTextToken;
        $this->assertSame(
            ['workspaces' => []],
            $this->successfulToolPayload($this->callTool($token, 'list_workspaces', ['tree' => true])),
        );

        $this->addMember($department, $agent, WorkspaceRole::Reader);

        $tree = $this->successfulToolPayload($this->callTool($token, 'list_workspaces', ['tree' => true]));
        $roots = $this->payloadList($tree, 'workspaces');
        $this->assertSame([$department->uid], array_column($roots, 'uid'));
        $this->assertSame([null], array_column($roots, 'parent_workspace_uid'));
        $children = $this->payloadList($roots[0], 'children');
        $this->assertSame([$project->uid], array_column($children, 'uid'));
        $this->assertSame([$department->uid], array_column($children, 'parent_workspace_uid'));
    }

    public function test_tree_option_is_discoverable_and_requires_a_search_token_and_boolean_argument(): void
    {
        $agent = $this->createServiceAccount('Workspace Agent', 'workspace-argument-agent@example.test');
        $searchToken = $this->issueToken($agent, [McpAccessTokenIssuer::SCOPE_SEARCH])->plainTextToken;
        $readToken = $this->issueToken($agent, [McpAccessTokenIssuer::SCOPE_READ])->plainTextToken;

        $response = $this->postJsonRpc($searchToken, 'tools/list')->assertOk();
        $tools = $response->json('result.tools');
        $this->assertIsArray($tools);
        $index = array_search('list_workspaces', array_column($tools, 'name'), true);
        $this->assertIsInt($index);
        $response->assertJsonPath("result.tools.{$index}.inputSchema.properties.tree.type", 'boolean');

        $invalid = $this->toolErrorPayload($this->callTool($searchToken, 'list_workspaces', ['tree' => 'yes']));
        $this->assertSame('invalid_request', $invalid['type']);
        $insufficient = $this->toolErrorPayload($this->callTool($readToken, 'list_workspaces', ['tree' => true]));
        $this->assertSame('insufficient_scope', $insufficient['type']);
    }
}
