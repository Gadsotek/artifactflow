<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Domain\PageCatalog\PageStatus;
use App\Models\PageVersion;

final readonly class PageContentUpdateOutcome
{
    public function __construct(
        public PageVersion $version,
        public PageStatus $status,
        public bool $statusChanged,
        public bool $contentUnchanged,
    ) {
    }
}
