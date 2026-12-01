<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

enum PageSearchMatchMode: string
{
    case Primary = 'primary';
    case Alias = 'alias';
    case Any = 'any';
}
