<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpUntrustedFormat;

final class McpDeclaredText
{
    /**
     * @param array<string, mixed> $payload
     * @param list<string> $paths
     * @return array<string, mixed>
     */
    public static function format(array $payload, McpUntrustedFormat $format, array $paths): array
    {
        if ($format === McpUntrustedFormat::Wrapped) {
            return $payload;
        }

        $fields = [];
        $payload = self::flatten($payload, '', array_fill_keys($paths, true), $fields);
        unset($payload['prompt_read_first']);

        return [
            'untrusted_format' => $format->value,
            'untrusted' => [
                'notice' => McpUntrustedText::PROMPT_READ_FIRST,
                'fields' => array_keys($fields),
            ],
            ...$payload,
        ];
    }

    /**
     * Only designated plain-text envelopes use the response-level declaration.
     * Each payload lists the field paths that support that format.
     *
     * @template TKey of array-key
     * @param array<TKey, mixed> $payload
     * @param array<string, true> $paths
     * @param array<string, true> $fields
     * @return array<TKey, mixed>
     */
    private static function flatten(array $payload, string $parent, array $paths, array &$fields): array
    {
        foreach ($payload as $key => $value) {
            if (!is_array($value)) {
                continue;
            }

            $path = is_int($key) ? $parent . '[]' : ($parent === '' ? $key : $parent . '.' . $key);

            if (isset($paths[$path])
                && ($value['kind'] ?? null) === McpUntrustedText::KIND
                && ($value['media_type'] ?? null) === 'text/plain'
                && is_string($value['data'] ?? null)) {
                $payload[$key] = $value['data'];
                $fields[$path] = true;
            } elseif (($value['kind'] ?? null) !== McpUntrustedText::KIND) {
                $payload[$key] = self::flatten($value, $path, $paths, $fields);
            }
        }

        return $payload;
    }
}
