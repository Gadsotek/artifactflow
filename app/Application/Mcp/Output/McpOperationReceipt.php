<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpWirePayload;

final readonly class McpOperationReceipt implements McpWirePayload
{
    /** @param array<string, bool|int|string|null> $fields */
    public function __construct(private array $fields)
    {
    }

    /** @return array<string, bool|int|string|null> */
    public function toWire(): array
    {
        return $this->fields;
    }
}
