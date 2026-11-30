<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Application\Mcp\Input\McpSearchInput;

use App\Application\Mcp\Output\McpHierarchyView;
use App\Application\Mcp\Output\McpSearchPayload;
use App\Application\Mcp\Output\McpSearchResultView;
use App\Application\Mcp\Output\McpUntrustedText;
use App\Application\PageCatalog\DocxProcessorConfiguration;
use App\Application\PageCatalog\PageSearch;
use App\Application\PageCatalog\PageSearchFilters;
use App\Application\PageCatalog\PageSearchResult;
use App\Application\PageCatalog\PdfProcessorConfiguration;
use App\Application\PageCatalog\TagVocabulary;
use App\Application\PageCatalog\XlsxProcessorConfiguration;
use App\Application\Provenance\VersionGrounding;
use App\Domain\PageCatalog\PageStatus;
use App\Domain\PageCatalog\PageType;
use App\Models\McpAccessToken;
use App\Models\Page;
use App\Models\PageVersion;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Str;

/**
 * MCP search tool: full-text page search through the same PageSearch the
 * human UI uses. Snippets additionally require the mcp:read scope because
 * they expose page content, not just metadata.
 */
final readonly class McpSearchTool
{
    public function __construct(
        private McpRelationDetailsPayload $relationDetails,
        private PageSearch $pageSearch,
        private McpPageHierarchy $hierarchy,
        private PdfProcessorConfiguration $pdfConfiguration,
        private XlsxProcessorConfiguration $xlsxConfiguration,
        private DocxProcessorConfiguration $docxConfiguration,
        private McpXlsxVersionPayload $xlsxPayload,
        private McpDocxVersionPayload $docxPayload,
        private McpWorkspaceListing $workspaces,
        private TagVocabulary $tags,
    ) {
    }

    public function handle(User $actor, McpAccessToken $token, McpSearchInput $input): McpToolResult
    {
        $includeSnippet = !$input->compact && $input->includeSnippet;

        if ($includeSnippet && !$token->hasScope(McpAccessTokenIssuer::SCOPE_READ)) {
            return McpToolResult::error(McpToolError::insufficientScope(
                'The mcp:read scope is required for snippets.',
            ));
        }

        $status = $input->status;
        $statuses = $status instanceof PageStatus
            ? [$status]
            : ($input->includeArchived
                ? PageStatus::cases()
                : PageSearchFilters::activeStatuses());
        $categoryUid = $input->categoryUid;
        $this->tags->ensureVisible($actor, $input->tagUids);
        $provider = $input->aiProvider;
        $type = $input->type;

        if ($type === PageType::Pdf && !$this->pdfConfiguration->enabled()) {
            return McpToolResult::error(McpToolError::unsupportedContentType(
                'PDF content is not available through MCP yet.',
            ));
        }

        if ($type === PageType::Xlsx && !$this->xlsxConfiguration->enabled()) {
            return McpToolResult::error(McpToolError::unsupportedContentType(
                'Excel workbook content is not available through MCP.',
            ));
        }

        if ($type === PageType::Docx
            && (!$this->docxConfiguration->enabled() || !$this->pdfConfiguration->enabled())) {
            return McpToolResult::error(McpToolError::unsupportedContentType(
                'Word document content is not available through MCP.',
            ));
        }

        $excludedTypes = [];

        if (!$this->pdfConfiguration->enabled()) {
            $excludedTypes[] = PageType::Pdf;
        }

        if (!$this->xlsxConfiguration->enabled()) {
            $excludedTypes[] = PageType::Xlsx;
        }

        if (!$this->docxConfiguration->enabled() || !$this->pdfConfiguration->enabled()) {
            $excludedTypes[] = PageType::Docx;
        }

        $filters = new PageSearchFilters(
            query: $input->query,
            workspaceUid: $input->workspaceUid,
            type: $type,
            statuses: $statuses,
            categoryUids: $categoryUid === null ? [] : [$categoryUid],
            tagUids: $input->tagUids,
            ownerUserUid: $input->ownerUserUid,
            sort: $input->sort,
            aiProviders: $provider === null ? [] : [$provider],
            aiModelQuery: $input->aiModelQuery,
            provenanceScope: $input->provenanceScope,
            excludedTypes: $excludedTypes,
            includeDescendants: $input->includeDescendants,
            documentDateFrom: $input->documentDateFrom,
            documentDateTo: $input->documentDateTo,
            documentDateAscending: $input->documentDateAscending,
            categoryName: $input->categoryName,
            tagNames: $input->tagNames,
            matchAllTags: $input->matchAllTags,
            preferredTagNames: $input->preferredTagNames,
            includeSuperseded: $input->includeSuperseded,
            relationState: $input->relationState,
        );
        $window = $this->pageSearch->countedWindow(
            actor: $actor,
            filters: $filters,
            includeSnippets: $includeSnippet,
            offset: $input->offset,
            limit: $input->limit,
            includeMatchContext: true,
            includeCatalogContext: !$input->compact,
            fallbackToAnyTerms: true,
            aliasQuery: McpSearchAliases::fallbackQuery($input->query, $input->queryAliases),
        );
        $results = $window->results;
        $includeOfficeFacts = !$input->compact && $token->hasScope(McpAccessTokenIssuer::SCOPE_READ);

        if ($includeOfficeFacts) {
            /** @var list<PageVersion> $officeVersions */
            $officeVersions = [];

            foreach ($results as $result) {
                $page = $result->page;

                if (
                    in_array($page->type, [PageType::Xlsx, PageType::Docx], true)
                    && $page->currentVersion instanceof PageVersion
                ) {
                    $officeVersions[] = $page->currentVersion;
                }
            }

            if ($officeVersions !== []) {
                /** @var EloquentCollection<int, PageVersion> $versions */
                $versions = new EloquentCollection($officeVersions);
                $versions->loadMissing(['xlsxFacts', 'docxFacts']);
            }
        }

        $hierarchyByPageUid = $input->compact ? [] : $this->hierarchy->forPages(
            $actor,
            array_map(static fn (PageSearchResult $result): Page => $result->page, $results),
        );
        $workspacePaths = $input->compact ? [] : $this->workspaces->pathsFor($actor, array_values(array_unique(array_map(
            static fn (PageSearchResult $result): string => $result->page->workspace_uid,
            $results,
        ))));

        return McpToolResult::success(new McpSearchPayload(
            results: array_map(function (PageSearchResult $result) use (
                $hierarchyByPageUid,
                $includeOfficeFacts,
                $includeSnippet,
                $workspacePaths,
                $input,
                $actor,
            ): McpSearchResultView {
                $page = $result->page;
                $version = $page->currentVersion;

                return new McpSearchResultView(
                    uid: $page->uid,
                    title: new McpUntrustedText($page->title),
                    type: $page->type->value,
                    status: $page->status->value,
                    currentVersionUid: $page->current_version_uid,
                    metadataRevision: $page->metadata_revision,
                    relations: $input->compact ? null : $this->relationDetails->forPage($actor, $page),
                    grounding: VersionGrounding::forVersion($version),
                    hubScope: !$input->compact && $page->is_hub ? $page->hub_scope : null,
                    tags: array_values(array_map(
                        static fn (Tag $tag): McpUntrustedText => new McpUntrustedText($tag->name),
                        $page->tags->sortBy('name')->values()->all(),
                    )),
                    hierarchy: $hierarchyByPageUid[$page->uid] ?? new McpHierarchyView(null, [], 0, 0),
                    updatedAt: $page->updated_at?->toISOString(),
                    documentDate: $page->document_date?->toDateString(),
                    workspace: $workspacePaths[$page->workspace_uid] ?? null,
                    snippet: $includeSnippet ? McpUntrustedText::fromNullable($result->snippet) : null,
                    categoryName: !$input->compact && $page->category !== null ? new McpUntrustedText($page->category->name) : null,
                    categoryUid: !$input->compact ? $page->category_uid : null,
                    description: !$input->compact && $page->description !== null
                        ? new McpUntrustedText(Str::limit($page->description, 180)) : null,
                    xlsx: $includeOfficeFacts
                        && $page->type === PageType::Xlsx
                        && $version instanceof PageVersion
                            ? $this->xlsxPayload->facts($version)
                            : null,
                    docx: $includeOfficeFacts
                        && $page->type === PageType::Docx
                        && $version instanceof PageVersion
                            ? $this->docxPayload->facts($version)
                            : null,
                );
            }, $results),
            totalCount: $window->totalCount,
            offset: $input->offset,
            format: $input->untrustedFormat,
            compact: $input->compact,
            matchMode: $input->query !== null && $window->totalCount > 0 ? $window->matchMode : null,
            spellingHint: $window->spellingHint,
            includeRevisions: $input->includeRevisions,
            responseBudgetBytes: $input->responseBudgetBytes,
        ));
    }
}
