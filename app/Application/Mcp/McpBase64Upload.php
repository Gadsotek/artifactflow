<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Domain\DomainRuleViolation;

final class McpBase64Upload
{
    public static function maximumEncodedBytes(int $maximumBytes): int
    {
        return 4 * intdiv($maximumBytes + 2, 3);
    }

    public static function decode(string $encoded, string $field, int $maximumBytes): string
    {
        $encodedBytes = strlen($encoded);
        $maximumEncodedBytes = self::maximumEncodedBytes($maximumBytes);
        if ($encodedBytes > $maximumEncodedBytes) {
            throw new DomainRuleViolation(sprintf(
                'Argument [%s] received %d Base64 characters. The %d-byte upload limit allows at most %d Base64 characters.',
                $field,
                $encodedBytes,
                $maximumBytes,
                $maximumEncodedBytes,
            ));
        }

        $decoded = base64_decode($encoded, true);
        if (!is_string($decoded) || $decoded === '' || base64_encode($decoded) !== $encoded) {
            throw new DomainRuleViolation(sprintf('Argument [%s] must be canonical Base64.', $field));
        }

        $receivedBytes = strlen($decoded);
        if ($receivedBytes > $maximumBytes) {
            throw new DomainRuleViolation(sprintf(
                'Argument [%s] received %d decoded bytes, exceeding the %d-byte upload limit.',
                $field,
                $receivedBytes,
                $maximumBytes,
            ));
        }

        return $decoded;
    }
}
