<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Application\Mcp\Input\McpListTaxonomyInput;
use App\Application\Mcp\Output\McpCategoryView;
use App\Application\Mcp\Output\McpTagView;
use App\Application\Mcp\Output\McpTaxonomyPayload;
use App\Application\Mcp\Output\McpUntrustedText;
use App\Application\PageCatalog\PageFilterTaxonomy;
use App\Models\Category;
use App\Models\Tag;
use App\Models\User;

/**
 * Lists categories in reachable workspaces plus taxonomy attached to pages the
 * token can search. Workspace-scoped tokens are constrained by the same
 * effective-authority context as search.
 */
final readonly class McpListTaxonomyTool
{
    public function __construct(
        private PageFilterTaxonomy $taxonomy,
    ) {
    }

    public function handle(User $actor, McpListTaxonomyInput $input): McpToolResult
    {
        $taxonomy = $this->taxonomy->forUser($actor, $input->workspaceUid, countPages: true);
        $allCategories = $input->kind === 'tags' ? [] : $taxonomy->categories;
        $allTags = $input->kind === 'categories' ? [] : $taxonomy->tags;
        $categoryTotal = count($allCategories);
        $total = $categoryTotal + count($allTags);
        $categories = array_slice($allCategories, $input->offset, $input->limit);
        $tags = array_slice($allTags, max(0, $input->offset - $categoryTotal), $input->limit - count($categories));
        $nextOffset = $input->offset + count($categories) + count($tags);

        return McpToolResult::success(new McpTaxonomyPayload(
            categories: array_map(static fn (Category $category): McpCategoryView => new McpCategoryView(
                uid: $category->uid,
                name: new McpUntrustedText($category->name),
                slug: new McpUntrustedText($category->slug),
                workspaceUid: $category->workspace_uid,
                workspaceName: new McpUntrustedText($category->workspace->name),
                pageCount: $taxonomy->categoryCounts[$category->uid] ?? 0,
            ), $categories),
            tags: array_map(static fn (Tag $tag): McpTagView => new McpTagView(
                uid: $tag->uid,
                name: new McpUntrustedText($tag->name),
                slug: new McpUntrustedText($tag->slug),
                pageCount: $taxonomy->tagCounts[$tag->uid] ?? 0,
            ), $tags),
            totalCount: $total,
            nextCursor: $nextOffset < $total ? (string) $nextOffset : null,
            format: $input->format,
        ));
    }
}
