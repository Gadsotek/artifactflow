<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Domain\DomainRuleViolation;
use App\Domain\PageCatalog\PageStatus;
use App\Domain\PageCatalog\PageType;
use Carbon\CarbonImmutable;

/**
 * Typed, validating accessor over an MCP tool's raw argument object. Keeps the
 * boundary coercion out of the controller so tool workflows read intent, not
 * array plumbing.
 */
final class McpToolArguments
{
    /**
     * @param array<string, mixed> $arguments
     */
    private function __construct(private readonly array $arguments)
    {
    }

    public static function fromValue(mixed $value, string $name): self
    {
        return new self(self::stringKeyed($value, $name));
    }

    /**
     * @return array<string, mixed>
     */
    public static function stringKeyed(mixed $value, string $name): array
    {
        if (!is_array($value)) {
            throw new DomainRuleViolation(sprintf('Argument [%s] must be an object.', $name));
        }

        foreach (array_keys($value) as $key) {
            if (!is_string($key)) {
                throw new DomainRuleViolation(sprintf('Argument [%s] must be an object.', $name));
            }
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->arguments);
    }

    public function requiredUid(string $key): string
    {
        $uid = $this->requiredString($key);
        if (!\Illuminate\Support\Str::isUlid($uid)) {
            throw new DomainRuleViolation(sprintf('Argument [%s] must be a ULID.', $key));
        }

        return strtolower($uid);
    }

    public function cursorOffset(): int
    {
        if (!$this->has('cursor')) {
            return 0;
        }

        $cursor = $this->requiredRawString('cursor');
        $offset = (int) $cursor;
        if ($offset < 1 || (string) $offset !== $cursor) {
            throw new DomainRuleViolation('Argument [cursor] must be a valid next_cursor from the previous response.');
        }

        return $offset;
    }

    /** @param list<string> $supported */
    public function rejectUnknown(array $supported): void
    {
        $unknown = array_values(array_diff(array_keys($this->arguments), $supported));
        if ($unknown !== []) {
            $first = $unknown[0];
            $message = preg_match('/\A[a-z][a-z0-9_]{0,39}\z/D', $first) === 1
                ? sprintf('Argument [%s] is not supported.', $first)
                : 'Arguments contain unsupported fields.';
            throw new DomainRuleViolation($message . (count($supported) <= 6
                ? ' Supported arguments are ' . implode(', ', $supported) . '.'
                : ' Consult the tool input schema.'));
        }
    }

    public function requiredString(string $key): string
    {
        $value = $this->nullableString($key);

        if ($value === null) {
            throw new DomainRuleViolation(sprintf('Argument [%s] is required.', $key));
        }

        return $value;
    }

    public function requiredRawString(string $key): string
    {
        $value = $this->arguments[$key] ?? null;

        if (!is_string($value) || $value === '') {
            throw new DomainRuleViolation(sprintf('Argument [%s] is required.', $key));
        }

        return $value;
    }

    public function string(string $key, string $default): string
    {
        return $this->nullableString($key) ?? $default;
    }

    public function nullableString(string $key): ?string
    {
        $value = $this->arguments[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {
            throw new DomainRuleViolation(sprintf('Argument [%s] must be a string.', $key));
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    public function nullableRawString(string $key): ?string
    {
        $value = $this->arguments[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (!is_string($value) || $value === '') {
            throw new DomainRuleViolation(sprintf('Argument [%s] must be a non-empty string.', $key));
        }

        return $value;
    }

    public function documentDate(bool $nullable = false): ?CarbonImmutable
    {
        $date = $this->calendarDate('document_date', $nullable);
        if ($date !== null && $date->greaterThan(CarbonImmutable::today('UTC')->addYearNoOverflow())) {
            throw new DomainRuleViolation('Argument [document_date] cannot be more than one year in the future.');
        }

        return $date;
    }

    public function calendarDate(string $field, bool $nullable = false): ?CarbonImmutable
    {
        if (!$this->has($field) || ($nullable && $this->arguments[$field] === null)) {
            return null;
        }

        $date = $this->requiredRawString($field);

        if (preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts) !== 1
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new DomainRuleViolation(sprintf('Argument [%s] must be a valid calendar date in YYYY-MM-DD format.', $field));
        }

        return new CarbonImmutable($date, 'UTC');
    }

    public function requiredNonNegativeInt(string $key): int
    {
        $value = $this->arguments[$key] ?? null;

        if (!is_int($value) || $value < 0) {
            throw new DomainRuleViolation(sprintf('Argument [%s] must be a non-negative integer.', $key));
        }

        return $value;
    }

    public function bool(string $key, bool $default): bool
    {
        $value = $this->arguments[$key] ?? $default;

        if (is_bool($value)) {
            return $value;
        }

        if ($value === 0 || $value === '0') {
            return false;
        }

        if ($value === 1 || $value === '1') {
            return true;
        }

        throw new DomainRuleViolation(sprintf('Argument [%s] must be a boolean.', $key));
    }

    public function nullableObject(string $key): ?self
    {
        $value = $this->arguments[$key] ?? null;

        if ($value === null) {
            return null;
        }

        return new self(self::stringKeyed($value, $key));
    }

    /**
     * @return list<self>
     */
    public function objectList(string $key, int $maximum): array
    {
        $value = $this->arguments[$key] ?? [];

        if (!is_array($value) || !array_is_list($value)) {
            throw new DomainRuleViolation(sprintf('Argument [%s] must be a list of objects.', $key));
        }

        if (count($value) > $maximum) {
            throw new DomainRuleViolation(sprintf(
                'Argument [%s] must contain at most %d objects.',
                $key,
                $maximum,
            ));
        }

        $objects = [];

        foreach ($value as $item) {
            $objects[] = new self(self::stringKeyed($item, $key));
        }

        return $objects;
    }

    /**
     * @return list<string>
     */
    public function stringList(string $key, ?int $maximum = null): array
    {
        $value = $this->arguments[$key] ?? [];

        if (!is_array($value) || !array_is_list($value)) {
            throw new DomainRuleViolation(sprintf('Argument [%s] must be a list of strings.', $key));
        }
        if ($maximum !== null && count($value) > $maximum) {
            throw new DomainRuleViolation(sprintf('Argument [%s] exceeds the list limit of %d.', $key, $maximum));
        }

        $strings = [];

        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new DomainRuleViolation(sprintf('Argument [%s] must be a list of strings.', $key));
            }

            $item = trim($item);

            if ($item !== '') {
                $strings[] = $item;
            }
        }

        return array_values(array_unique($strings));
    }

    /** @return list<string> */
    public function boundedUidList(string $key, int $maximum): array
    {
        if (!$this->has($key)) {
            return [];
        }
        $values = $this->arguments[$key];
        if (!is_array($values) || !array_is_list($values) || count($values) > $maximum) {
            throw new DomainRuleViolation(sprintf('Argument [%s] must be a list of at most %d UIDs.', $key, $maximum));
        }
        $uids = [];
        foreach ($values as $uid) {
            if (!is_string($uid) || !\Illuminate\Support\Str::isUlid($uid)) {
                throw new DomainRuleViolation(sprintf('Argument [%s] must contain only ULIDs.', $key));
            }
            $uids[] = strtolower($uid);
        }

        return array_values(array_unique($uids));
    }

    public function requiredPageType(string $key): PageType
    {
        $type = $this->pageType($key);

        if (!$type instanceof PageType) {
            throw new DomainRuleViolation(sprintf('Argument [%s] is required.', $key));
        }

        return $type;
    }

    public function pageType(string $key): ?PageType
    {
        $value = $this->nullableString($key);

        if ($value === null) {
            return null;
        }

        $type = PageType::tryFrom($value);

        if (!$type instanceof PageType) {
            throw new DomainRuleViolation(sprintf('Argument [%s] has an unsupported page type.', $key));
        }

        return $type;
    }

    public function pageStatus(string $key): ?PageStatus
    {
        $value = $this->nullableString($key);

        if ($value === null) {
            return null;
        }

        $status = PageStatus::tryFrom($value);

        if (!$status instanceof PageStatus) {
            throw new DomainRuleViolation(sprintf('Argument [%s] has an unsupported page status.', $key));
        }

        return $status;
    }
}
