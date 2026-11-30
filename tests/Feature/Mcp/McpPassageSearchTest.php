<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Application\Administration\InstallationLimitSettings;
use App\Application\Identity\CreateSharedWorkspace;
use App\Application\Mcp\Output\McpUntrustedText;
use App\Application\PageCatalog\UpdatePageContent;
use App\Application\PageCatalog\UpdatePageContentCommand;
use App\Domain\Identity\WorkspaceRole;
use App\Domain\PageCatalog\PageStatus;
use App\Models\InstallationSettings;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembershipRemoval;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class McpPassageSearchTest extends McpTestCase
{
    private const string TOOL = 'search_passages';
    private User $owner;
    private User $agent;
    private Workspace $workspace;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('artifacts');
        $this->owner = $this->createUser('Page owner', 'passage-owner@example.test');
        $this->agent = $this->createServiceAccount('Passage reader', 'passage-reader@example.test');
        $this->workspace = app(CreateSharedWorkspace::class)->handle($this->owner, 'Catalog');
        $this->addMember($this->workspace, $this->agent, WorkspaceRole::Reader);
        $this->token = $this->issueToken($this->agent, ['mcp:read', 'mcp:search'])->plainTextToken;
    }

    public function test_catalog_appends_one_tool_only_while_live_policy_allows_it_and_requires_both_scopes(): void
    {
        $baseline = $this->catalog();
        self::assertNotContains(self::TOOL, $baseline);
        $unknown = $this->callTool($this->token, self::TOOL, ['query' => 'rule'])->assertStatus(400)->json('error');
        $settings = $this->enableIndex();
        self::assertSame([...$baseline, self::TOOL], $this->catalog());
        foreach (['mcp:read', 'mcp:search'] as $scope) {
            $token = $this->issueToken($this->agent, [$scope])->plainTextToken;
            self::assertSame('insufficient_scope', $this->toolErrorPayload($this->callTool($token, self::TOOL, ['query' => 'rule']))['type']);
        }
        $settings->forceFill(['passage_retrieval_enabled' => false, 'passage_retrieval_generation' => 2, 'passage_retrieval_extractor_revision' => null])->save();
        self::assertSame($unknown, $this->callTool($this->token, self::TOOL, ['query' => 'rule'])->assertStatus(400)->json('error'));
        self::assertSame($baseline, $this->catalog());
    }

    public function test_discovery_cursor_reaches_passage_search_with_its_current_schema(): void
    {
        $this->enableIndex();
        $default = $this->postJsonRpc($this->token, 'tools/list')->assertOk();
        $defaultTools = $default->json('result.tools');
        self::assertIsArray($defaultTools);
        self::assertContains(self::TOOL, array_column($defaultTools, 'name'));
        $first = $this->postMcp($this->token, [
            'jsonrpc' => '2.0',
            'id' => 'first-tools',
            'method' => 'tools/list',
            'params' => ['per_page' => 15, '_meta' => $this->modernMcpMetadata()],
        ])->assertOk();
        $firstTools = $first->json('result.tools');
        $cursor = $first->json('result.nextCursor');
        self::assertIsArray($firstTools);
        self::assertIsString($cursor);
        self::assertNotContains(self::TOOL, array_column($firstTools, 'name'));

        $remaining = $this->postMcp($this->token, [
            'jsonrpc' => '2.0',
            'id' => 'next-tools',
            'method' => 'tools/list',
            'params' => ['cursor' => $cursor, 'per_page' => 15, '_meta' => $this->modernMcpMetadata()],
        ])->assertOk();
        $remainingTools = $remaining->json('result.tools');
        self::assertIsArray($remainingTools);
        $passages = collect($remainingTools)->firstWhere('name', self::TOOL);
        self::assertIsArray($passages);
        self::assertFalse(data_get($passages, 'inputSchema.additionalProperties'));
        self::assertSame(3, data_get($passages, 'inputSchema.properties.max_per_page.default'));
        self::assertSame(['wrapped', 'declared'], data_get($passages, 'inputSchema.properties.untrusted_format.enum'));
    }

    public function test_hits_envelope_text_apply_live_filters_and_cite_the_exact_retained_version(): void
    {
        $this->enableIndex();
        $source = "# Purchasing\n\nHold the invoice until matched.";
        $category = $this->createCategory($this->workspace, $this->owner, 'Finance');
        $page = $this->createPageWithApprovedStatus($this->owner, $this->workspace, 'Invoice policy', $source, categoryUid: $category->uid, tagNames: ['tax']);
        $hits = $this->hits(['query' => 'invoice matched', 'tag_uids' => [(string) Str::ulid(), $page->tags()->sole()->uid], 'page_uid' => $page->uid, 'status' => 'approved', 'type' => 'markdown', 'owner_user_uid' => $this->owner->uid, 'category_uid' => $category->uid, 'workspace_uid' => $this->workspace->uid]);
        self::assertCount(1, $hits);
        $hit = $hits[0];
        self::assertSame($page->uid, $hit['page_uid']);
        self::assertSame($page->current_version_uid, $hit['version_uid']);
        self::assertSame(1, $hit['version_number']);
        self::assertSame((new McpUntrustedText('Invoice policy'))->toWire(), $hit['title']);
        self::assertSame([(new McpUntrustedText('Purchasing'))->toWire()], $hit['heading_path']);
        self::assertSame((new McpUntrustedText('Hold the invoice until matched.'))->toWire(), $hit['excerpt']);
        self::assertFalse($hit['index_limited']);
        self::assertSame(2, $hit['matched_term_count']);
        $partial = $this->hits(['query' => 'zzqxvplonk invoice', 'page_uid' => $page->uid]);
        self::assertSame([], $partial);
        $locator = $this->payloadArray($hit, 'source_locator');
        self::assertSame('markdown_source', $locator['kind']);
        self::assertSame(14, $locator['start_byte']);
        $path = route('pages.versions.show', ['page' => $page->uid, 'version' => $page->current_version_uid], absolute: false);
        self::assertSame(config()->string('app.url') . $path, $hit['citation_url']);
        $compact = $this->hits(['query' => 'invoice matched', 'include_locator' => false]);
        self::assertCount(1, $compact);
        self::assertArrayNotHasKey('source_locator', $compact[0]);
        self::assertSame($hit['citation_url'], $compact[0]['citation_url']);
        foreach (['workspace_uid', 'page_uid', 'category_uid', 'owner_user_uid'] as $filter) {
            self::assertSame([], $this->hits(['query' => 'invoice', $filter => (string) Str::ulid()]));
        }

        $page->forceFill(['status' => PageStatus::Archived])->save();
        self::assertSame([], $this->hits(['query' => 'invoice']));
        self::assertCount(1, $this->hits(['query' => 'invoice', 'status' => 'archived']));
        $page->forceFill(['status' => PageStatus::Approved])->save();
        app(UpdatePageContent::class)->handle($this->owner, new UpdatePageContentCommand($page->uid, 'Different policy', baseVersionUid: $page->current_version_uid));
        self::assertSame([], $this->hits(['query' => 'invoice']));
        $this->flushHeaders();
        $this->actingAs($this->owner)->get($path)->assertOk()->assertSee('Hold the invoice until matched.');
    }

    public function test_pruning_while_disabled_retires_the_citation_and_cascades_its_index(): void
    {
        $settings = $this->enableIndex();
        $page = $this->createPageWithApprovedStatus($this->owner, $this->workspace, 'Retention', 'Original receipt policy');
        $hit = $this->hits(['query' => 'receipt'])[0];
        $url = $this->payloadString($hit, 'citation_url');

        $settings->forceFill([
            'max_page_versions' => 1,
            'passage_retrieval_enabled' => false,
            'passage_retrieval_generation' => 2,
            'passage_retrieval_extractor_revision' => null,
        ])->save();
        app(InstallationLimitSettings::class)->forgetCachedValues();
        $this->flushHeaders();
        $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('Original receipt policy');
        $this->assertDatabaseHas('passage_sets', ['page_version_uid' => $page->current_version_uid]);

        app(UpdatePageContent::class)->handle($this->owner, new UpdatePageContentCommand($page->uid, 'Replacement policy', baseVersionUid: $page->current_version_uid));
        $this->get($url)->assertNotFound();
        $this->assertDatabaseMissing('page_versions', ['uid' => $page->current_version_uid]);
        $this->assertDatabaseCount('passage_sets', 0);
        $this->assertDatabaseCount('passages', 0);
    }

    public function test_exact_authorization_precedes_the_limit_and_source_availability_is_live(): void
    {
        $this->enableIndex();
        $other = app(CreateSharedWorkspace::class)->handle($this->owner, 'Former team');
        for ($i = 0; $i < 6; $i++) {
            $denied = $this->createPageWithApprovedStatus($this->owner, $other, 'Private page ' . $i, "# accounting\n\naccounting");
            $this->grantUserPageAccess($denied, $this->agent, $this->owner, WorkspaceRole::Reader);
        }
        WorkspaceMembershipRemoval::query()->create(['workspace_uid' => $other->uid, 'user_uid' => $this->agent->uid, 'removed_at' => now()->addSecond()]);
        $good = $this->createPageWithApprovedStatus($this->owner, $this->workspace, 'Reachable', 'An accounting exception');
        $result = $this->hits(['query' => 'accounting', 'limit' => 1]);
        self::assertCount(1, $result);
        self::assertSame($good->uid, $result[0]['page_uid']);
        $token = $this->issueToken($this->agent, ['mcp:search', 'mcp:read'], workspaceUids: [$this->workspace->uid])->plainTextToken;
        self::assertSame([], $this->payloadList($this->successfulToolPayload($this->callTool($token, self::TOOL, ['query' => 'accounting', 'workspace_uid' => $other->uid])), 'results'));
        $version = $good->currentVersion()->sole();
        Storage::disk('artifacts')->put($version->content_storage_path, 'A different file');
        self::assertSame([], $this->hits(['query' => 'accounting']));
        Storage::disk('artifacts')->delete($version->content_storage_path);
        self::assertSame([], $this->hits(['query' => 'accounting']));
    }

    public function test_retiring_a_grant_before_evidence_is_loaded_drops_the_candidate(): void
    {
        $this->enableIndex();
        $other = app(CreateSharedWorkspace::class)->handle($this->owner, 'Grant workspace');
        $page = $this->createPageWithApprovedStatus($this->owner, $other, 'Granted policy', 'A receipt is required');
        $this->grantUserPageAccess($page, $this->agent, $this->owner, WorkspaceRole::Reader);
        $retired = false;
        DB::connection()->beforeExecuting(function (string $sql) use ($other, $page, &$retired): void {
            if (!$retired && str_contains($sql, '"heading_path", "source_locator", "excerpt"')) {
                $retired = true;
                WorkspaceMembershipRemoval::query()->create(['workspace_uid' => $other->uid, 'user_uid' => $this->agent->uid, 'removed_at' => now()->addSecond()]);
                app(\App\Application\PageCatalog\PageAccessRevision::class)->bump($page);
            }
        });

        self::assertSame([], $this->hits(['query' => 'receipt']));
        self::assertTrue($retired);
    }

    public function test_search_timeout_returns_a_retryable_error_and_leaves_the_connection_usable(): void
    {
        $this->enableIndex();
        config(['database.connections.passage_search_competitor' => DB::connection()->getConfig()]);
        $competitor = DB::connection('passage_search_competitor');
        $competitor->beginTransaction();
        try {
            $competitor->statement('LOCK TABLE passages IN ACCESS EXCLUSIVE MODE');
            $error = $this->toolErrorPayload($this->callTool($this->token, self::TOOL, ['query' => 'receipt']));
            self::assertSame('temporarily_unavailable', $error['type']);
            self::assertSame(1, $error['retry_after']);
            self::assertStringNotContainsString('receipt', json_encode($error, JSON_THROW_ON_ERROR));
        } finally {
            $competitor->rollBack();
            DB::purge('passage_search_competitor');
        }
        $this->createPageWithApprovedStatus($this->owner, $this->workspace, 'Receipt policy', 'Keep the receipt.');
        self::assertCount(1, $this->hits(['query' => 'receipt']));
    }

    public function test_live_read_ceiling_denies_a_previously_indexed_version_even_with_cached_limits(): void
    {
        $settings = $this->enableIndex();
        $this->createPageWithApprovedStatus($this->owner, $this->workspace, 'Rule', 'Compare the invoice before sending payment.');
        self::assertCount(1, $this->hits(['query' => 'payment']));
        app(InstallationLimitSettings::class)->current();
        $settings->forceFill(['max_markdown_bytes' => 8, 'max_html_bytes' => 8, 'artifact_max_bytes' => 8])->save();
        self::assertSame([], $this->hits(['query' => 'payment']));
    }

    public function test_encoded_results_keep_whole_hits_within_the_budget_and_break_ties_stably(): void
    {
        $this->enableIndex();
        $ids = [];
        $heading = str_repeat('広', 1100);
        $body = 'invoice ' . str_repeat('€', 1220);
        for ($i = 0; $i < 12; $i++) {
            $ids[] = $this->createPageWithApprovedStatus($this->owner, $this->workspace, 'Guide ' . $i, "# $heading\n\n$body")->uid;
        }
        $default = $this->hits(['query' => 'invoice']);
        self::assertCount(5, $default);
        sort($ids, SORT_STRING);
        self::assertSame(array_slice($ids, 0, 5), array_column($default, 'page_uid'));
        $reads = 0;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$reads): void {
            if (str_starts_with($sql, 'select "uid", "page_uid", "version_number", "content_storage_path", "content_hash" from "page_versions"')) {
                $reads++;
            }
        });
        $hits = $this->hits(['query' => 'invoice', 'limit' => 10]);
        self::assertSame(array_slice($ids, 0, count($hits)), array_column($hits, 'page_uid'));
        self::assertSame(count($hits) + 1, $reads);
        self::assertGreaterThanOrEqual(5, count($hits));
        self::assertLessThan(10, count($hits));
        self::assertLessThanOrEqual(65536, strlen(json_encode(['results' => $hits], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
        foreach ($hits as $hit) {
            self::assertSame((new McpUntrustedText($body))->toWire(), $hit['excerpt']);
            self::assertSame([(new McpUntrustedText($heading))->toWire()], $hit['heading_path']);
        }
    }

    public function test_query_and_filters_have_bounded_strict_input(): void
    {
        $this->enableIndex();
        foreach ([[], ['query' => '  '], ['query' => str_repeat('x', 201)], ['limit' => '3'], ['limit' => 0], ['limit' => 11], ['status' => 'unknown'], ['status' => null], ['type' => '  '], ['type' => 'xlsx'], ['page_uid' => 'invalid'], ['tag_uids' => 'invalid'], ['tag_uids' => ['invalid']], ['tag_uids' => array_fill(0, 101, (string) Str::ulid())]] as $index => $arguments) {
            if ($index !== 0) {
                $arguments += ['query' => 'rule'];
            }
            $error = $this->toolErrorPayload($this->callTool($this->token, self::TOOL, $arguments));
            self::assertSame('invalid_request', $error['type']);
        }
    }

    public function test_natural_language_ranking_diversifies_passages_and_preserves_exact_identifiers(): void
    {
        $this->enableIndex();
        $best = $this->createPageWithApprovedStatus($this->owner, $this->workspace, 'Gap analysis', <<<'MARKDOWN'
            # Accounting

            Abacus 2024 gaps cover mandatory fields and unsupported settings.

            ## Review

            Abacus 2024 gaps affect field mappings.

            ## Acceptance

            Abacus 2024 gaps affect other fields.

            ## Payment

            Abacus 2024 gaps include missing fields.
            MARKDOWN);
        $best->forceFill(['document_date' => '2024-08-15'])->save();
        $other = $this->createPageWithApprovedStatus($this->owner, $this->workspace, 'Broad mention', 'A gap appeared. The gap remains a gap.');
        $this->createPageWithApprovedStatus($this->owner, $this->workspace, 'Close ID', 'BB-15990 ABACUS_EXPORT_GUIDE 2017.001');
        $id = $this->createPageWithApprovedStatus($this->owner, $this->workspace, 'Exact ID', 'Reference BB-1599, ABACUS_EXPORT_GUID and 2017.00.');

        $query = 'Abacus 2024 gap missing fields what billbox does not support';
        $hits = $this->hits(['query' => $query, 'limit' => 10]);
        self::assertSame($best->uid, $hits[0]['page_uid']);
        self::assertSame(3, count(array_keys(array_column($hits, 'page_uid'), $best->uid, true)));
        self::assertNotContains($other->uid, array_column($hits, 'page_uid'));
        $lowSignal = $this->successfulToolPayload($this->callTool($this->token, self::TOOL, [
            'query' => 'zzqxvplonk gap the',
        ]));
        self::assertSame(2, $lowSignal['query_term_count']);
        self::assertSame([], $this->payloadList($lowSignal, 'results'));
        self::assertSame('2024-08-15', $hits[0]['document_date']);
        self::assertSame($this->workspace->uid, $hits[0]['workspace_uid']);
        self::assertSame(['Catalog'], array_column($this->payloadList($hits[0], 'workspace_path'), 'data'));

        $compact = $this->successfulToolPayload($this->callTool($this->token, self::TOOL, [
            'query' => $query, 'page_uid' => $best->uid, 'limit' => 10, 'max_per_page' => 10, 'untrusted_format' => 'declared',
        ]));
        self::assertSame('declared', $compact['untrusted_format']);
        self::assertStringContainsString('Abacus', $this->payloadString($this->payloadList($compact, 'results')[0], 'excerpt'));
        self::assertGreaterThan(3, count($this->payloadList($compact, 'results')));
        $untrusted = $this->payloadArray($compact, 'untrusted');
        self::assertIsArray($untrusted['fields']);
        self::assertContains('results[].excerpt', $untrusted['fields']);
        foreach (['BB-1599', 'ABACUS_EXPORT_GUID', '2017.00'] as $identifier) {
            self::assertSame([$id->uid], array_column($this->hits(['query' => $identifier]), 'page_uid'));
        }
        self::assertSame([], $this->hits(['query' => 'what does the']));
        foreach ([['unexpected' => 1], ['max_per_page' => 0], ['max_per_page' => '3'], ['untrusted_format' => 'invalid']] as $invalid) {
            self::assertSame('invalid_request', $this->toolErrorPayload($this->callTool($this->token, self::TOOL, ['query' => 'Abacus', ...$invalid]))['type']);
        }
    }

    public function test_topic_in_page_title_outweighs_one_extra_match_in_a_passing_reference(): void
    {
        $this->enableIndex();
        $mention = $this->createPageWithApprovedStatus(
            $this->owner,
            $this->workspace,
            'Abacus discovery form field audit',
            "# Findings\n\nBillbox records the missing fields. See the Abacus gap report from 2024."
        );
        $topic = $this->createPageWithApprovedStatus(
            $this->owner,
            $this->workspace,
            'Abacus 2024 gap analysis',
            "# Findings\n\nAbacus 2024 gaps include missing fields."
        );

        $hits = $this->hits(['query' => 'Abacus 2024 gap missing fields what billbox does not support']);
        self::assertSame([$topic->uid, $mention->uid], array_column($hits, 'page_uid'));
        self::assertSame([5, 6], array_column($hits, 'matched_term_count'));
    }

    public function test_diversified_passages_fill_the_first_batch_without_reranking_a_crowded_page(): void
    {
        $this->enableIndex();
        $source = '';
        for ($section = 1; $section <= 36; $section++) {
            $source .= "## Allocation rule {$section}\n\nAllocation is mandatory.\n\n";
        }
        $first = $this->createPageWithApprovedStatus($this->owner, $this->workspace, 'Finance notes', "# Notes\n\nAllocation follows approval.");
        $second = $this->createPageWithApprovedStatus($this->owner, $this->workspace, 'Review notes', "# Review\n\nAllocation follows approval.");
        $crowded = $this->createPageWithApprovedStatus($this->owner, $this->workspace, 'Allocation plan', $source);
        $rankQueries = 0;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$rankQueries): void {
            if (str_contains($sql, 'ts_rank(p.stemmed_search_vector')) {
                $rankQueries++;
            }
        });

        $hits = $this->hits(['query' => 'allocation', 'limit' => 3, 'max_per_page' => 1]);
        self::assertEqualsCanonicalizing([$crowded->uid, $first->uid, $second->uid], array_column($hits, 'page_uid'));
        self::assertSame(1, $rankQueries);
    }

    /** @return list<mixed> */
    private function catalog(): array
    {
        $this->flushHeaders();
        $response = $this->withHeaders(['Authorization' => 'Bearer ' . $this->token, 'MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => 'tools/list'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 'list', 'method' => 'tools/list', 'params' => ['per_page' => 50, '_meta' => $this->modernMcpMetadata()]])->assertOk();
        $tools = $response->json('result.tools');
        self::assertIsArray($tools);

        return array_column($tools, 'name');
    }

    /**
     * @phpstan-impure
     * @param array<string, mixed> $input
     * @return list<array<string, mixed>>
     */
    private function hits(array $input): array
    {
        return $this->payloadList($this->successfulToolPayload($this->callTool($this->token, self::TOOL, $input)), 'results');
    }

    private function enableIndex(): InstallationSettings
    {
        return InstallationSettings::query()->forceCreate(app(InstallationLimitSettings::class)->current()->toPersistenceArray() + [
            'passage_retrieval_enabled' => true, 'passage_retrieval_generation' => 1, 'passage_retrieval_extractor_revision' => 1,
        ]);
    }
}
