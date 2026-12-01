<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Application\Administration\InstallationLimitSettings;
use App\Application\Identity\CreateSharedWorkspace;
use App\Domain\Identity\WorkspaceRole;
use App\Domain\PageCatalog\PageAccessMode;
use App\Models\InstallationSettings;
use App\Models\Page;
use App\Models\PageRelation;
use Illuminate\Support\Facades\Storage;

final class McpRelatedPagesTest extends McpTestCase
{
    public function test_a_workspace_hub_is_visible_in_its_scope_and_ranks_first_on_a_match(): void
    {
        Storage::fake('artifacts');
        $agent = $this->createServiceAccount('Hub owner', 'hub-agent@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($agent, 'Handbook');
        $hub = $this->createPageWithApprovedStatus($agent, $workspace, 'Handbook', 'Current reconciliation guidance.');
        $other = $this->createPageWithApprovedStatus($agent, $workspace, 'Reconciliation task', 'Reconciliation checklist.');
        $token = $this->issueToken($agent, ['mcp:search', 'mcp:read', 'mcp:organize'])->plainTextToken;
        $updated = $this->successfulToolPayload($this->callTool($token, 'organize', [
            'page_uid' => $hub->uid, 'expected_metadata_revision' => $hub->metadata_revision, 'is_hub' => true,
        ]));
        self::assertTrue($updated['is_hub']);
        $list = $this->successfulToolPayload($this->callTool($token, 'list_workspaces', []));
        self::assertContains($hub->uid, array_column($this->payloadList($list, 'workspaces'), 'hub_page_uid'));
        $matching = $this->successfulToolPayload($this->callTool($token, 'search', ['workspace_uid' => $workspace->uid, 'query' => 'reconciliation']));
        self::assertSame([$hub->uid, $other->uid], array_column($this->payloadList($matching, 'results'), 'uid'));
        self::assertSame('workspace', data_get($matching, 'results.0.hub_scope'));
        $conflict = $this->toolErrorPayload($this->callTool($token, 'organize', [
            'page_uid' => $other->uid, 'expected_metadata_revision' => $other->metadata_revision, 'is_hub' => true,
        ]));
        self::assertSame('invalid_request', $conflict['type']);

        $category = $this->createCategory($workspace, $agent, 'Runbooks');
        $this->successfulToolPayload($this->callTool($token, 'organize', [
            'page_uid' => $other->uid, 'expected_metadata_revision' => $other->metadata_revision,
            'category_uid' => $category->uid, 'is_hub' => true, 'hub_scope' => 'category',
        ]));
        $search = $this->successfulToolPayload($this->callTool($token, 'search', ['category_uid' => $category->uid]));
        self::assertSame($other->uid, data_get($search, 'results.0.uid'));
        self::assertSame('category', data_get($search, 'results.0.hub_scope'));
    }

    public function test_supersession_requires_confirmation_and_retains_authorized_evidence(): void
    {
        Storage::fake('artifacts');
        $owner = $this->createUser('Review owner', 'relations-owner@example.test');
        $agent = $this->createServiceAccount('Relation agent', 'relations-agent@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($owner, 'Policy review');
        $this->addMember($workspace, $agent, WorkspaceRole::Editor);
        $first = $this->createPageWithApprovedStatus($owner, $workspace, 'Reconciliation 2017', 'Follow the closed reconciliation procedure.');
        $token = $this->issueToken($agent, ['mcp:read', 'mcp:search', 'mcp:create', 'mcp:update', 'mcp:organize'])->plainTextToken;
        $declared = ['untrusted_format' => 'declared'];
        $grounding = ['based_on' => [['kind' => 'code', 'ref' => 'reconciliation service', 'version' => 'release-24']], 'verified_at' => '2024-04-05'];
        $created = $this->successfulToolPayload($this->callTool($token, 'create', [
            ...$declared, 'workspace_uid' => $workspace->uid, 'type' => 'markdown',
            'title' => 'Reconciliation 2024', 'content' => 'Follow the open reconciliation procedure.',
            'change_summary' => 'Record the new reconciliation procedure.',
            'relations' => [['type' => 'supersedes', 'page_uid' => $first->uid, 'note' => 'Uses the new release.']],
            'provenance' => $grounding,
        ]));
        $sourceUid = $this->payloadString($created, 'uid');
        self::assertArrayNotHasKey('relations_missing', $created);
        self::assertSame('proposed', data_get($created, 'relations.0.state'));
        self::assertSame($first->uid, data_get($created, 'relations.0.page_uid'));
        self::assertSame('Uses the new release.', data_get($created, 'relations.0.note'));
        self::assertSame('reconciliation service', data_get($created, 'stored_provenance.based_on.0.ref'));
        self::assertSame('2024-04-05', data_get($created, 'stored_provenance.verified_at'));
        $source = $this->successfulToolPayload($this->callTool($token, 'read', [...$declared, 'page_uid' => $sourceUid]));
        $before = $this->successfulToolPayload($this->callTool($token, 'read', [...$declared, 'page_uid' => $first->uid, 'include' => []]));
        self::assertNull($before['superseded_by'] ?? null);
        self::assertSame('proposed', data_get($source, 'relations.0.state'));
        self::assertSame('reconciliation service', data_get($source, 'provenance.based_on.0.ref'));
        self::assertSame('2024-04-05', data_get($source, 'provenance.verified_at'));

        $pendingSearch = $this->successfulToolPayload($this->callTool($token, 'search', [
            ...$declared, 'query' => 'reconciliation', 'include_superseded' => false,
        ]));
        $pendingRows = collect($this->payloadList($pendingSearch, 'results'))->keyBy('uid');
        self::assertSame([['page_uid' => $sourceUid, 'direction' => 'incoming']], data_get($pendingRows, "{$first->uid}.pending_supersede"));
        self::assertSame([['page_uid' => $first->uid, 'direction' => 'outgoing']], data_get($pendingRows, "{$sourceUid}.pending_supersede"));
        self::assertNull(data_get($pendingRows, "{$first->uid}.superseded_by"));

        $cycle = $this->toolErrorPayload($this->callTool($token, 'organize', [
            'page_uid' => $first->uid, 'expected_metadata_revision' => $first->metadata_revision,
            'relations' => [['type' => 'supersedes', 'page_uid' => $sourceUid]],
        ]));
        self::assertSame('invalid_request', $cycle['type']);

        $relationUid = $this->payloadString($this->payloadList($source, 'relations')[0], 'uid');
        self::assertSame($relationUid, data_get($created, 'relations.0.uid'));
        $this->flushHeaders();
        $this->actingAs($owner)->get('/dashboard')->assertOk()
            ->assertSee('href="' . route('pages.relations.index') . '"', false)->assertSee('Review queue');
        $reviewPage = $this->actingAs($owner)->get('/page-relations/review')->assertOk()
            ->assertSee('Reconciliation 2017')->assertSee('Reconciliation 2024')->assertSee('2024-04-05');
        if (preg_match('/name="snapshot" value="([a-f0-9]{64})"/', (string) $reviewPage->getContent(), $snapshot) !== 1) {
            self::fail('The proposal form is missing its review snapshot.');
        }
        $reviewUrl = '/page-relations/' . $relationUid . '/review';
        $this->post($reviewUrl, ['decision' => 'accept', 'snapshot' => str_repeat('0', 64)])->assertSessionHasErrors('decision');
        $this->post($reviewUrl, ['decision' => 'accept', 'snapshot' => $snapshot[1]])->assertRedirect();
        $after = $this->successfulToolPayload($this->callTool($token, 'read', [...$declared, 'page_uid' => $first->uid, 'include' => []]));
        self::assertSame($sourceUid, data_get($after, 'superseded_by.uid'));
        self::assertSame('deprecated', $after['status']);
        $search = $this->successfulToolPayload($this->callTool($token, 'search', [
            ...$declared, 'query' => 'reconciliation', 'include_superseded' => false,
        ]));
        self::assertSame([$sourceUid], array_column($this->payloadList($search, 'results'), 'uid'));
        self::assertSame(['code'], data_get($search, 'results.0.grounding.kinds'));
        self::assertArrayNotHasKey('pending_supersede', $this->payloadList($search, 'results')[0]);
    }

    public function test_pending_search_hint_respects_visibility_on_both_sides(): void
    {
        Storage::fake('artifacts');
        InstallationSettings::query()->forceCreate(app(InstallationLimitSettings::class)->current()->toPersistenceArray() + [
            'passage_retrieval_enabled' => true, 'passage_retrieval_generation' => 1, 'passage_retrieval_extractor_revision' => 1,
        ]);
        $staff = $this->createUser('Proposal owner', 'hint-owner@example.test');
        $reader = $this->createServiceAccount('Proposal reader', 'hint-reader@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($staff, 'Policy');
        $this->addMember($workspace, $reader, WorkspaceRole::Reader);
        $original = $this->createPageWithApprovedStatus($staff, $workspace, 'Ledger policy current', 'Ledger policy covers receipts.');
        $replacement = $this->createPageWithApprovedStatus($staff, $workspace, 'Ledger policy candidate', 'Ledger policy covers invoices.');
        PageRelation::query()->forceCreate([
            'source_page_uid' => $replacement->uid, 'target_page_uid' => $original->uid,
            'type' => 'supersedes', 'state' => 'proposed',
        ]);
        $token = $this->issueToken($reader, ['mcp:search', 'mcp:read'])->plainTextToken;
        $args = ['query' => 'ledger policy', 'include_superseded' => false];
        $found = $this->successfulToolPayload($this->callTool($token, 'search_passages', $args));
        $hits = collect($this->payloadList($found, 'results'))->keyBy('page_uid');
        self::assertSame([['page_uid' => $replacement->uid, 'direction' => 'incoming']], data_get($hits, "{$original->uid}.pending_supersede"));

        $replacement->forceFill(['access_mode' => PageAccessMode::Restricted])->save();
        foreach (['search', 'search_passages'] as $tool) {
            $visible = $this->successfulToolPayload($this->callTool($token, $tool, $args));
            $rows = $this->payloadList($visible, 'results');
            self::assertCount(1, $rows);
            self::assertArrayNotHasKey('pending_supersede', $rows[0]);
            self::assertStringNotContainsString($replacement->uid, json_encode($visible, JSON_THROW_ON_ERROR));
        }
    }

    public function test_a_human_can_declare_a_relationship_from_the_queue_or_page_detail(): void
    {
        Storage::fake('artifacts');
        $owner = $this->createUser('Author', 'manual-relation@example.test');
        $reader = $this->createUser('Reader', 'manual-reader@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($owner, 'Manual relations');
        $this->addMember($workspace, $reader, WorkspaceRole::Reader);
        $source = $this->createPageWithApprovedStatus($owner, $workspace, 'Proposed version', '# Replacement');
        $target = $this->createPageWithApprovedStatus($owner, $workspace, 'Original version', '# Original');
        $hidden = $this->createPageWithApprovedStatus($reader, app(CreateSharedWorkspace::class)->handle($reader, 'Hidden workshop'), 'Hidden version', '# Hidden');

        $this->actingAs($owner)->get('/page-relations/review')->assertOk()
            ->assertSee('Add relationship')->assertSee('All workspaces');
        $this->get(route('pages.show', $source))->assertOk()->assertSee('Add relationship');
        $this->get('/page-relations/new?source_page_uid=' . $source->uid)->assertOk()
            ->assertSee('Proposed version')->assertSee('Find a related page');
        $payload = [
            'source_page_uid' => $source->uid, 'target_page_uid' => $target->uid,
            'type' => 'supersedes', 'note' => 'Reflects the current rules.',
        ];
        $this->post('/page-relations', [...$payload, 'target_page_uid' => $source->uid])->assertSessionHasErrors('relationship');
        $this->post('/page-relations', [...$payload, 'target_page_uid' => $hidden->uid])->assertSessionHasErrors('relationship');
        $this->post('/page-relations', [...$payload, 'type' => 'unknown'])->assertSessionHasErrors('type');
        $this->getJson(route('navigation.search', ['editable' => '1', 'q' => 'Proposed version']))
            ->assertOk()->assertJsonPath('pages.0.uid', $source->uid);
        $this->actingAs($reader)->post('/page-relations', $payload)->assertNotFound();
        $this->getJson(route('navigation.search', ['editable' => '1', 'q' => 'Proposed version']))
            ->assertOk()->assertJsonPath('pages', []);
        $this->actingAs($owner)->post('/page-relations', $payload)->assertRedirect('/page-relations/review');
        $this->assertDatabaseHas('page_relations', [
            'source_page_uid' => $source->uid, 'target_page_uid' => $target->uid,
            'type' => 'supersedes', 'state' => 'proposed', 'proposed_by_user_uid' => $owner->uid,
        ]);
        $this->get('/page-relations/review')->assertOk()->assertSee('Reflects the current rules.');
        $this->post('/page-relations', [...$payload, 'type' => 'derived_from'])->assertRedirect(route('pages.show', $source));
        $this->assertDatabaseHas('page_relations', [
            'source_page_uid' => $source->uid, 'target_page_uid' => $target->uid,
            'type' => 'derived_from', 'state' => 'confirmed', 'target_version_uid' => $target->current_version_uid,
        ]);
        $this->get(route('pages.show', $source))->assertOk()
            ->assertSee('Is derived from')->assertSee('Awaiting review');
        $this->get(route('pages.show', $target))->assertOk()
            ->assertSee('Is a source for')->assertSee('Awaiting review');
    }

    public function test_review_queue_pages_through_only_proposals_the_viewer_can_review(): void
    {
        $owner = $this->createUser('Queue owner', 'queue-owner@example.test');
        $staff = $this->createUser('Other owner', 'queue-other@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($owner, 'Queue workspace');
        $outside = app(CreateSharedWorkspace::class)->handle($staff, 'Other workspace');
        $this->addMember($outside, $owner, WorkspaceRole::Reader);
        $pages = ['workspace_uid' => $workspace->uid, 'owner_user_uid' => $owner->uid];
        $target = Page::factory()->create($pages);
        $other = Page::factory()->create(['workspace_uid' => $outside->uid, 'owner_user_uid' => $staff->uid, 'title' => 'Readable but not reviewable']);
        PageRelation::query()->forceCreate([
            'source_page_uid' => $other->uid, 'target_page_uid' => $target->uid, 'type' => 'supersedes', 'state' => 'proposed',
        ]);
        $sources = [];
        foreach (range(1, 13) as $index) {
            $page = Page::factory()->create($pages + ['title' => sprintf('Queue proposal %02d', $index)]);
            $edge = PageRelation::query()->forceCreate([
                'source_page_uid' => $page->uid, 'target_page_uid' => $target->uid, 'type' => 'supersedes', 'state' => 'proposed',
            ]);
            $sources[$edge->uid] = $page->title;
        }
        ksort($sources);
        $uids = array_keys($sources);
        $first = $sources[$uids[0]];
        $last = $sources[$uids[12]];
        $filter = ['workspace_uid' => $workspace->uid];

        $this->actingAs($owner)->get(route('pages.relations.index', $filter))
            ->assertOk()->assertSee($first)->assertDontSee($last)->assertDontSee($other->title)
            ->assertSee(route('pages.relations.index', $filter + ['after' => $uids[11]]));
        $this->get(route('pages.relations.index', $filter + ['after' => $uids[11]]))
            ->assertOk()->assertSee($last)->assertDontSee($first)
            ->assertSee(route('pages.relations.index', $filter + ['before' => $uids[12]]));
        $this->get(route('pages.relations.index', $filter + ['before' => $uids[12]]))
            ->assertOk()->assertSee($first)->assertDontSee($last);
    }

    public function test_opt_in_self_review_is_limited_to_the_proposing_token_for_owned_pages(): void
    {
        Storage::fake('artifacts');
        $agent = $this->createServiceAccount('Self review agent', 'self-review-agent@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($agent, 'Self review workspace');
        $target = $this->createPageWithApprovedStatus($agent, $workspace, 'Old handling', 'Old procedures.');
        $source = $this->createPageWithApprovedStatus($agent, $workspace, 'New handling', 'New procedures.');
        $token = $this->issueToken($agent, ['mcp:organize', 'mcp:read'])->plainTextToken;
        $otherToken = $this->issueToken($agent, ['mcp:organize'])->plainTextToken;
        $this->successfulToolPayload($this->callTool($token, 'organize', [
            'page_uid' => $source->uid, 'expected_metadata_revision' => $source->metadata_revision,
            'relations' => [['type' => 'supersedes', 'page_uid' => $target->uid]],
        ]));
        $read = $this->successfulToolPayload($this->callTool($token, 'read', ['page_uid' => $source->uid, 'include' => []]));
        $uid = $this->payloadString($this->payloadList($read, 'relations')[0], 'uid');
        $args = ['relation_uid' => $uid, 'decision' => 'accept'];
        $this->callTool($token, 'review_relation', $args)->assertJsonPath('error.code', -32602);
        config()->set('pages.mcp_self_confirm_supersession', true);
        self::assertSame('not_found', $this->toolErrorPayload($this->callTool($otherToken, 'review_relation', $args))['type']);
        $this->successfulToolPayload($this->callTool($token, 'review_relation', $args));
        self::assertSame('deprecated', $target->refresh()->status->value);
    }

    public function test_chained_successors_resolve_conflicts_reorder_passages_and_flag_derived_sources(): void
    {
        Storage::fake('artifacts');
        config()->set('pages.mcp_self_confirm_supersession', true);
        InstallationSettings::query()->forceCreate(app(InstallationLimitSettings::class)->current()->toPersistenceArray() + [
            'passage_retrieval_enabled' => true, 'passage_retrieval_generation' => 1, 'passage_retrieval_extractor_revision' => 1,
        ]);
        $agent = $this->createServiceAccount('Chain owner', 'chain-owner@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($agent, 'Chain workspace');
        $first = $this->createPageWithApprovedStatus($agent, $workspace, 'A ledger reconciliation', 'Ledger reconciliation requires automatic clearance.');
        $middle = $this->createPageWithApprovedStatus($agent, $workspace, 'B ledger reconciliation', 'Ledger reconciliation requires manual clearance.');
        $last = $this->createPageWithApprovedStatus($agent, $workspace, 'C ledger reconciliation', 'Ledger reconciliation requires human review.');
        $token = $this->issueToken($agent, ['mcp:search', 'mcp:read', 'mcp:organize', 'mcp:update'])->plainTextToken;
        $this->successfulToolPayload($this->callTool($token, 'organize', [
            'page_uid' => $middle->uid, 'expected_metadata_revision' => $middle->metadata_revision,
            'relations' => [
                ['type' => 'conflicts_with', 'page_uid' => $first->uid, 'note' => 'Clearance differs.'],
                ['type' => 'supersedes', 'page_uid' => $first->uid],
            ],
        ]));
        foreach ([$first, $middle] as $page) {
            $read = $this->successfulToolPayload($this->callTool($token, 'read', ['page_uid' => $page->uid, 'include' => []]));
            self::assertSame(1, $read['open_conflicts']);
        }
        $this->successfulToolPayload($this->callTool($token, 'organize', [
            'page_uid' => $last->uid, 'expected_metadata_revision' => $last->metadata_revision,
            'relations' => [
                ['type' => 'supersedes', 'page_uid' => $middle->uid],
                ['type' => 'derived_from', 'page_uid' => $middle->uid],
            ],
        ]));
        foreach ([$middle, $last] as $page) {
            $read = $this->successfulToolPayload($this->callTool($token, 'read', ['page_uid' => $page->uid, 'include' => []]));
            $outgoing = collect($this->payloadList($read, 'relations'))->first(
                static fn (array $relation): bool => $relation['type'] === 'supersedes' && $relation['direction'] === 'outgoing',
            );
            self::assertIsArray($outgoing);
            $this->successfulToolPayload($this->callTool($token, 'review_relation', [
                'relation_uid' => $outgoing['uid'], 'decision' => 'accept',
            ]));
        }
        $read = $this->successfulToolPayload($this->callTool($token, 'read', ['page_uid' => $first->uid, 'include' => []]));
        self::assertSame($last->uid, data_get($read, 'superseded_by.uid'));
        self::assertSame(0, $read['open_conflicts']);
        $searchArgs = ['workspace_uid' => $workspace->uid, 'query' => 'ledger reconciliation', 'untrusted_format' => 'declared'];
        foreach (['search', 'search_passages'] as $tool) {
            $key = $tool === 'search' ? 'uid' : 'page_uid';
            $results = $this->successfulToolPayload($this->callTool($token, $tool, $searchArgs));
            self::assertSame($last->uid, data_get($results, 'results.0.' . $key));
            $current = $this->successfulToolPayload($this->callTool($token, $tool, [...$searchArgs, 'include_superseded' => false]));
            self::assertSame([$last->uid], array_column($this->payloadList($current, 'results'), $key));
        }
        $this->successfulToolPayload($this->callTool($token, 'update', [
            'page_uid' => $middle->uid, 'base_version_uid' => $middle->current_version_uid,
            'content' => 'Ledger reconciliation requires confirmation.', 'change_summary' => 'Clarify the clearance action.',
        ]));
        $read = $this->successfulToolPayload($this->callTool($token, 'read', ['page_uid' => $last->uid, 'include' => []]));
        $derived = collect($this->payloadList($read, 'relations'))->firstWhere('type', 'derived_from');
        self::assertTrue(data_get($derived, 'source_changed'));
    }

    public function test_find_related_and_create_offer_only_reachable_candidates(): void
    {
        Storage::fake('artifacts');
        $owner = $this->createUser('Document owner', 'related-owner@example.test');
        $agent = $this->createServiceAccount('Document agent', 'related-agent@example.test');
        $workspaces = app(CreateSharedWorkspace::class);
        $main = $workspaces->handle($owner, 'Accounting');
        $linked = $workspaces->handle($owner, 'Product');
        $hidden = $workspaces->handle($owner, 'Private');
        $this->addMember($main, $agent, WorkspaceRole::Editor);
        $this->addMember($linked, $agent, WorkspaceRole::Reader);
        $same = $this->createPageWithApprovedStatus($owner, $main, 'Receipt validation requirements', 'Validate receipts before approving payments.');
        $reference = $this->createPageWithApprovedStatus($owner, $linked, 'Decision 57', 'Product design decision.', tagNames: ['bb-1722']);
        $private = $this->createPageWithApprovedStatus($owner, $main, 'Receipt validation requirements', 'Validate receipts before approving payments.');
        $private->forceFill(['access_mode' => PageAccessMode::Restricted])->save();
        $outside = $this->createPageWithApprovedStatus($owner, $hidden, 'Receipt validation requirements', 'Private requirements.', tagNames: ['bb-1722']);
        $token = $this->issueToken($agent, ['mcp:read', 'mcp:search', 'mcp:create', 'mcp:organize'])->plainTextToken;
        $draft = [
            'workspace_uid' => $main->uid,
            'title' => 'Receipt validation requirements',
            'type' => 'markdown',
            'tags' => ['bb-1722'],
            'content' => 'Validate receipts before approving payments.',
            'untrusted_format' => 'declared',
        ];

        $related = $this->successfulToolPayload($this->callTool($token, 'find_related', $draft));
        self::assertSame([$same->uid, $reference->uid], array_column($this->payloadList($related, 'related_pages'), 'uid'));
        self::assertSame($same->uid, $related['same_document_candidate_uid']);
        self::assertSame('Receipt validation requirements', data_get($related, 'related_pages.0.title'));
        self::assertLessThanOrEqual(3_000, strlen(json_encode($related, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)));
        $denied = $this->toolErrorPayload($this->callTool($token, 'find_related', ['page_uid' => $outside->uid]));
        self::assertSame('not_found', $denied['type']);
        $ambiguous = $this->toolErrorPayload($this->callTool($token, 'find_related', [...$draft, 'page_uid' => $same->uid]));
        self::assertSame('invalid_request', $ambiguous['type']);

        $created = $this->successfulToolPayload($this->callTool($token, 'create', [
            ...$draft, 'change_summary' => 'Record receipt validation.',
        ]));
        self::assertSame([$same->uid, $reference->uid], array_column($this->payloadList($created, 'related_pages'), 'uid'));
        self::assertTrue($created['relations_missing']);
        $writeOnly = $this->issueToken($agent, ['mcp:create', 'mcp:organize'])->plainTextToken;
        $withoutRead = $this->successfulToolPayload($this->callTool($writeOnly, 'create', [
            ...$draft, 'change_summary' => 'Record without read scope.',
        ]));
        self::assertArrayNotHasKey('related_pages', $withoutRead);
        $optedOut = $this->successfulToolPayload($this->callTool($token, 'create', [
            ...$draft, 'change_summary' => 'Skip related lookup.', 'include_related' => false,
        ]));
        self::assertArrayNotHasKey('related_pages', $optedOut);
    }

    public function test_related_pages_prioritize_named_companions_even_without_an_active_passage_index(): void
    {
        Storage::fake('artifacts');
        $owner = $this->createUser('Companion author', 'companion-author@example.test');
        $reader = $this->createServiceAccount('Companion reader', 'companion-reader@example.test');
        $workspaces = app(CreateSharedWorkspace::class);
        $main = $workspaces->handle($owner, 'Integration notes');
        $outside = $workspaces->handle($owner, 'Another project');
        $this->addMember($main, $reader, WorkspaceRole::Reader);
        $this->addMember($outside, $reader, WorkspaceRole::Reader);
        $source = $this->createPageWithApprovedStatus(
            $owner,
            $main,
            'Abacus AbaConnect export gap analysis',
            'Companion to ABACUS_EXPORT.html and ABACUS_DISCOVERY_AUDIT.html.'
        );
        $audit = $this->createPageWithApprovedStatus(
            $owner,
            $main,
            'Abacus discovery form: field-level audit',
            'Discovery checklist.'
        );
        $this->createPageWithApprovedStatus($owner, $main, 'Abacus export specification', 'XML formats.');
        $outsideAudit = $this->createPageWithApprovedStatus($owner, $outside, 'Abacus discovery audit', 'Another project.');
        $private = $this->createPageWithApprovedStatus($owner, $main, 'Abacus discovery audit', 'Restricted fixture.');
        $private->forceFill(['access_mode' => PageAccessMode::Restricted])->save();

        $token = $this->issueToken($reader, ['mcp:read', 'mcp:search'])->plainTextToken;
        $result = $this->successfulToolPayload($this->callTool($token, 'find_related', [
            'page_uid' => $source->uid, 'untrusted_format' => 'declared',
        ]));
        $rows = $this->payloadList($result, 'related_pages');
        self::assertSame($audit->uid, data_get($rows, '0.uid'));
        self::assertContains('filename_reference', $this->payloadArray($rows[0], 'match_reasons'));
        self::assertNotContains($outsideAudit->uid, array_column($rows, 'uid'));
        self::assertNotContains($private->uid, array_column($rows, 'uid'));
        self::assertArrayNotHasKey('same_document_candidate_uid', $result);

        $duplicate = $this->successfulToolPayload($this->callTool($token, 'find_related', [
            'workspace_uid' => $main->uid,
            'title' => $source->title,
            'type' => 'markdown',
            'content' => 'Companion to ABACUS_DISCOVERY_AUDIT.html.',
            'untrusted_format' => 'declared',
        ]));
        self::assertSame($source->uid, $duplicate['same_document_candidate_uid'] ?? null);
        self::assertSame($source->uid, data_get($duplicate, 'related_pages.0.uid'));
    }
}
