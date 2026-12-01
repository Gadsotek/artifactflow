<?php

declare(strict_types=1);

namespace App\Application\Provenance;

use App\Models\PageVersion;
use Carbon\CarbonImmutable;

/** @phpstan-type Source array{kind: string, ref?: string, version?: string, date?: string} */
final readonly class VersionGrounding
{
    public const array KINDS = ['code', 'spec', 'production_data', 'ticket', 'conversation', 'document', 'artifact', 'model_knowledge'];

    /** @param list<Source> $sources */
    public function __construct(public array $sources, public ?CarbonImmutable $verifiedAt)
    {
    }

    public static function forVersion(?PageVersion $version): ?self
    {
        if ($version === null || $version->grounding_sources === null || $version->grounding_sources === []) {
            return null;
        }

        return new self($version->grounding_sources, $version->grounding_verified_at);
    }

    /** @return array{kinds: list<string>, verified_at: string|null} */
    public function summary(): array
    {
        return [
            'kinds' => array_values(array_unique(array_column($this->sources, 'kind'))),
            'verified_at' => $this->verifiedAt?->toDateString(),
        ];
    }
}
