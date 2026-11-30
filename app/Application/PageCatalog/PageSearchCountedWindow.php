<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

final readonly class PageSearchCountedWindow
{
    /** @param list<PageSearchResult> $results */
    public function __construct(
        public array $results,
        public int $totalCount,
        public PageSearchMatchMode $matchMode = PageSearchMatchMode::Primary,
        public ?string $spellingHint = null,
    ) {
    }
}
