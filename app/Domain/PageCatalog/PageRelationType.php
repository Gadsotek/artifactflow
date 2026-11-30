<?php

declare(strict_types=1);

namespace App\Domain\PageCatalog;

enum PageRelationType: string
{
    case Supersedes = 'supersedes';
    case Complements = 'complements';
    case ConflictsWith = 'conflicts_with';
    case DerivedFrom = 'derived_from';

    public function label(): string
    {
        return match ($this) {
            self::Supersedes => 'Replaces',
            self::Complements => 'Complements',
            self::ConflictsWith => 'Conflicts with',
            self::DerivedFrom => 'Is derived from',
        };
    }

    public function inverseLabel(): string
    {
        return match ($this) {
            self::Supersedes => 'Is replaced by',
            self::Complements => 'Is complemented by',
            self::ConflictsWith => 'Conflicts with',
            self::DerivedFrom => 'Is a source for',
        };
    }
}
