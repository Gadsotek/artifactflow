<?php

declare(strict_types=1);

namespace App\Application\Mcp\Input;

use App\Application\Mcp\McpProvenanceArguments;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpUntrustedFormat;
use App\Application\Provenance\VersionProvenanceInput;
use App\Domain\PageCatalog\PageStatus;
use App\Domain\PageCatalog\PageType;
use Carbon\CarbonImmutable;

final readonly class McpCreatePageInput
{
    /**
     * @param list<string> $tags
     */
    private function __construct(
        public string $workspaceUid,
        public PageType $type,
        public string $title,
        public string $content,
        public string $changeSummary,
        public ?string $description,
        public PageStatus $status,
        public ?string $categoryUid,
        public ?string $categoryName,
        public ?string $parentPageUid,
        public array $tags,
        public ?string $sourceFilename,
        public ?VersionProvenanceInput $provenance,
        public ?CarbonImmutable $documentDate,
        public McpUntrustedFormat $untrustedFormat,
        public bool $includeRelated,
        /** @var list<\App\Application\PageCatalog\PageRelationDeclaration> */
        public array $relations,
    ) {
    }

    public static function fromArguments(
        McpToolArguments $arguments,
        McpProvenanceArguments $provenance,
    ): self {
        return new self(
            workspaceUid: $arguments->requiredString('workspace_uid'),
            type: $arguments->requiredPageType('type'),
            title: $arguments->requiredString('title'),
            content: $arguments->requiredString('content'),
            changeSummary: $arguments->requiredString('change_summary'),
            description: $arguments->nullableString('description'),
            status: $arguments->pageStatus('status') ?? PageStatus::Draft,
            categoryUid: $arguments->nullableString('category_uid'),
            categoryName: $arguments->nullableString('category_name'),
            parentPageUid: $arguments->nullableString('parent_page_uid'),
            tags: $arguments->stringList('tags'),
            sourceFilename: $arguments->nullableString('source_filename'),
            provenance: $provenance->fromArguments($arguments),
            documentDate: $arguments->documentDate(),
            untrustedFormat: McpUntrustedFormat::fromArguments($arguments),
            includeRelated: $arguments->bool('include_related', true),
            relations: McpRelationDeclarations::fromArguments($arguments),
        );
    }
}
