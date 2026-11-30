<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Application\PageCatalog\XlsxArtifactLimits;
use App\Application\PageCatalog\XlsxProcessorConfiguration;
use App\Domain\DomainRuleViolation;

/** Strict canonical-Base64 adapter. It accepts neither URLs nor data URLs. */
final readonly class McpXlsxUpload
{
    public function __construct(
        private XlsxProcessorConfiguration $configuration,
        private XlsxArtifactLimits $limits,
    ) {
    }

    public function decode(string $encoded): string
    {
        if (!$this->configuration->enabled()) {
            throw new DomainRuleViolation('XLSX artifacts are disabled for this installation.');
        }

        return McpBase64Upload::decode($encoded, 'xlsx_base64', $this->limits->maxUploadBytes());
    }
}
