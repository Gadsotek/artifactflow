<?php

declare(strict_types=1);

namespace App\Application\Mcp;

final readonly class McpPayloadEncoder
{
    public const int JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    /**
     * @return array<string, mixed>
     */
    public function encode(McpWirePayload $payload): array
    {
        return $payload->toWire();
    }
}
