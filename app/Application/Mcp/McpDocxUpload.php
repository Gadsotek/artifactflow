<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Application\PageCatalog\DocxArtifactLimits;
use App\Application\PageCatalog\DocxProcessorConfiguration;
use App\Application\PageCatalog\PdfProcessorConfiguration;
use App\Domain\DomainRuleViolation;

final readonly class McpDocxUpload
{
    public function __construct(
        private DocxProcessorConfiguration $configuration,
        private PdfProcessorConfiguration $pdfConfiguration,
        private DocxArtifactLimits $limits,
    ) {
    }

    public function decode(string $encoded): string
    {
        if (!$this->configuration->enabled() || !$this->pdfConfiguration->enabled()) {
            throw new DomainRuleViolation('Word document artifacts are disabled for this installation.');
        }
        return McpBase64Upload::decode($encoded, 'docx_base64', $this->limits->maxUploadBytes());
    }
}
