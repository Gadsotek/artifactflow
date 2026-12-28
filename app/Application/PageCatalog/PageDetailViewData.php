<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Application\Administration\RealtimeConfiguration;
use App\Application\ExternalSharing\ExternalShareInventoryPage;
use App\Application\ExternalSharing\ExternalShareInventoryView;
use App\Application\ExternalSharing\ExternalSharingPolicySettings;
use App\Application\ExternalSharing\ListExternalShares;
use App\Application\Provenance\PageVersionProvenanceView;
use App\Application\Provenance\ProvenanceReadModel;
use App\Domain\PageCatalog\PageStatus;
use App\Domain\PageCatalog\PageType;
use App\Models\Category;
use App\Models\DocxVersionFact;
use App\Models\Page;
use App\Models\PageVersion;
use App\Models\PdfVersionFact;
use App\Models\Tag;
use App\Models\User;
use App\Models\Workspace;
use App\Models\XlsxVersionFact;

final readonly class PageDetailViewData
{
    public function __construct(
        private PageAccess $access,
        private PageActivity $pageActivity,
        private PageHierarchy $pageHierarchy,
        private PageDetailContent $content,
        private PageDetailMetadataOptions $metadataOptions,
        private PageDetailAccessOptions $accessOptions,
        private PageWorkspaceMoveOptions $moveOptions,
        private RealtimeConfiguration $realtimeConfiguration,
        private ProvenanceReadModel $provenance,
        private ExternalSharingPolicySettings $externalSharingPolicy,
        private ListExternalShares $externalShares,
        private PdfProcessorConfiguration $pdfProcessorConfiguration,
        private XlsxProcessorConfiguration $xlsxProcessorConfiguration,
        private DocxProcessorConfiguration $docxProcessorConfiguration,
    ) {
    }

    /**
     * @return array{
     *     artifactPreviewUrl: string|null,
     *     baseVersionUid: string|null,
     *     canArchive: bool,
     *     canDelete: bool,
     *     canEdit: bool,
     *     canMoveWorkspace: bool,
     *     canMutateContent: bool,
     *     canOpenContentEditor: bool,
     *     canReprocessDocx: bool,
     *     canReprocessPdf: bool,
     *     canReprocessXlsx: bool,
     *     canRestoreVersions: bool,
     *     canManageAccess: bool,
     *     category: Category|null,
     *     contentUnavailable: bool,
     *     contentEditorDialogId: string,
     *     contentEditorLabel: string,
     *     externalShareInventory: ExternalShareInventoryPage,
     *     externalShareInventoryView: ExternalShareInventoryView,
     *     externalShareMaxExpiryHours: int,
     *     externalShareVersionLabels: array<string, string>,
     *     externalSharingUnavailableReason: string|null,
     *     metadataCategories: list<Category>,
     *     metadataOwners: list<User>,
     *     metadataParentPages: list<Page>,
     *     metadataTagNames: string,
     *     page: Page,
     *     pageActivity: list<PageActivityItem>,
     *     pageHierarchy: PageHierarchyResult,
     *     pageMoveTargets: list<PageWorkspaceMoveTarget>,
     *     pageAccessGrants: list<PageAccessGrantItem>,
     *     pageAccessWorkspaceTargets: list<PageAccessWorkspaceTargetItem>,
     *     pagePresenceActorName: string,
     *     pagePresenceActorUid: string,
     *     pagePresenceEnabled: bool,
     *     pdfArtifactsEnabled: bool,
     *     pdfExtractionStatus: PdfExtractionStatusView|null,
     *     xlsxArtifactsEnabled: bool,
     *     xlsxFacts: XlsxVersionFact|null,
     *     docxArtifactsEnabled: bool,
     *     docxFacts: DocxVersionFact|null,
     *     pageProvenance: PageVersionProvenanceView|null,
     *     renderedEditorMarkdown: string|null,
     *     renderedMarkdown: string|null,
     *     sourcePreview: string|null,
     *     editorLineEnding: string,
     *     tags: list<Tag>,
     *     version: PageVersion|null,
     *     versions: list<PageVersion>,
     *     workspace: Workspace|null
     * }
     */
    public function forPage(
        User $actor,
        Page $page,
        ExternalShareInventoryView $shareView = ExternalShareInventoryView::Current,
        ?string $shareCursorUid = null,
    ): array {
        $canEdit = $this->access->canEdit($actor, $page);
        $canMutateContent = $canEdit
            && $page->status !== PageStatus::Archived;
        $canManageAccess = $this->access->canManageAccess($actor, $page);
        $externalSharingPolicy = $this->externalSharingPolicy->current();
        $pdfEnabled = $this->pdfProcessorConfiguration->enabled();
        $xlsxEnabled = $this->xlsxProcessorConfiguration->enabled();
        $docxEnabled = $this->docxProcessorConfiguration->enabled() && $pdfEnabled;
        $sharingUnavailableReason = match (true) {
            !$externalSharingPolicy->enabled => 'External sharing is disabled for this installation. A System Admin can enable it in installation settings.',
            $page->status === PageStatus::Archived => 'Archived pages cannot be shared externally.',
            $page->current_version_uid === null => 'This page has no current version to share.',
            $page->type === PageType::Pdf && !$pdfEnabled => 'PDF artifacts are disabled for this installation. Existing links remain unavailable until PDF support is enabled again.',
            $page->type === PageType::Xlsx && !$xlsxEnabled => 'Excel workbook artifacts are disabled for this installation.',
            $page->type === PageType::Docx && !$docxEnabled => 'Word document artifacts are disabled for this installation.',
            default => null,
        };
        $inventory = $canManageAccess
            ? $this->externalShares->forBrowser(
                $actor,
                $page->uid,
                $shareView,
                $shareCursorUid,
                sharingAvailable: $sharingUnavailableReason === null,
            )
            : new ExternalShareInventoryPage([], false);
        $content = $this->content->forPage($actor, $page, $canMutateContent);
        $canOpenContentEditor = $canMutateContent && match ($page->type) {
            PageType::Image => true,
            PageType::Pdf => $pdfEnabled,
            PageType::Xlsx => $xlsxEnabled,
            PageType::Docx => $docxEnabled,
            default => $content->sourcePreview !== null,
        };
        $tags = array_values($page->tags()->orderBy('name')->get()->all());
        $pageMoveTargets = $this->moveOptions->forPage($actor, $page);
        $contentEditorAction = $this->contentEditorAction($page->type);
        $versions = $this->versionsFor($page);

        return [
            'artifactPreviewUrl' => $content->artifactPreviewUrl,
            'baseVersionUid' => $page->current_version_uid,
            'canArchive' => $this->access->canArchive($actor, $page),
            'canDelete' => $this->access->canHardDelete($actor, $page),
            'canEdit' => $canEdit,
            'canMoveWorkspace' => $pageMoveTargets !== [],
            'canMutateContent' => $canMutateContent,
            'canOpenContentEditor' => $canOpenContentEditor,
            'canReprocessPdf' => $canMutateContent
                && $page->type === PageType::Pdf
                && $page->current_version_uid !== null
                && $this->pdfProcessorConfiguration->enabled(),
            'canReprocessXlsx' => $canMutateContent
                && $page->type === PageType::Xlsx
                && $page->current_version_uid !== null
                && $this->xlsxProcessorConfiguration->enabled(),
            'canReprocessDocx' => $canMutateContent
                && $page->type === PageType::Docx
                && $page->current_version_uid !== null
                && $this->docxProcessorConfiguration->enabled()
                && $this->pdfProcessorConfiguration->enabled(),
            'canRestoreVersions' => $canMutateContent
                && ($page->type !== PageType::Pdf || $this->pdfProcessorConfiguration->enabled())
                && ($page->type !== PageType::Xlsx || $this->xlsxProcessorConfiguration->enabled())
                && ($page->type !== PageType::Docx || ($this->docxProcessorConfiguration->enabled()
                    && $this->pdfProcessorConfiguration->enabled())),
            'canManageAccess' => $canManageAccess,
            'category' => $page->category_uid === null ? null : Category::query()->find($page->category_uid),
            'contentUnavailable' => $content->contentUnavailable,
            'contentEditorDialogId' => $contentEditorAction['dialog_id'],
            'contentEditorLabel' => $contentEditorAction['label'],
            'externalShareInventory' => $inventory,
            'externalShareInventoryView' => $shareView,
            'externalShareMaxExpiryHours' => $externalSharingPolicy->maxExpiryHours,
            'externalShareVersionLabels' => $canManageAccess ? $this->shareVersionLabels($versions) : [],
            'externalSharingUnavailableReason' => $sharingUnavailableReason,
            // The pickers only render inside the canEdit metadata form; skip their
            // queries entirely for viewers who cannot edit.
            'metadataCategories' => $canEdit ? $this->metadataOptions->categoriesFor([$page->workspace_uid]) : [],
            'metadataOwners' => $this->metadataOwnerOptions($actor, $page, $canEdit),
            'metadataParentPages' => $canEdit ? $this->metadataOptions->parentPagesFor($actor, $page) : [],
            'metadataTagNames' => implode(', ', array_map(
                static fn (Tag $tag): string => $tag->name,
                $tags,
            )),
            'page' => $page,
            'pageActivity' => $this->pageActivity->forPage($page),
            'pageHierarchy' => $this->pageHierarchy->forPage($actor, $page),
            'pageMoveTargets' => $pageMoveTargets,
            'pageAccessGrants' => $canManageAccess ? $this->accessOptions->grantsFor($page) : [],
            'pageAccessWorkspaceTargets' => $canManageAccess ? $this->accessOptions->workspaceTargetsFor($actor) : [],
            'pagePresenceActorName' => $actor->name,
            'pagePresenceActorUid' => $actor->uid,
            'pagePresenceEnabled' => $this->realtimeConfiguration->enabled(),
            'pdfArtifactsEnabled' => $pdfEnabled,
            'pdfExtractionStatus' => $this->pdfExtractionStatus($page, $content->version),
            'xlsxArtifactsEnabled' => $xlsxEnabled,
            'xlsxFacts' => $this->xlsxFacts($page, $content->version),
            'docxArtifactsEnabled' => $docxEnabled,
            'docxFacts' => $this->docxFacts($page, $content->version),
            'pageProvenance' => $content->version instanceof PageVersion
                ? $this->provenance->forVersion($content->version)
                : null,
            'renderedEditorMarkdown' => $content->renderedEditorMarkdown,
            'renderedMarkdown' => $content->renderedMarkdown,
            'sourcePreview' => $content->sourcePreview,
            'editorLineEnding' => $this->editorLineEnding($content->sourcePreview),
            'tags' => $tags,
            'version' => $content->version,
            'versions' => $versions,
            'workspace' => Workspace::query()->find($page->workspace_uid),
        ];
    }

    // Textareas and CodeMirror expose LF. Keep a uniform source convention
    // separately so an ordinary edit does not silently rewrite every line.
    private function editorLineEnding(?string $source): string
    {
        if ($source === null || !str_contains($source, "\r")) {
            return 'lf';
        }

        if (!str_contains($source, "\n")) {
            return 'cr';
        }

        $pairs = substr_count($source, "\r\n");

        return $pairs === substr_count($source, "\r") && $pairs === substr_count($source, "\n") ? 'crlf' : 'lf';
    }

    /**
     * @param list<PageVersion> $versions
     * @return array<string, string>
     */
    private function shareVersionLabels(array $versions): array
    {
        $labels = ['' => 'Follows latest version'];
        foreach ($versions as $version) {
            $labels[$version->uid] = 'Pinned to version ' . $version->version_number;
        }

        return $labels;
    }

    /**
     * The owner picker only renders inside the canEdit metadata form. Reassigning
     * ownership needs page-admin authority, so a non-admin editor sees only the
     * current owner: exposing the workspace's Editor/Admin roster would disclose
     * membership to a page-only editor who is not a workspace member.
     *
     * @return list<User>
     */
    private function metadataOwnerOptions(User $actor, Page $page, bool $canEdit): array
    {
        if (!$canEdit) {
            return [];
        }

        if ($this->access->canTransferOwnership($actor, $page)) {
            return $this->metadataOptions->eligibleOwnersFor([$page->workspace_uid]);
        }

        return $this->metadataOptions->currentOwnerOptionFor($page);
    }

    /**
     * @return list<PageVersion>
     */
    private function versionsFor(Page $page): array
    {
        // Project only the columns the history dialog renders. source_text/extracted_text
        // hold up to MAX_EXTRACTED_TEXT_SEARCH_CHARACTERS per version and are never shown
        // here; hydrating them for every version would bloat every page-show request.
        return array_values(PageVersion::query()
            ->select([
                'uid',
                'page_uid',
                'version_number',
                'content_hash',
                'byte_size',
                'scan_status',
                'change_summary',
                'created_by_user_uid',
                'created_at',
            ])
            ->with('creator')
            ->where('page_uid', $page->uid)
            ->orderByDesc('version_number')
            ->get()
            ->all());
    }

    private function pdfExtractionStatus(Page $page, ?PageVersion $version): ?PdfExtractionStatusView
    {
        if ($page->type !== PageType::Pdf || !($version instanceof PageVersion)) {
            return null;
        }

        $facts = PdfVersionFact::query()->whereKey($version->uid)->first();

        return $facts instanceof PdfVersionFact
            ? PdfExtractionStatusView::fromState($facts->extraction_state)
            : null;
    }

    /**
     * @return array{dialog_id: string, label: string}
     */
    private function contentEditorAction(PageType $type): array
    {
        return match ($type) {
            PageType::HtmlArtifact => [
                'dialog_id' => 'html-source-editor',
                'label' => 'Edit HTML source',
            ],
            PageType::Image => [
                'dialog_id' => 'image-version-dialog',
                'label' => 'Replace image',
            ],
            PageType::Pdf => [
                'dialog_id' => 'pdf-version-dialog',
                'label' => 'Replace PDF',
            ],
            PageType::Xlsx => [
                'dialog_id' => 'xlsx-version-dialog',
                'label' => 'Replace workbook',
            ],
            PageType::Docx => [
                'dialog_id' => 'docx-version-dialog',
                'label' => 'Replace Word document',
            ],
            PageType::Markdown => [
                'dialog_id' => 'page-content-dialog',
                'label' => 'Edit Markdown',
            ],
        };
    }

    private function xlsxFacts(Page $page, ?PageVersion $version): ?XlsxVersionFact
    {
        if ($page->type !== PageType::Xlsx || !($version instanceof PageVersion)) {
            return null;
        }

        $facts = XlsxVersionFact::query()->whereKey($version->uid)->first();

        return $facts instanceof XlsxVersionFact ? $facts : null;
    }

    private function docxFacts(Page $page, ?PageVersion $version): ?DocxVersionFact
    {
        if ($page->type !== PageType::Docx || !($version instanceof PageVersion)) {
            return null;
        }

        $facts = DocxVersionFact::query()->whereKey($version->uid)->first();

        return $facts instanceof DocxVersionFact ? $facts : null;
    }
}
