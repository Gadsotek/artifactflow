<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpWirePayload;
use App\Application\Provenance\VersionGrounding;
use App\Domain\PageCatalog\PageHubScope;

final readonly class McpPageView implements McpWirePayload
{
    /**
     * @param list<McpUntrustedText> $tags
     */
    public function __construct(
        public string $uid,
        public McpUntrustedText $title,
        public ?McpUntrustedText $description,
        public string $type,
        public string $status,
        public int $metadataRevision,
        public array $tags,
        public ?string $updatedAt,
        public ?string $documentDate = null,
        public ?McpWorkspacePath $workspace = null,
        public ?string $categoryUid = null,
        public ?McpUntrustedText $categoryName = null,
        private ?McpRelationDetails $relations = null,
        private ?VersionGrounding $grounding = null,
        private ?PageHubScope $hubScope = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        $payload = [
            'uid' => $this->uid,
            'title' => $this->title->toWire(),
        ];

        if ($this->description !== null) {
            $payload['description'] = $this->description->toWire();
        }

        $payload['type'] = $this->type;
        $payload['status'] = $this->status;
        $payload['metadata_revision'] = $this->metadataRevision;
        $payload['tags'] = array_map(
            static fn (McpUntrustedText $tag): array => $tag->toWire(),
            $this->tags,
        );
        $payload['updated_at'] = $this->updatedAt;

        if ($this->documentDate !== null) {
            $payload['document_date'] = $this->documentDate;
        }

        if ($this->workspace !== null) {
            $payload += $this->workspace->toWire();
        }

        if ($this->categoryName !== null) {
            $payload['category_uid'] = $this->categoryUid;
            $payload['category'] = $this->categoryName->toWire();
        }
        if ($this->relations !== null) {
            $payload += $this->relations->toWire();
            $payload['grounding'] = $this->grounding?->summary();
            $payload['is_hub'] = $this->hubScope !== null;
            if ($this->hubScope !== null) {
                $payload['hub_scope'] = $this->hubScope->value;
            }
        }

        return $payload;
    }
}
