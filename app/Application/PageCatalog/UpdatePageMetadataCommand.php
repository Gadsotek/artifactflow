<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Domain\PageCatalog\PageHubScope;
use App\Domain\PageCatalog\PageStatus;
use Carbon\CarbonImmutable;

final readonly class UpdatePageMetadataCommand
{
    /**
     * @param list<string> $tagNames
     */
    public function __construct(
        public string $pageUid,
        public int $expectedMetadataRevision,
        public string $title,
        public ?string $description,
        public ?string $categoryUid,
        public ?string $parentPageUid,
        public string $ownerUserUid,
        public array $tagNames,
        public bool $documentDateProvided = false,
        public ?CarbonImmutable $documentDate = null,
        public ?PageStatus $status = null,
        /** @var list<PageRelationDeclaration> */
        public array $relations = [],
        public ?bool $isHub = null,
        public ?PageHubScope $hubScope = null,
    ) {
    }
}
