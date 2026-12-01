<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Domain\PageCatalog\PageRelationType;

final readonly class PageRelationDeclaration
{
    public function __construct(public PageRelationType $type, public string $targetUid, public ?string $note)
    {
    }
}
