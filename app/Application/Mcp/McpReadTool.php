<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Application\Mcp\Input\McpReadInput;

use App\Application\Mcp\Output\McpImageSearchabilityView;
use App\Application\Mcp\Output\McpReadPayload;
use App\Application\Mcp\Output\McpReadVersionView;
use App\Application\Mcp\Output\McpUntrustedImage;
use App\Application\Mcp\Output\McpUntrustedText;
use App\Application\Mcp\Output\McpXlsxOverview;
use App\Application\Mcp\Output\McpXlsxSelectionView;
use App\Application\PageCatalog\ArtifactContentReader;
use App\Application\PageCatalog\DocxProcessorConfiguration;
use App\Application\PageCatalog\ImageArtifactLimits;
use App\Application\PageCatalog\PageSearchVectorUpdater;
use App\Application\PageCatalog\PageTextExtractor;
use App\Application\PageCatalog\PdfProcessorConfiguration;
use App\Application\PageCatalog\RasterImageInspector;
use App\Application\PageCatalog\XlsxProcessorConfiguration;
use App\Application\Provenance\ProvenanceReadModel;
use App\Application\Provenance\VersionGrounding;
use App\Domain\DomainRuleViolation;
use App\Domain\PageCatalog\PageType;
use App\Models\Page;
use App\Models\PageVersion;
use App\Models\User;

/**
 * MCP read tool: return one reachable page with its current content wrapped
 * in the untrusted-data envelope.
 */
final readonly class McpReadTool
{
    public function __construct(
        private McpPageResolver $pages,
        private McpRelationDetailsPayload $relations,
        private ArtifactContentReader $contentReader,
        private McpPagePayload $payload,
        private McpPageHierarchy $hierarchy,
        private RasterImageInspector $images,
        private ImageArtifactLimits $limits,
        private ProvenanceReadModel $provenance,
        private McpProvenancePayload $provenancePayload,
        private McpPdfVersionPayload $pdfPayload,
        private PdfProcessorConfiguration $pdfConfiguration,
        private XlsxProcessorConfiguration $xlsxConfiguration,
        private McpXlsxVersionPayload $xlsxPayload,
        private DocxProcessorConfiguration $docxConfiguration,
        private McpDocxVersionPayload $docxPayload,
        private McpWorkspaceListing $workspaces,
        private PageTextExtractor $textExtractor,
    ) {
    }

    public function handle(User $actor, McpReadInput $input): McpToolResult
    {
        $page = $this->pages->viewablePage($actor, $input->pageUid);

        if (!$page instanceof Page) {
            return McpToolResult::notFound();
        }

        if ($page->type !== PageType::Xlsx && ($input->xlsxSheet !== null || $input->xlsxRange !== null)) {
            return McpToolResult::error(McpToolError::invalidRequest(
                'Arguments [xlsx_sheet] and [xlsx_range] are available only for Excel workbook reads.',
            ));
        }

        if ($page->type === PageType::Pdf && !$this->pdfConfiguration->enabled()) {
            return McpToolResult::error(McpToolError::unsupportedContentType(
                'PDF content is not available through MCP yet.',
            ));
        }

        if ($page->type === PageType::Xlsx && !$this->xlsxConfiguration->enabled()) {
            return McpToolResult::error(McpToolError::unsupportedContentType(
                'Excel workbook content is not available through MCP.',
            ));
        }

        if ($page->type === PageType::Docx
            && (!$this->docxConfiguration->enabled() || !$this->pdfConfiguration->enabled())) {
            return McpToolResult::error(McpToolError::unsupportedContentType(
                'Word document content is not available through MCP.',
            ));
        }

        $includeContent = $input->includes(McpReadSection::Content);
        $includeText = $input->includes(McpReadSection::Text);

        $current = $page->currentVersion;

        if (!$current instanceof PageVersion) {
            return McpToolResult::error(McpToolError::contentUnavailable(
                'Page content is unavailable.',
            ));
        }
        $version = $input->versionUid === null || $input->versionUid === $current->uid
            ? $current
            : $page->versions()->whereKey($input->versionUid)->first();
        if (!$version instanceof PageVersion) {
            return McpToolResult::notFound();
        }
        $selectedVersion = $input->versionUid === null ? null : new McpReadVersionView(
            $version->uid,
            $version->version_number,
            $this->changeSummary($version),
        );
        $historical = $version->uid !== $current->uid;
        if ($historical && ($includeContent || $includeText) && $version->extracted_text === null
            && in_array($page->type, [PageType::Pdf, PageType::Docx], true)) {
            return McpToolResult::error(McpToolError::contentUnavailable('Extracted text is unavailable for this retained document version.'));
        }

        $workspacePath = $this->workspaces->pathsFor($actor, [$page->workspace_uid]);
        $grounding = VersionGrounding::forVersion($version);
        $pageView = $this->payload->forPage(
            $page,
            $workspacePath[$page->workspace_uid] ?? null,
            includeCategory: true,
            relations: $this->relations->forPage($actor, $page, withRelations: true),
            grounding: $grounding
        );

        if ($page->type === PageType::Pdf) {
            $pdf = $this->pdfPayload->forVersion($version);

            if ($pdf === null) {
                return McpToolResult::error(McpToolError::contentUnavailable(
                    'Page content is unavailable.',
                ));
            }

            $hierarchy = $this->hierarchy->forPages($actor, [$page]);

            return McpToolResult::success(new McpReadPayload(
                page: $pageView,
                format: $input->untrustedFormat,
                currentVersionUid: $current->uid,
                currentVersionChangeSummary: $this->changeSummary($current),
                selectedVersion: $selectedVersion,
                hierarchy: $hierarchy[$page->uid],
                provenance: $input->includes(McpReadSection::Provenance)
                    ? $this->provenancePayload->make($this->provenance->forVersion($version), $grounding)
                    : null,
                content: $includeContent
                    ? McpUntrustedText::fromNullable($version->extracted_text)
                    : null,
                extractedText: $includeText && !$includeContent
                    ? McpUntrustedText::fromNullable($version->extracted_text)
                    : null,
                pdf: $pdf,
            ));
        }

        if ($page->type === PageType::Xlsx) {
            $xlsx = $this->xlsxPayload->facts($version);

            if (
                $includeContent
                && ($input->xlsxSheet === null || $input->xlsxRange === null)
            ) {
                return McpToolResult::error(McpToolError::invalidRequest(
                    'Excel workbook content reads require both [xlsx_sheet] and [xlsx_range].',
                ));
            }

            $manifest = $this->xlsxPayload->manifest($version);
            if ($xlsx === null || ($manifest === null && ($includeContent || $includeText))) {
                return McpToolResult::error(McpToolError::contentUnavailable('Page content is unavailable.'));
            }
            $overview = $manifest === null ? null : McpXlsxOverview::fromManifest($manifest, $includeText);
            $selection = $includeContent
                ? McpXlsxSelectionView::fromJson(
                    $manifest,
                    (string) $input->xlsxSheet,
                    (string) $input->xlsxRange,
                )
                : null;

            $hierarchy = $this->hierarchy->forPages($actor, [$page]);

            return McpToolResult::success(new McpReadPayload(
                page: $pageView,
                format: $input->untrustedFormat,
                currentVersionUid: $current->uid,
                currentVersionChangeSummary: $this->changeSummary($current),
                selectedVersion: $selectedVersion,
                hierarchy: $hierarchy[$page->uid],
                provenance: $input->includes(McpReadSection::Provenance)
                    ? $this->provenancePayload->make($this->provenance->forVersion($version), $grounding)
                    : null,
                xlsx: $xlsx,
                xlsxSelection: $selection,
                extractedText: $overview?->sample,
                xlsxOverview: $overview,
            ));
        }


        if ($page->type === PageType::Docx) {
            $docx = $this->docxPayload->facts($version);
            if ($docx === null) {
                return McpToolResult::error(McpToolError::contentUnavailable('Page content is unavailable.'));
            }
            $hierarchy = $this->hierarchy->forPages($actor, [$page]);

            return McpToolResult::success(new McpReadPayload(
                page: $pageView,
                format: $input->untrustedFormat,
                currentVersionUid: $current->uid,
                currentVersionChangeSummary: $this->changeSummary($current),
                selectedVersion: $selectedVersion,
                hierarchy: $hierarchy[$page->uid],
                provenance: $input->includes(McpReadSection::Provenance)
                    ? $this->provenancePayload->make($this->provenance->forVersion($version), $grounding)
                    : null,
                content: $includeContent
                    ? McpUntrustedText::fromNullable($version->extracted_text)
                    : null,
                extractedText: $includeText && !$includeContent
                    ? McpUntrustedText::fromNullable($version->extracted_text)
                    : null,
                docx: $docx,
            ));
        }

        // Image reads share the installation's configured artifact byte limit
        // with every other read path, so any derivative small enough to be
        // stored is small enough to return. Base64 framing expands this by
        // roughly one third; the operator bounds it through the same setting.
        $imageReadLimit = $this->limits->maxStoredBytes();

        if (
            $includeContent
            && $page->type === PageType::Image
            && $version->byte_size > $imageReadLimit
        ) {
            return McpToolResult::error(McpToolError::contentTooLarge(
                'Image content exceeds the MCP response size limit.',
            ));
        }

        $textFromSource = $includeText && !$includeContent
            && ($page->type === PageType::Markdown || ($historical && $page->type === PageType::HtmlArtifact));
        $content = $includeContent || $textFromSource
            ? $this->contentReader->read(
                $version->content_storage_path,
                $page->type === PageType::Image ? $imageReadLimit : null,
            )
            : null;

        if ($textFromSource && $content === null) {
            return McpToolResult::error(McpToolError::contentUnavailable(
                'Page content is unavailable.',
            ));
        }

        $hierarchy = $this->hierarchy->forPages($actor, [$page]);
        $provenance = $input->includes(McpReadSection::Provenance)
            ? $this->provenancePayload->make($this->provenance->forVersion($version), $grounding)
            : null;
        $descriptionMissing = $page->type === PageType::HtmlArtifact
            && $page->description === null
            && mb_strlen(trim($current->extracted_text ?? '')) < 120;

        if (!$includeContent) {
            return McpToolResult::success(new McpReadPayload(
                page: $pageView,
                format: $input->untrustedFormat,
                currentVersionUid: $current->uid,
                currentVersionChangeSummary: $this->changeSummary($current),
                selectedVersion: $selectedVersion,
                hierarchy: $hierarchy[$page->uid],
                provenance: $provenance,
                extractedText: $includeText ? McpUntrustedText::fromNullable(match ($page->type) {
                    PageType::Image => $page->description,
                    PageType::Markdown => mb_substr((string) $content, 0, PageSearchVectorUpdater::MAX_EXTRACTED_TEXT_SEARCH_CHARACTERS),
                    default => $textFromSource
                        ? mb_substr($this->textExtractor->extract($page->type, (string) $content), 0, PageSearchVectorUpdater::MAX_EXTRACTED_TEXT_SEARCH_CHARACTERS)
                        : $version->extracted_text,
                }) : null,
                descriptionMissing: $descriptionMissing,
                imageSearchability: $page->type === PageType::Image
                    ? $this->imageSearchability($page)
                    : null,
            ));
        }

        if ($content === null) {
            return McpToolResult::error(McpToolError::contentUnavailable('Page content is unavailable.'));
        }

        if ($page->type === PageType::Image) {
            try {
                $image = $this->images->inspectStored($content);
            } catch (DomainRuleViolation) {
                return McpToolResult::error(McpToolError::contentUnavailable(
                    'Page content is unavailable.',
                ));
            }

            return McpToolResult::success(new McpReadPayload(
                page: $pageView,
                format: $input->untrustedFormat,
                currentVersionUid: $current->uid,
                currentVersionChangeSummary: $this->changeSummary($current),
                selectedVersion: $selectedVersion,
                hierarchy: $hierarchy[$page->uid],
                provenance: $provenance,
                content: new McpUntrustedImage($image->mediaType),
                extractedText: $includeText ? McpUntrustedText::fromNullable($page->description) : null,
                imageSearchability: $this->imageSearchability($page),
            ), new McpImageContent($content, $image->mediaType));
        }

        return McpToolResult::success(new McpReadPayload(
            page: $pageView,
            format: $input->untrustedFormat,
            currentVersionUid: $current->uid,
            currentVersionChangeSummary: $this->changeSummary($current),
            selectedVersion: $selectedVersion,
            hierarchy: $hierarchy[$page->uid],
            provenance: $provenance,
            content: new McpUntrustedText($content, $this->payload->mediaType($page)),
            extractedText: McpUntrustedText::fromNullable($version->extracted_text),
            descriptionMissing: $descriptionMissing,
        ));
    }

    private function imageSearchability(Page $page): McpImageSearchabilityView
    {
        return new McpImageSearchabilityView(
            $page->description === null || trim($page->description) === '',
        );
    }

    private function changeSummary(PageVersion $version): ?McpUntrustedText
    {
        return $version->change_summary === null
            ? null
            : new McpUntrustedText($version->change_summary);
    }
}
