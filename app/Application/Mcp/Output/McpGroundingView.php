<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpWirePayload;
use App\Application\Provenance\VersionGrounding;

final readonly class McpGroundingView implements McpWirePayload
{
    public function __construct(private VersionGrounding $grounding)
    {
    }

    /** @return list<string> */
    public static function declaredFields(string $prefix): array
    {
        return [$prefix . '.based_on[].ref', $prefix . '.based_on[].version'];
    }

    /** @return array<string, mixed> */
    public function toWire(): array
    {
        return [
            'based_on' => array_map(static function (array $source): array {
                $wire = $source;
                foreach (['ref', 'version'] as $field) {
                    if (isset($source[$field])) {
                        $wire[$field] = (new McpUntrustedText($source[$field]))->toWire();
                    }
                }

                return $wire;
            }, $this->grounding->sources),
            'verified_at' => $this->grounding->verifiedAt?->toDateString(),
        ];
    }
}
