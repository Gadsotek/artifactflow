<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpWirePayload;

use App\Application\Provenance\VersionGrounding;
use App\Domain\PageCatalog\PageHubScope;

final readonly class McpSearchResultView implements McpWirePayload
{
    /**
     * @param list<McpUntrustedText> $tags
     */
    public function __construct(
        public string $uid,
        public McpUntrustedText $title,
        public string $type,
        public string $status,
        public ?string $currentVersionUid,
        public int $metadataRevision,
        public array $tags,
        public McpHierarchyView $hierarchy,
        public ?string $updatedAt,
        public ?McpUntrustedText $snippet,
        public ?McpXlsxFactsView $xlsx = null,
        public ?McpDocxFactsView $docx = null,
        public ?string $documentDate = null,
        public ?McpWorkspacePath $workspace = null,
        public ?McpUntrustedText $categoryName = null,
        public ?string $categoryUid = null,
        public ?McpUntrustedText $description = null,
        private ?McpRelationDetails $relations = null,
        private ?VersionGrounding $grounding = null,
        private ?PageHubScope $hubScope = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(
        bool $includeDetails = true,
        bool $compact = false,
        bool $includeRevisions = true,
        bool $omitEmptyHierarchy = false,
    ): array {
        if ($compact) {
            $payload = ['uid' => $this->uid, 'title' => $this->title->toWire(false)];
            $payload += $includeDetails ? ['tags' => $this->tagValues()] : ['details_omitted' => true];
            if ($this->documentDate !== null) {
                $payload['document_date'] = $this->documentDate;
            }

            return $payload;
        }

        $payload = [
            'uid' => $this->uid,
            'title' => $this->title->toWire(false),
            'type' => $this->type,
            'status' => $this->status,
        ];
        if ($includeRevisions) {
            $payload['current_version_uid'] = $this->currentVersionUid;
            $payload['metadata_revision'] = $this->metadataRevision;
        }
        $payload['updated_at'] = $this->updatedAt;
        if ($this->hubScope !== null) {
            $payload['is_hub'] = true;
            $payload['hub_scope'] = $this->hubScope->value;
        }
        if ($includeDetails && $this->relations !== null) {
            $payload += $this->relations->toWire(includeNotice: false);
            $payload['grounding'] = $this->grounding?->summary();
        }
        $payload += $this->relations?->pendingWire() ?? [];

        if ($includeDetails) {
            $payload['tags'] = $this->tagValues();
            if (!$omitEmptyHierarchy || !$this->hierarchy->isEmpty()) {
                $payload['hierarchy'] = $this->hierarchy->toWire(false);
            }
            if ($this->categoryName !== null) {
                $payload['category'] = $this->categoryName->toWire(false);
                $payload['category_uid'] = $this->categoryUid;
            }
            if ($this->description !== null) {
                $payload['description'] = $this->description->toWire(false);
            }
        } else {
            $payload['details_omitted'] = true;
        }

        if ($this->documentDate !== null) {
            $payload['document_date'] = $this->documentDate;
        }

        if ($this->workspace !== null) {
            $payload += $this->workspace->toWire(includeNotice: false);
        }

        if ($this->snippet !== null) {
            $payload['snippet'] = $this->snippet->toWire(false);
        }

        if ($this->xlsx !== null) {
            $payload['xlsx'] = $this->xlsx->toWire();
        }

        if ($this->docx !== null) {
            $payload['docx'] = $this->docx->toWire();
        }

        return $payload;
    }

    /** @return list<array<string, string>> */
    private function tagValues(): array
    {
        return array_map(static fn (McpUntrustedText $tag): array => $tag->toWire(false), $this->tags);
    }
}
