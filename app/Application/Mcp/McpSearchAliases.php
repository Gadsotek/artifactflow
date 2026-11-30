<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Domain\DomainRuleViolation;

final class McpSearchAliases
{
    public const int MAX_ALIASES = 6;
    public const int MAX_ALIAS_LENGTH = 64;

    /** @param list<string> $aliases */
    public static function validate(array $aliases): void
    {
        foreach ($aliases as $alias) {
            if (!self::isPhrase($alias)) {
                throw new DomainRuleViolation('Each query alias must be a plain phrase of up to 64 characters.');
            }
        }
    }

    /** @param list<string> $supplied */
    public static function fallbackQuery(?string $query, array $supplied): ?string
    {
        if ($query === null || preg_match('/"|(?:^|\s)-|\bor\b/iu', $query) !== 0) {
            return null;
        }
        $key = mb_strtolower($query);
        $config = config('pages.search_query_aliases');
        $glossary = is_string($config) && strlen($config) <= 32_768 ? json_decode($config, true, 8) : null;
        $configured = is_array($glossary) ? ($glossary[$key] ?? []) : [];
        $configured = is_array($configured) ? array_slice($configured, 0, self::MAX_ALIASES) : [$configured];
        $phrases = [];
        if (preg_match('/\A([a-z]{2,12})([0-9]{2,12})\z/D', $key, $identifier) === 1) {
            $dashed = $identifier[1] . '-' . $identifier[2];
            $phrases[$dashed] = '"' . $dashed . '"';
        }
        foreach ([...$supplied, ...$configured] as $alias) {
            if (count($phrases) >= self::MAX_ALIASES) {
                break;
            }
            if (!is_string($alias) || !self::isPhrase($alias)) {
                continue;
            }
            $alias = mb_strtolower($alias);
            if ($key !== $alias) {
                $phrases[$alias] = '"' . $alias . '"';
            }
        }

        return $phrases === [] ? null : implode(' OR ', $phrases);
    }

    private static function isPhrase(string $phrase): bool
    {
        return mb_strlen($phrase) <= self::MAX_ALIAS_LENGTH
            && preg_match('/\A[\p{L}\p{N}][\p{L}\p{N} ._-]*\z/uD', $phrase) === 1;
    }
}
