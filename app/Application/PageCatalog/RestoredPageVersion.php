<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Domain\PageCatalog\PageStatus;
use App\Models\PageVersion;

final readonly class RestoredPageVersion
{
    public function __construct(
        public PageVersion $restoredVersion,
        public PageVersion $restoredFromVersion,
        public PageStatus $status,
    ) {
    }
}
