<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Models\Page;

final readonly class RelatedPageMatch
{
    /** @param list<string> $reasons */
    public function __construct(
        public Page $page,
        public int $score,
        public array $reasons,
        public ?string $excerpt,
    ) {
    }
}
