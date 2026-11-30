<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Application\Identity\CreateSharedWorkspace;
use App\Application\Mcp\Output\McpUntrustedText;
use App\Domain\Identity\WorkspaceRole;
use App\Domain\PageCatalog\PageAccessMode;
use App\Domain\PageCatalog\PageAccessSubjectType;
use App\Models\PageAccessGrant;
use App\Models\WorkspaceMembershipRemoval;
use Illuminate\Support\Facades\Storage;

final class McpSearchPaginationTest extends McpTestCase
{
    public function test_search_pages_and_counts_only_results_the_token_can_view(): void
    {
        Storage::fake('artifacts');
        $owner = $this->createUser('Pagination Owner', 'search-page-owner@example.test');
        $agent = $this->createServiceAccount('Pagination Agent', 'search-page-agent@example.test');
        $workspaces = app(CreateSharedWorkspace::class);
        $selected = $workspaces->handle($owner, 'Selected');
        $outside = $workspaces->handle($owner, 'Outside');
        $this->addMember($selected, $agent, WorkspaceRole::Reader);
        $this->addMember($outside, $agent, WorkspaceRole::Reader);
        $first = $this->createPageWithApprovedStatus($owner, $selected, 'A Credit note', 'Credit note');
        $hidden = $this->createPageWithApprovedStatus($owner, $selected, 'B Credit note', 'Credit note');
        $hidden->forceFill(['access_mode' => PageAccessMode::Restricted])->save();
        $this->grantUserPageAccess($hidden, $agent, $owner, WorkspaceRole::Reader);
        WorkspaceMembershipRemoval::query()->forceCreate([
            'workspace_uid' => $selected->uid,
            'user_uid' => $agent->uid,
            'removed_at' => now()->addSecond(),
        ]);
        $second = $this->createPageWithApprovedStatus($owner, $selected, 'C Credit note', 'Credit note');
        $this->createPageWithApprovedStatus($owner, $outside, 'D Credit note', 'Credit note');
        $grantedOutsideScope = $this->createPageWithApprovedStatus($owner, $selected, 'E Credit note', 'Credit note');
        $grantedOutsideScope->forceFill(['access_mode' => PageAccessMode::Restricted])->save();
        PageAccessGrant::query()->forceCreate([
            'page_uid' => $grantedOutsideScope->uid,
            'subject_type' => PageAccessSubjectType::Workspace,
            'subject_uid' => $outside->uid,
            'role' => WorkspaceRole::Reader,
            'granted_by_user_uid' => $owner->uid,
        ]);
        $token = $this->issueToken($agent, ['mcp:search'], workspaceUids: [$selected->uid])->plainTextToken;
        $arguments = ['query' => 'credit note', 'sort' => 'title', 'limit' => 1];

        $pageOne = $this->successfulToolPayload($this->callTool($token, 'search', $arguments));
        $this->assertSame(2, $pageOne['total_count']);
        $this->assertSame([$first->uid], array_column($this->payloadList($pageOne, 'results'), 'uid'));
        $cursor = $this->payloadString($pageOne, 'next_cursor');

        $pageTwo = $this->successfulToolPayload($this->callTool($token, 'search', [
            ...$arguments,
            'cursor' => $cursor,
        ]));
        $this->assertSame(2, $pageTwo['total_count']);
        $this->assertSame([$second->uid], array_column($this->payloadList($pageTwo, 'results'), 'uid'));
        $this->assertNull($pageTwo['next_cursor']);

        $bothWorkspaces = $this->issueToken($agent, ['mcp:search'], workspaceUids: [$selected->uid, $outside->uid])->plainTextToken;
        $throughWorkspaceGrant = $this->successfulToolPayload($this->callTool($bothWorkspaces, 'search', [
            ...$arguments, 'workspace_uid' => $selected->uid, 'limit' => 10,
        ]));
        $this->assertSame(3, $throughWorkspaceGrant['total_count']);
        $this->assertSame(
            [$first->uid, $second->uid, $grantedOutsideScope->uid],
            array_column($this->payloadList($throughWorkspaceGrant, 'results'), 'uid'),
        );
    }

    public function test_broad_search_stays_inline_and_has_one_notice_per_response(): void
    {
        Storage::fake('artifacts');
        $owner = $this->createUser('Pagination Owner', 'search-size-owner@example.test');
        $agent = $this->createServiceAccount('Pagination Agent', 'search-size-agent@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($owner, 'Credit notes');
        $this->addMember($workspace, $agent, WorkspaceRole::Reader);
        $expected = [];

        for ($i = 10; $i < 32; ++$i) {
            $expected[] = $this->createPageWithApprovedStatus(
                actor: $owner,
                workspace: $workspace,
                title: 'Credit note ' . $i,
                content: '# Credit note body',
                description: str_repeat('Credit note supporting evidence. ', 8),
                tagNames: ['credit-note', 'reconciliation'],
            )->uid;
        }

        $token = $this->issueToken($agent, ['mcp:search', 'mcp:read'])->plainTextToken;
        $arguments = ['query' => 'credit note', 'sort' => 'title', 'limit' => 20, 'include_snippet' => true];
        $returned = [];
        $cursor = null;

        for ($page = 0; $page < count($expected); ++$page) {
            $response = $this->callTool($token, 'search', $cursor === null
                ? $arguments
                : [...$arguments, 'cursor' => $cursor]);
            $payload = $this->successfulToolPayload($response);
            $text = $response->json('result.content.0.text');
            $this->assertIsString($text);
            $this->assertLessThanOrEqual(5_000, strlen($text));
            $this->assertSame(1, substr_count($text, McpUntrustedText::PROMPT_READ_FIRST));
            $this->assertSame(count($expected), $payload['total_count']);
            $this->assertSame(McpUntrustedText::PROMPT_READ_FIRST, array_key_first($payload) === 'prompt_read_first'
                ? $payload['prompt_read_first']
                : null);
            $results = $this->payloadList($payload, 'results');
            $this->assertNotEmpty($results);
            $this->assertLessThanOrEqual(20, count($results));
            $title = $this->payloadArray($results[0], 'title');
            $this->assertSame('artifactflow.untrusted_data', $title['kind']);
            $this->assertArrayNotHasKey('prompt_read_first', $title);
            $returned = [...$returned, ...array_column($results, 'uid')];
            $cursor = $payload['next_cursor'];

            if ($cursor === null) {
                break;
            }

            $this->assertIsString($cursor);
        }

        $this->assertSame($expected, $returned);
        $this->assertNull($cursor);

        $expanded = $this->callTool($token, 'search', [
            ...$arguments, 'response_budget_bytes' => 20_000, 'untrusted_format' => 'declared',
        ]);
        $payload = $this->successfulToolPayload($expanded);
        $bytes = $expanded->json('result.content.0.text');
        $this->assertIsString($bytes);
        $this->assertLessThanOrEqual(20_000, strlen($bytes));
        $this->assertSame(array_slice($expected, 0, 20), array_column($this->payloadList($payload, 'results'), 'uid'));
        $this->assertSame('20', $payload['next_cursor']);
        $this->assertFalse($payload['truncated']);

        $next = $this->successfulToolPayload($this->callTool($token, 'search', [
            ...$arguments, 'response_budget_bytes' => 20_000, 'untrusted_format' => 'declared', 'cursor' => '20',
        ]));
        $this->assertSame(array_slice($expected, 20), array_column($this->payloadList($next, 'results'), 'uid'));
        $this->assertNull($next['next_cursor']);
    }

    public function test_rejects_out_of_range_limits_and_malformed_cursors(): void
    {
        $agent = $this->createServiceAccount('Pagination Agent', 'search-input-agent@example.test');
        $token = $this->issueToken($agent, ['mcp:search'])->plainTextToken;

        foreach ([['limit' => 0], ['limit' => 21], ['limit' => '2'], ['cursor' => 'invalid cursor'],
            ['response_budget_bytes' => 4_999], ['response_budget_bytes' => 20_001], ['response_budget_bytes' => '20000']] as $arguments) {
            $this->assertSame('invalid_request', $this->toolErrorPayload($this->callTool($token, 'search', $arguments))['type']);
        }
    }
}
