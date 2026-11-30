<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Application\Identity\CreateSharedWorkspace;
use App\Domain\Identity\WorkspaceRole;
use Illuminate\Support\Facades\Storage;

final class McpRetrievalMetadataTest extends McpTestCase
{
    public function test_writes_can_declare_untrusted_fields_and_read_includes_the_category(): void
    {
        Storage::fake('artifacts');
        $actor = $this->createServiceAccount('Catalog editor', 'catalog-format-editor@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($actor, 'Catalog formats');
        $token = $this->issueToken($actor, ['mcp:create', 'mcp:organize', 'mcp:read'])->plainTextToken;
        $format = ['untrusted_format' => 'declared'];
        $category = $this->successfulToolPayload($this->callTool($token, 'create_category', $format + [
            'workspace_uid' => $workspace->uid, 'name' => 'Reference Guides',
        ]));
        $this->assertSame('Reference Guides', $category['name']);
        $this->assertSame(['name', 'slug'], data_get($category, 'untrusted.fields'));
        $tag = $this->successfulToolPayload($this->callTool($token, 'create_tag', $format + [
            'workspace_uid' => $workspace->uid, 'name' => 'Reference',
        ]));
        $this->assertSame('reference', $tag['name']);
        $this->assertSame(['name', 'slug'], data_get($tag, 'untrusted.fields'));
        $created = $this->successfulToolPayload($this->callTool($token, 'create', $format + [
            'workspace_uid' => $workspace->uid, 'type' => 'markdown', 'title' => 'Example', 'content' => '# Example',
            'change_summary' => 'Create the reference.', 'category_uid' => $category['uid'], 'tags' => ['reference'],
        ]));
        $this->assertSame('Example', $created['title']);
        $this->assertSame('Reference Guides', $created['category']);
        $this->assertSame(['title', 'tags[]', 'category'], data_get($created, 'untrusted.fields'));
        $organized = $this->successfulToolPayload($this->callTool($token, 'organize', $format + [
            'page_uid' => $created['uid'], 'expected_metadata_revision' => $created['metadata_revision'], 'title' => 'Edited example',
        ]));
        $this->assertSame('Edited example', $organized['title']);
        $this->assertSame('Reference Guides', $organized['category']);
        $this->assertSame(['title', 'tags[]', 'category'], data_get($organized, 'untrusted.fields'));
        $read = $this->successfulToolPayload($this->callTool($token, 'read', $format + [
            'page_uid' => $created['uid'], 'include' => [],
        ]));
        $this->assertSame($category['uid'], $read['category_uid']);
        $this->assertSame('Reference Guides', $read['category']);
        $untrustedFields = data_get($read, 'untrusted.fields');
        $this->assertIsArray($untrustedFields);
        $this->assertContains('category', $untrustedFields);
    }

    public function test_search_uses_explicit_aliases_and_suggests_only_from_visible_titles(): void
    {
        Storage::fake('artifacts');
        config(['pages.search_query_aliases' => '{"quellensteuer":["withholding tax"]}']);
        $owner = $this->createUser('Query Owner', 'query-owner@example.test');
        $reader = $this->createServiceAccount('Query Reader', 'query-reader@example.test');
        $workspaces = app(CreateSharedWorkspace::class);
        $visible = $workspaces->handle($owner, 'Visible glossary');
        $hidden = $workspaces->handle($owner, 'Other workspace');
        $this->addMember($visible, $reader, WorkspaceRole::Reader);
        $this->addMember($hidden, $reader, WorkspaceRole::Reader);
        $token = $this->issueToken($reader, ['mcp:search'], workspaceUids: [$visible->uid])->plainTextToken;
        $policy = $this->createPageWithApprovedStatus($owner, $visible, 'Withholding tax policy', '# Tax deductions');
        $this->createPageWithApprovedStatus($owner, $hidden, 'Infrastructure service plan', '# Restricted vocabulary');

        $alias = $this->successfulToolPayload($this->callTool($token, 'search', ['query' => 'Quellensteuer']));
        $this->assertSame(1, $alias['total_count']);
        $this->assertSame('alias', $alias['match_mode']);
        $this->assertSame($policy->uid, data_get($alias, 'results.0.uid'));

        $fromCaller = $this->successfulToolPayload($this->callTool($token, 'search', [
            'query' => 'retenue', 'query_aliases' => ['withholding tax'],
        ]));
        $this->assertSame(1, $fromCaller['total_count']);
        $this->assertSame('alias', $fromCaller['match_mode']);

        $exact = $this->successfulToolPayload($this->callTool($token, 'search', [
            'query' => 'detection OR withholding', 'query_aliases' => ['withholding tax'],
        ]));
        $this->assertSame(1, $exact['total_count']);
        $this->assertSame('primary', $exact['match_mode']);
        $excluded = $this->successfulToolPayload($this->callTool($token, 'search', [
            'query' => 'withholding -tax', 'query_aliases' => ['withholding tax'],
        ]));
        $this->assertSame(0, $excluded['total_count']);

        $typo = $this->successfulToolPayload($this->callTool($token, 'search', [
            'query' => 'witholding', 'untrusted_format' => 'declared',
        ]));
        $this->assertSame(0, $typo['total_count']);
        $this->assertSame('withholding', $typo['did_you_mean']);
        $this->assertSame(['did_you_mean'], data_get($typo, 'untrusted.fields'));

        $outOfScope = $this->successfulToolPayload($this->callTool($token, 'search', ['query' => 'infrastucture']));
        $this->assertSame(0, $outOfScope['total_count']);
        $this->assertArrayNotHasKey('did_you_mean', $outOfScope);

        $restricted = $this->createPageWithApprovedStatus($owner, $visible, 'Unrestricted label', '# A private note');
        $restricted->forceFill(['access_mode' => \App\Domain\PageCatalog\PageAccessMode::Restricted])->save();
        $privateHint = $this->successfulToolPayload($this->callTool($token, 'search', ['query' => 'unrestriced']));
        $this->assertArrayNotHasKey('did_you_mean', $privateHint);

        $invalid = $this->toolErrorPayload($this->callTool($token, 'search', [
            'query' => 'Quellensteuer', 'query_aliases' => ['a', 'b', 'c', 'd', 'e', 'f', 'g'],
        ]));
        $this->assertSame('invalid_request', $invalid['type']);
    }

    public function test_search_stems_terms_and_only_falls_back_without_explicit_operators(): void
    {
        Storage::fake('artifacts');
        $owner = $this->createServiceAccount('Keyword Editor', 'keyword-editor@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($owner, 'Keyword workspace');
        $token = $this->issueToken($owner, ['mcp:search'])->plainTextToken;
        $policy = $this->createPageWithApprovedStatus($owner, $workspace, 'Withholding tax policy', '# Withholds taxes at the source');

        $stemmed = $this->successfulToolPayload($this->callTool($token, 'search', ['query' => 'withholding taxes']));
        $this->assertSame([$policy->uid], array_column($this->payloadList($stemmed, 'results'), 'uid'));
        $this->assertSame('primary', $stemmed['match_mode']);

        $fallback = $this->successfulToolPayload($this->callTool($token, 'search', ['query' => 'withholding Abacus']));
        $this->assertSame([$policy->uid], array_column($this->payloadList($fallback, 'results'), 'uid'));
        $this->assertSame('any', $fallback['match_mode']);

        foreach (['the and of', '"withholding Abacus"', 'withholding -taxes'] as $query) {
            $noMatches = $this->successfulToolPayload($this->callTool($token, 'search', ['query' => $query]));
            $this->assertSame(0, $noMatches['total_count']);
            $this->assertArrayNotHasKey('match_mode', $noMatches);
        }

        $decision = $this->createPageWithApprovedStatus(
            $owner,
            $workspace,
            'Decision record',
            '# Withholding policy',
            tagNames: ['decisions'],
        );
        $unboosted = $this->successfulToolPayload($this->callTool($token, 'search', ['query' => 'withholding']));
        $this->assertSame($policy->uid, data_get($unboosted, 'results.0.uid'));
        $preferred = $this->successfulToolPayload($this->callTool($token, 'search', [
            'query' => 'withholding', 'prefer_tags' => ['Decisions'],
        ]));
        $this->assertSame([$decision->uid, $policy->uid], array_column($this->payloadList($preferred, 'results'), 'uid'));
    }

    public function test_page_search_prefers_title_coverage_and_recovers_undashed_identifiers(): void
    {
        Storage::fake('artifacts');
        $owner = $this->createServiceAccount('Relevance editor', 'relevance-editor@example.test');
        $workspace = app(CreateSharedWorkspace::class)->handle($owner, 'Relevance');
        $token = $this->issueToken($owner, ['mcp:search', 'mcp:read'])->plainTextToken;
        $gap = $this->createPageWithApprovedStatus($owner, $workspace, 'Abacus Gap Analysis · 2024', 'Review outstanding fields.');
        $this->createPageWithApprovedStatus($owner, $workspace, 'Abacus Findings', str_repeat('Abacus 2024 gap. ', 50));
        $reference = $this->createPageWithApprovedStatus($owner, $workspace, 'BB-1722', 'Incident reference.');
        $policy = $this->createPageWithApprovedStatus(
            $owner,
            $workspace,
            'Tax information',
            str_repeat('Tax information at the source. ', 12) . 'Amounts deducted for employee contributions.'
        );

        $ranked = $this->successfulToolPayload($this->callTool($token, 'search', ['query' => 'Abacus 2024 gap']));
        $this->assertSame($gap->uid, data_get($ranked, 'results.0.uid'));
        $identifier = $this->successfulToolPayload($this->callTool($token, 'search', ['query' => 'BB1722']));
        $this->assertSame('alias', $identifier['match_mode']);
        $this->assertSame($reference->uid, data_get($identifier, 'results.0.uid'));
        $snippet = $this->successfulToolPayload($this->callTool($token, 'search', [
            'query' => 'tax deducted at source', 'include_snippet' => true,
        ]));
        $this->assertSame($policy->uid, data_get($snippet, 'results.0.uid'));
        $this->assertStringContainsString('deducted', $this->payloadString($this->payloadArray($this->payloadList($snippet, 'results')[0], 'snippet'), 'data'));
        $lean = $this->successfulToolPayload($this->callTool($token, 'search', [
            'query' => 'Abacus 2024 gap', 'untrusted_format' => 'declared', 'include_revisions' => false,
        ]));
        $hit = $this->payloadList($lean, 'results')[0];
        $this->assertSame($gap->uid, $hit['uid']);
        $this->assertArrayNotHasKey('hierarchy', $hit);
        $this->assertArrayNotHasKey('current_version_uid', $hit);
        $this->assertArrayNotHasKey('metadata_revision', $hit);
    }

    public function test_search_context_date_order_and_workspace_path(): void
    {
        Storage::fake('artifacts');
        $owner = $this->createServiceAccount('Date editor', 'date-editor@example.test');
        $create = app(CreateSharedWorkspace::class);
        $root = $create->handle($owner, 'Finance');
        $child = $create->handle($owner, 'Accounting export', $root->uid);
        $token = $this->issueToken($owner, ['mcp:create', 'mcp:search', 'mcp:read'])->plainTextToken;
        $arguments = [
            'workspace_uid' => $child->uid, 'type' => 'markdown', 'description' => 'General reference.',
            'content' => '# Reference' . "\n\n" . str_repeat('Early introduction. ', 20) . ' The Abacus settings control mandatory fields.',
            'change_summary' => 'Import the export document.',
        ];

        $latest = $this->successfulToolPayload($this->callTool($token, 'create', [
            ...$arguments, 'title' => 'Document B', 'document_date' => '2024-02-29',
        ]));
        $older = $this->successfulToolPayload($this->callTool($token, 'create', [
            ...$arguments, 'title' => 'Document A', 'document_date' => '2017-01-01',
        ]));
        $undated = $this->successfulToolPayload($this->callTool($token, 'create', [
            ...$arguments, 'title' => 'Document C',
        ]));
        $invalid = $this->toolErrorPayload($this->callTool($token, 'create', [
            ...$arguments, 'title' => 'Invalid date', 'document_date' => '2023-02-29',
        ]));
        $this->assertSame('invalid_request', $invalid['type']);
        $this->assertSame('2024-02-29', $latest['document_date']);

        $payload = $this->successfulToolPayload($this->callTool($token, 'search', [
            'query' => 'Abacus mandatory', 'include_snippet' => true, 'sort' => 'document_date',
        ]));
        $results = $this->payloadList($payload, 'results');
        $this->assertSame([$latest['uid'], $older['uid'], $undated['uid']], array_column($results, 'uid'));
        $this->assertSame('2024-02-29', $results[0]['document_date']);
        $this->assertSame('General reference.', data_get($results[0], 'description.data'));
        $this->assertArrayNotHasKey('document_date', $results[2]);
        $this->assertSame($child->uid, $results[0]['workspace_uid']);
        $this->assertSame(['Finance', 'Accounting export'], array_column($this->payloadList($results[0], 'workspace_path'), 'data'));
        $this->assertStringContainsString('The Abacus settings control mandatory fields', $this->payloadString($this->payloadArray($results[0], 'snippet'), 'data'));

        $parentSearch = ['query' => 'Abacus mandatory', 'workspace_uid' => $root->uid];
        $inDescendants = $this->successfulToolPayload($this->callTool($token, 'search', $parentSearch));
        $this->assertSame(3, $inDescendants['total_count']);
        $minimal = $this->successfulToolPayload($this->callTool($token, 'search', [
            ...$parentSearch, 'view' => 'compact', 'untrusted_format' => 'declared', 'sort' => 'document_date',
        ]));
        $this->assertSame(['uid', 'title', 'tags', 'document_date'], array_keys($this->payloadList($minimal, 'results')[0]));
        $exactWorkspace = $this->successfulToolPayload($this->callTool($token, 'search', [
            ...$parentSearch, 'include_descendants' => false,
        ]));
        $this->assertSame(0, $exactWorkspace['total_count']);

        $scopedSearch = $this->issueToken($owner, ['mcp:search'], workspaceUids: [$root->uid])->plainTextToken;
        $outsideScope = $this->successfulToolPayload($this->callTool($scopedSearch, 'search', $parentSearch));
        $this->assertSame(0, $outsideScope['total_count']);

        $dateWindow = $this->successfulToolPayload($this->callTool($token, 'search', [
            ...$parentSearch, 'sort' => 'document_date', 'order' => 'asc',
            'document_date_from' => '2017-01-01', 'document_date_to' => '2024-02-29',
        ]));
        $this->assertSame([$older['uid'], $latest['uid']], array_column($this->payloadList($dateWindow, 'results'), 'uid'));
        $invalidWindow = $this->toolErrorPayload($this->callTool($token, 'search', [
            'document_date_from' => '2024-02-29', 'document_date_to' => '2017-01-01',
        ]));
        $this->assertSame('invalid_request', $invalidWindow['type']);

        $scoped = $this->issueToken($owner, ['mcp:read'], workspaceUids: [$child->uid])->plainTextToken;
        $read = $this->successfulToolPayload($this->callTool($scoped, 'read', ['page_uid' => $latest['uid'], 'include' => ['text']]));
        $this->assertSame($child->uid, $read['workspace_uid']);
        $this->assertSame('2024-02-29', $read['document_date']);
        $this->assertSame(['Accounting export'], array_column($this->payloadList($read, 'workspace_path'), 'data'));
        $this->assertStringNotContainsString($root->uid, json_encode($read, JSON_THROW_ON_ERROR));

        $reader = $this->createServiceAccount('Page reader', 'date-reader@example.test');
        $page = \App\Models\Page::query()->whereKey($latest['uid'])->sole();
        $this->grantUserPageAccess($page, $reader, $owner, WorkspaceRole::Reader);
        $readerToken = $this->issueToken($reader, ['mcp:read', 'mcp:search'])->plainTextToken;
        $granted = $this->successfulToolPayload($this->callTool($readerToken, 'read', ['page_uid' => $page->uid, 'include' => []]));
        $this->assertArrayNotHasKey('workspace_uid', $granted);
        $this->assertArrayNotHasKey('workspace_path', $granted);
    }

    public function test_declared_format_is_opt_in_and_budgeted_on_the_bytes_actually_sent(): void
    {
        Storage::fake('artifacts');
        $owner = $this->createUser('Format owner', 'format-owner@example.test');
        $agent = $this->createServiceAccount('Format reader', 'format-reader@example.test');
        $create = app(CreateSharedWorkspace::class);
        $root = $create->handle($owner, 'Finance');
        $workspace = $create->handle($owner, 'Accounting export', $root->uid);
        $this->addMember($root, $agent, WorkspaceRole::Reader);
        $token = $this->issueToken($agent, ['mcp:search', 'mcp:read'])->plainTextToken;
        $first = null;

        for ($i = 10; $i < 32; ++$i) {
            $page = $this->createPageWithApprovedStatus(
                $owner,
                $workspace,
                'Abacus reference ' . $i,
                '# Abacus fields',
                tagNames: ['invoice', 'exports', 'workbook'],
            );
            $first ??= $page;
        }
        $this->assertInstanceOf(\App\Models\Page::class, $first);
        $args = ['query' => 'Abacus', 'include_snippet' => true, 'limit' => 20, 'sort' => 'title'];
        $default = $this->successfulToolPayload($this->callTool($token, 'search', $args));
        $this->assertSame($default, $this->successfulToolPayload($this->callTool($token, 'search', [...$args, 'untrusted_format' => 'wrapped'])));
        $compactResponse = $this->callTool($token, 'search', [...$args, 'untrusted_format' => 'declared']);
        $compact = $this->successfulToolPayload($compactResponse);
        $this->assertSame('declared', $compact['untrusted_format']);
        $this->assertTrue($compact['truncated']);
        $firstResults = $this->payloadList($compact, 'results');
        $this->assertGreaterThan(count($this->payloadList($default, 'results')), count($firstResults));
        $this->assertSame('Abacus reference 10', $firstResults[0]['title']);
        $this->assertSame(['Finance', 'Accounting export'], $firstResults[0]['workspace_path']);
        $this->assertSame(['results[].title', 'results[].tags[]', 'results[].description', 'results[].workspace_path[]', 'results[].snippet'], $this->payloadArray($compact, 'untrusted')['fields']);
        $encoded = $compactResponse->json('result.content.0.text');
        $this->assertIsString($encoded);
        $this->assertLessThanOrEqual(5000, strlen($encoded));
        $next = $this->successfulToolPayload($this->callTool($token, 'search', [...$args, 'cursor' => $compact['next_cursor'], 'untrusted_format' => 'declared']));
        $firstUids = array_column($firstResults, 'uid');
        foreach ($this->payloadList($next, 'results') as $result) {
            $this->assertNotContains($result['uid'], $firstUids);
        }

        $tree = $this->successfulToolPayload($this->callTool($token, 'list_workspaces', ['tree' => true, 'untrusted_format' => 'declared']));
        $this->assertSame('Finance', data_get($tree, 'workspaces.0.name'));
        $this->assertSame('Accounting export', data_get($tree, 'workspaces.0.children.0.name'));
        $this->assertSame(['workspaces[].name', 'workspaces[].children[].name'], data_get($tree, 'untrusted.fields'));
        $read = $this->successfulToolPayload($this->callTool($token, 'read', ['page_uid' => $first->uid, 'untrusted_format' => 'declared']));
        $this->assertSame('Abacus reference 10', $read['title']);
        $this->assertSame('text/markdown', data_get($read, 'content.media_type'));
        $this->assertIsString($read['extracted_text']);
        $fields = data_get($read, 'untrusted.fields');
        $this->assertIsArray($fields);
        $this->assertContains('extracted_text', $fields);

        foreach ([['untrusted_format' => 'wrong'], ['extra' => 1]] as $invalid) {
            $this->assertSame('invalid_request', $this->toolErrorPayload($this->callTool($token, 'search', $invalid))['type']);
        }
    }
}
