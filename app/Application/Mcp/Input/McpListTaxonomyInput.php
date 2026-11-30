<?php

declare(strict_types=1);

namespace App\Application\Mcp\Input;

use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpUntrustedFormat;
use App\Domain\DomainRuleViolation;

final readonly class McpListTaxonomyInput
{
    public const int DEFAULT_LIMIT = 10;
    public const int MAX_LIMIT = 20;
    public const array KINDS = ['all', 'categories', 'tags'];

    private function __construct(
        public ?string $workspaceUid,
        public int $offset,
        public int $limit,
        public McpUntrustedFormat $format,
        public string $kind,
    ) {
    }

    public static function fromArguments(McpToolArguments $arguments): self
    {
        $limit = $arguments->has('limit') ? $arguments->requiredNonNegativeInt('limit') : self::DEFAULT_LIMIT;
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new DomainRuleViolation('Argument [limit] must be between 1 and ' . self::MAX_LIMIT . '.');
        }
        $kind = $arguments->string('kind', 'all');
        if (!in_array($kind, self::KINDS, true)) {
            throw new DomainRuleViolation('Argument [kind] must be all, categories, or tags.');
        }

        return new self(
            $arguments->nullableString('workspace_uid'),
            $arguments->cursorOffset(),
            $limit,
            McpUntrustedFormat::fromArguments($arguments),
            $kind,
        );
    }
}
