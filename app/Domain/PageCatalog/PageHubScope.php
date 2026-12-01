<?php

declare(strict_types=1);

namespace App\Domain\PageCatalog;

enum PageHubScope: string
{
    case Workspace = 'workspace';
    case Category = 'category';
}
