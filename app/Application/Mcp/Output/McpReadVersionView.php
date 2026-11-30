<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

final readonly class McpReadVersionView
{
    public function __construct(
        public string $uid,
        public int $number,
        public ?McpUntrustedText $changeSummary,
    ) {
    }
}
