<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpUntrustedFormat;
use App\Application\Mcp\McpWirePayload;

final readonly class McpVersionWrittenPayload implements McpWirePayload
{
    /** @param list<string> $warnings */
    public function __construct(
        public string $pageUid,
        public string $versionUid,
        public string $currentVersionUid,
        public McpStoredProvenanceReceipt $storedProvenance,
        public ?McpPdfFactsView $pdf = null,
        public ?McpXlsxFactsView $xlsx = null,
        public ?McpDocxFactsView $docx = null,
        public ?string $status = null,
        public ?bool $statusChanged = null,
        public ?bool $contentUnchanged = null,
        public array $warnings = [],
        private McpUntrustedFormat $format = McpUntrustedFormat::Wrapped,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        $payload = [
            'page_uid' => $this->pageUid,
            'version_uid' => $this->versionUid,
            'current_version_uid' => $this->currentVersionUid,
        ];

        if ($this->pdf !== null) {
            $payload['pdf'] = $this->pdf->toWire();
        }

        if ($this->xlsx !== null) {
            $payload['xlsx'] = $this->xlsx->toWire();
        }

        if ($this->docx !== null) {
            $payload['docx'] = $this->docx->toWire();
        }

        $payload['stored_provenance'] = $this->storedProvenance->toWire();

        if ($this->status !== null) {
            $payload['status'] = $this->status;
            $payload['status_changed'] = $this->statusChanged;
            $payload['content_unchanged'] = $this->contentUnchanged;
        }
        if ($this->warnings !== []) {
            $payload['warnings'] = $this->warnings;
        }

        return McpDeclaredText::format($payload, $this->format, McpStoredProvenanceReceipt::declaredFields());
    }
}
