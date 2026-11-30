<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Application\Identity\CreateSharedWorkspace;
use App\Domain\Identity\WorkspaceRole;
use App\Domain\PageCatalog\PageStatus;
use App\Models\Page;
use Illuminate\Support\Facades\Storage;

final class McpPageLifecycleTest extends McpTestCase
{
    public function test_mcp_create_can_start_deprecated_but_cannot_bypass_archive_authority(): void
    {
        Storage::fake('artifacts');
        $agent = $this->createServiceAccount('Import agent', 'deprecated-import@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($agent, 'Historical imports');
        $token = $this->issueToken($agent, ['mcp:create'])->plainTextToken;
        $arguments = [
            'workspace_uid' => $workspace->uid, 'type' => 'markdown', 'title' => 'Retired procedure',
            'content' => '# Retired', 'change_summary' => 'Preserve the retired procedure.',
        ];
        $page = $this->successfulToolPayload($this->callTool($token, 'create', [...$arguments, 'status' => 'deprecated']));
        self::assertSame(PageStatus::Deprecated, Page::query()->findOrFail($this->payloadString($page, 'uid'))->status);
        $error = $this->toolErrorPayload($this->callTool($token, 'create', [...$arguments, 'status' => 'archived']));
        self::assertSame('invalid_request', $error['type']);
    }

    public function test_archive_and_restore_require_explicit_consent_scope_and_ownership(): void
    {
        Storage::fake('artifacts');
        $owner = $this->createUser('Workspace admin', 'archive-admin@example.test');
        $agent = $this->createServiceAccount('Archive agent', 'archive-agent@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($owner, 'Archive tests');
        $this->addMember($workspace, $agent, WorkspaceRole::Editor);
        $owned = $this->createPageWithApprovedStatus($agent, $workspace, 'Agent page', '# Owned');
        $foreign = $this->createPageWithApprovedStatus($owner, $workspace, 'Other page', '# Other');
        $token = $this->issueToken($agent, ['mcp:archive'])->plainTextToken;
        $ordinaryToken = $this->issueToken($agent, ['mcp:organize'])->plainTextToken;
        $args = ['page_uid' => $owned->uid, 'confirmed' => true];
        self::assertSame('insufficient_scope', $this->toolErrorPayload($this->callTool($ordinaryToken, 'archive_page', $args))['type']);
        self::assertSame('invalid_request', $this->toolErrorPayload($this->callTool($token, 'archive_page', [...$args, 'confirmed' => false]))['type']);
        self::assertSame('not_found', $this->toolErrorPayload($this->callTool($token, 'archive_page', [...$args, 'page_uid' => $foreign->uid]))['type']);
        $this->successfulToolPayload($this->callTool($token, 'archive_page', $args));
        self::assertSame(PageStatus::Archived, $owned->refresh()->status);
        $this->successfulToolPayload($this->callTool($token, 'archive_page', [...$args, 'archived' => false]));
        self::assertSame(PageStatus::Draft, $owned->refresh()->status);
    }

    public function test_hard_delete_requires_fresh_human_approval_bound_to_token_and_page_snapshot(): void
    {
        Storage::fake('artifacts');
        $admin = $this->createUser('Deletion admin', 'deletion-admin@example.test');
        $agent = $this->createServiceAccount('Deletion agent', 'deletion-agent@example.test');
        $editor = $this->createUser('Deletion editor', 'deletion-editor@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($admin, 'Deletion tests');
        $this->addMember($workspace, $agent, WorkspaceRole::Editor);
        $this->addMember($workspace, $editor, WorkspaceRole::Editor);
        $page = $this->createPageWithApprovedStatus($agent, $workspace, 'Disposable page', '# Test only');
        $token = $this->issueToken($agent, ['mcp:delete'])->plainTextToken;
        $other = $this->issueToken($agent, ['mcp:delete'])->plainTextToken;
        $archiveToken = $this->issueToken($agent, ['mcp:archive'])->plainTextToken;
        $args = ['page_uid' => $page->uid];
        self::assertSame('insufficient_scope', $this->toolErrorPayload($this->callTool($archiveToken, 'delete_page', $args))['type']);

        $challenge = $this->successfulToolPayload($this->callTool($token, 'delete_page', $args));
        $approvalUrl = $this->payloadString($challenge, 'approval_url');
        $confirm = [...$args, 'request_uid' => $this->payloadString($challenge, 'request_uid'), 'confirmation' => $page->title];
        self::assertSame('invalid_request', $this->toolErrorPayload($this->callTool($token, 'delete_page', $confirm))['type']);
        $this->flushHeaders();
        $this->actingAs($editor)->get($approvalUrl)->assertNotFound();
        $this->actingAs($admin)->get($approvalUrl)->assertOk()->assertSee($page->title)->assertSee($agent->name);
        $this->post($approvalUrl, ['confirmation' => $page->title])->assertRedirect();
        self::assertSame('invalid_request', $this->toolErrorPayload($this->callTool($other, 'delete_page', $confirm))['type']);
        $page->increment('metadata_revision');
        self::assertSame('invalid_request', $this->toolErrorPayload($this->callTool($token, 'delete_page', $confirm))['type']);

        $expired = $this->successfulToolPayload($this->callTool($token, 'delete_page', $args));
        $this->travel(11)->minutes();
        $this->flushHeaders();
        $this->actingAs($admin)->get($this->payloadString($expired, 'approval_url'))->assertGone();

        $challenge = $this->successfulToolPayload($this->callTool($token, 'delete_page', $args));
        $this->flushHeaders();
        $this->actingAs($admin)->post($this->payloadString($challenge, 'approval_url'), ['confirmation' => $page->title])->assertRedirect();
        $confirm['request_uid'] = $this->payloadString($challenge, 'request_uid');
        $this->successfulToolPayload($this->callTool($token, 'delete_page', $confirm));
        self::assertFalse(Page::query()->whereKey($page->uid)->exists());
        self::assertSame('not_found', $this->toolErrorPayload($this->callTool($token, 'delete_page', $confirm))['type']);
    }
}
