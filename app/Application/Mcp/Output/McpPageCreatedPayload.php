<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpUntrustedFormat;
use App\Application\Mcp\McpWirePayload;
use App\Models\PageRelation;

final readonly class McpPageCreatedPayload implements McpWirePayload
{
    /**
     * @param list<string> $warnings
     * @param list<PageRelation> $relations
     */
    public function __construct(
        public McpPageView $page,
        public ?string $currentVersionUid,
        public McpStoredProvenanceReceipt $storedProvenance,
        public ?McpPdfFactsView $pdf = null,
        public ?McpXlsxFactsView $xlsx = null,
        public ?McpDocxFactsView $docx = null,
        public array $warnings = [],
        private McpUntrustedFormat $format = McpUntrustedFormat::Wrapped,
        private ?McpRelatedPageResults $related = null,
        private array $relations = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        $payload = $this->page->toWire();
        $payload['current_version_uid'] = $this->currentVersionUid;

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
        if ($this->warnings !== []) {
            $payload['warnings'] = $this->warnings;
        }

        if ($this->format === McpUntrustedFormat::Declared && $this->page->categoryUid === null) {
            $payload['category'] = null;
        }
        if ($this->relations !== []) {
            $payload['relations'] = array_map(static fn (PageRelation $relation): array => [
                'uid' => $relation->uid,
                'page_uid' => $relation->target_page_uid,
                'type' => $relation->type->value,
                'state' => $relation->state->value,
                'note' => $relation->note === null ? null : (new McpUntrustedText($relation->note))->toWire(),
            ], $this->relations);
        }
        $payload += $this->related?->boundedFields(promptForRelation: $this->relations === []) ?? [];

        return McpDeclaredText::format($payload, $this->format, [
            'title', 'description', 'tags[]', 'category', 'relations[].note', ...McpStoredProvenanceReceipt::declaredFields(),
            ...McpRelatedPageResults::DECLARED_FIELDS,
        ]);
    }
}
