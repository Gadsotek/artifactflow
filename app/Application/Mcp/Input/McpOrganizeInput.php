<?php

declare(strict_types=1);

namespace App\Application\Mcp\Input;

use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpUntrustedFormat;
use App\Domain\DomainRuleViolation;
use App\Domain\PageCatalog\PageHubScope;
use App\Domain\PageCatalog\PageStatus;
use Carbon\CarbonImmutable;

final readonly class McpOrganizeInput
{
    /**
     * @param list<string> $tags
     */
    private function __construct(
        public string $pageUid,
        public int $expectedMetadataRevision,
        public bool $titleProvided,
        public ?string $title,
        public bool $parentPageUidProvided,
        public ?string $parentPageUid,
        public bool $categoryUidProvided,
        public ?string $categoryUid,
        public bool $tagsProvided,
        public array $tags,
        public bool $documentDateProvided,
        public ?CarbonImmutable $documentDate,
        public ?PageStatus $status,
        public McpUntrustedFormat $untrustedFormat,
        /** @var list<\App\Application\PageCatalog\PageRelationDeclaration> */
        public array $relations,
        public ?bool $isHub,
        public ?PageHubScope $hubScope,
    ) {
    }

    public static function fromArguments(McpToolArguments $arguments): self
    {
        $titleProvided = $arguments->has('title');
        $tagsProvided = $arguments->has('tags');
        $status = $arguments->pageStatus('status');
        if ($arguments->has('status') && ($status === null || $status === PageStatus::Archived)) {
            throw new DomainRuleViolation('Argument [status] must be draft, approved, or deprecated.');
        }
        $isHub = $arguments->has('is_hub') ? $arguments->bool('is_hub', false) : null;
        $hubScope = $arguments->has('hub_scope') ? PageHubScope::tryFrom($arguments->requiredRawString('hub_scope')) : null;
        if ($arguments->has('hub_scope') && ($isHub !== true || $hubScope === null)) {
            throw new DomainRuleViolation('Argument [hub_scope] must be workspace or category and requires is_hub: true.');
        }

        return new self(
            pageUid: $arguments->requiredString('page_uid'),
            expectedMetadataRevision: $arguments->requiredNonNegativeInt('expected_metadata_revision'),
            titleProvided: $titleProvided,
            title: $titleProvided ? $arguments->requiredString('title') : null,
            parentPageUidProvided: $arguments->has('parent_page_uid'),
            parentPageUid: $arguments->nullableString('parent_page_uid'),
            categoryUidProvided: $arguments->has('category_uid'),
            categoryUid: $arguments->nullableString('category_uid'),
            tagsProvided: $tagsProvided,
            tags: $tagsProvided ? $arguments->stringList('tags') : [],
            documentDateProvided: $arguments->has('document_date'),
            documentDate: $arguments->documentDate(nullable: true),
            status: $status,
            untrustedFormat: McpUntrustedFormat::fromArguments($arguments),
            relations: McpRelationDeclarations::fromArguments($arguments),
            isHub: $isHub,
            hubScope: $hubScope,
        );
    }

    public function hasMutation(): bool
    {
        return $this->titleProvided
            || $this->parentPageUidProvided
            || $this->categoryUidProvided
            || $this->tagsProvided
            || $this->documentDateProvided
            || $this->relations !== []
            || $this->isHub !== null
            || $this->status !== null;
    }
}
