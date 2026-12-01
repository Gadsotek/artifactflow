<?php

declare(strict_types=1);

namespace App\Application\PassageRetrieval;

use App\Application\PageCatalog\DocxProcessorConfiguration;
use App\Application\PageCatalog\PdfProcessorConfiguration;
use App\Domain\PageCatalog\PageType;

final readonly class PassageSources
{
    public const array AUTHORED = [PageType::Markdown, PageType::HtmlArtifact];
    public const array DOCUMENTS = [PageType::Pdf, PageType::Docx];
    public const array SUPPORTED = [...self::AUTHORED, ...self::DOCUMENTS];

    // Document passages refer to the extraction, which can change on
    // reprocessing even when the original and version UID do not change.
    public const string CURRENT_HASH_MATCH = <<<'SQL'
        passage_sets.source_hash = CASE WHEN pages.type IN ('pdf', 'docx')
             THEN encode(sha256(convert_to(v.extracted_text, 'UTF8')), 'hex')
             ELSE v.content_hash END
        SQL;

    public function __construct(
        private PdfProcessorConfiguration $pdf,
        private DocxProcessorConfiguration $docx,
    ) {
    }

    /** @return list<PageType> */
    public function enabledTypes(): array
    {
        if (!$this->pdf->enabled()) {
            return self::AUTHORED;
        }

        return $this->docx->enabled() ? self::SUPPORTED : [...self::AUTHORED, PageType::Pdf];
    }
}
