<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Models\Page;
use App\Models\PageRelation;
use App\Models\PageVersion;

final readonly class CreatedPage
{
    /** @param list<PageRelation> $relations */
    public function __construct(public Page $page, public PageVersion $version, public array $relations)
    {
    }
}
