<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpUntrustedFormat;
use App\Application\Mcp\McpWirePayload;

final readonly class McpReadPayload implements McpWirePayload
{
    public function __construct(
        public McpPageView $page,
        public string $currentVersionUid,
        public ?McpUntrustedText $currentVersionChangeSummary,
        public McpHierarchyView $hierarchy,
        public ?McpProvenanceView $provenance = null,
        public McpUntrustedText|McpUntrustedImage|null $content = null,
        public ?McpUntrustedText $extractedText = null,
        public ?McpImageSearchabilityView $imageSearchability = null,
        public ?McpPdfFactsView $pdf = null,
        public ?McpXlsxFactsView $xlsx = null,
        public ?McpXlsxSelectionView $xlsxSelection = null,
        public ?McpDocxFactsView $docx = null,
        private McpUntrustedFormat $format = McpUntrustedFormat::Wrapped,
        public ?McpXlsxOverview $xlsxOverview = null,
        public ?McpReadVersionView $selectedVersion = null,
        public bool $descriptionMissing = false,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        $payload = $this->page->toWire();
        $payload['current_version_uid'] = $this->currentVersionUid;
        if ($this->selectedVersion !== null) {
            $payload['version_uid'] = $this->selectedVersion->uid;
            $payload['version_number'] = $this->selectedVersion->number;
            if ($this->selectedVersion->changeSummary !== null) {
                $payload['version_change_summary'] = $this->selectedVersion->changeSummary->toWire();
            }
        }
        if ($this->descriptionMissing) {
            $payload['description_missing'] = true;
        }

        if ($this->currentVersionChangeSummary !== null) {
            $payload['current_version_change_summary'] = $this->currentVersionChangeSummary->toWire();
        }

        $payload['hierarchy'] = $this->hierarchy->toWire();

        if ($this->provenance !== null) {
            $payload['provenance'] = $this->provenance->toWire();
        }

        if ($this->content !== null) {
            $payload['content'] = $this->content->toWire();
        }

        if ($this->extractedText !== null) {
            $payload['extracted_text'] = $this->extractedText->toWire();
        }

        if ($this->imageSearchability !== null) {
            $payload['image_searchability'] = $this->imageSearchability->toWire();
        }

        if ($this->pdf !== null) {
            $payload['pdf'] = $this->pdf->toWire();
        }

        if ($this->xlsx !== null) {
            $payload['xlsx'] = $this->xlsx->toWire() + ($this->xlsxOverview === null ? [] : ['sheets' => $this->xlsxOverview->sheets]);
        }

        if ($this->xlsxSelection !== null) {
            $payload['xlsx_selection'] = $this->xlsxSelection->toWire();
        }

        if ($this->docx !== null) {
            $payload['docx'] = $this->docx->toWire();
        }

        return McpDeclaredText::format($payload, $this->format, [
            'title', 'description', 'tags[]', 'category', 'current_version_change_summary', 'workspace_path[]',
            'superseded_by.title', 'relations[].title', 'relations[].note',
            ...McpGroundingView::declaredFields('provenance'),
            ...McpProducerView::declaredFields('provenance.producers[]'),
            'provenance.version_ingest.actor_name', 'provenance.version_ingest.mcp_reported_client_name',
            'provenance.version_ingest.mcp_reported_client_version',
            'relations_by_type.supersedes[].title', 'relations_by_type.supersedes[].note',
            'relations_by_type.complements[].title', 'relations_by_type.complements[].note',
            'relations_by_type.conflicts_with[].title', 'relations_by_type.conflicts_with[].note',
            'relations_by_type.derived_from[].title', 'relations_by_type.derived_from[].note',
            'hierarchy.parent.title', 'hierarchy.ancestors[].title', 'extracted_text', 'xlsx.sheets[].name', 'version_change_summary',
        ]);
    }
}
