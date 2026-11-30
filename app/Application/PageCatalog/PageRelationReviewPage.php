<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Application\Provenance\VersionGrounding;
use App\Models\Page;
use App\Models\PageRelation;

/**
 * @phpstan-type ReviewItem array{relation: PageRelation, source: Page, target: Page, sourceGrounding: ?VersionGrounding, targetGrounding: ?VersionGrounding, snapshot: string}
 */
final readonly class PageRelationReviewPage
{
    /** @param list<ReviewItem> $items */
    public function __construct(
        public array $items,
        public ?string $before,
        public ?string $after,
    ) {
    }
}
