<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Application\PageCatalog\PdfArtifactLimits;
use App\Application\PageCatalog\PdfProcessorConfiguration;
use App\Domain\DomainRuleViolation;

/**
 * Strict JSON/Base64 adapter for PDF originals. It accepts no URL form and
 * never logs or reflects submitted encoded or decoded document data.
 */
final readonly class McpPdfUpload
{
    public function __construct(
        private PdfProcessorConfiguration $configuration,
        private PdfArtifactLimits $limits,
    ) {
    }

    public function decode(string $encoded): string
    {
        if (!$this->configuration->enabled()) {
            throw new DomainRuleViolation('PDF artifacts are disabled for this installation.');
        }

        return McpBase64Upload::decode($encoded, 'pdf_base64', $this->limits->maxUploadBytes());
    }
}
