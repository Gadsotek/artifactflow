<?php

declare(strict_types=1);

namespace App\Domain\PageCatalog;

enum PageRelationState: string
{
    case Proposed = 'proposed';
    case Confirmed = 'confirmed';
}
