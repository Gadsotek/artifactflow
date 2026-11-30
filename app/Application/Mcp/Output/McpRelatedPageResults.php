<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpPayloadEncoder;
use App\Application\Mcp\McpUntrustedFormat;
use App\Application\Mcp\McpWirePayload;

final readonly class McpRelatedPageResults implements McpWirePayload
{
    public const array DECLARED_FIELDS = [
        'related_pages[].title', 'related_pages[].category', 'related_pages[].excerpt', 'related_pages[].workspace_path[]',
        'related_pages[].superseded_by.title',
    ];
    private const int MAX_BYTES = 3_000;

    /** @param list<array<string, mixed>> $matches */
    public function __construct(
        private array $matches,
        private ?string $sameDocumentUid,
        private McpUntrustedFormat $format,
    ) {
    }

    /** @return array<string, mixed> */
    public function boundedFields(bool $promptForRelation = false): array
    {
        $payload = ['related_pages' => []];
        foreach ($this->matches as $match) {
            $current = $payload;
            $current['related_pages'][] = $match;
            if ($this->sameDocumentUid === $match['uid']) {
                $current['same_document_candidate_uid'] = $this->sameDocumentUid;
                $current['related_pages_hint'] = 'Consider updating the matching document.';
            }
            if ($promptForRelation) {
                $current['relations_missing'] = true;
            }
            $wire = McpDeclaredText::format($current, $this->format, self::DECLARED_FIELDS);
            if (strlen(json_encode($wire, McpPayloadEncoder::JSON_FLAGS)) > self::MAX_BYTES) {
                break;
            }
            $payload = $current;
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    public function toWire(): array
    {
        return McpDeclaredText::format($this->boundedFields(), $this->format, self::DECLARED_FIELDS);
    }
}
