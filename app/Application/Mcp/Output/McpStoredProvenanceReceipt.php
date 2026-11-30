<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpWirePayload;
use App\Application\Provenance\VersionGrounding;

final readonly class McpStoredProvenanceReceipt implements McpWirePayload
{
    /** @return list<string> */
    public static function declaredFields(): array
    {
        return [
            ...McpProducerView::declaredFields('stored_provenance.direct_version_producers[]'),
            ...McpGroundingView::declaredFields('stored_provenance'),
        ];
    }

    /**
     * @param list<McpProducerView> $directVersionProducers
     */
    public function __construct(
        public bool $supplied,
        public string $completeness,
        public array $directVersionProducers,
        private ?VersionGrounding $grounding = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        $payload = [
            'supplied' => $this->supplied,
            'completeness' => $this->completeness,
            'direct_version_producers' => array_map(
                static fn (McpProducerView $producer): array => $producer->toWire(),
                $this->directVersionProducers,
            ),
        ];
        if ($this->grounding !== null) {
            $payload += (new McpGroundingView($this->grounding))->toWire();
        }

        return $payload;
    }
}
