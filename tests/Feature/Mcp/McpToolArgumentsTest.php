<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Application\Mcp\McpToolArguments;
use App\Domain\DomainRuleViolation;
use PHPUnit\Framework\TestCase;

final class McpToolArgumentsTest extends TestCase
{
    public function test_string_list_normalizes_and_deduplicates_a_bounded_list(): void
    {
        $arguments = McpToolArguments::fromValue([
            'values' => [' tag ', '', '   ', 'tag'],
        ], 'arguments');

        $this->assertSame(['tag'], $arguments->stringList('values', 4));
    }

    public function test_string_list_rejects_a_raw_list_above_its_maximum(): void
    {
        $arguments = McpToolArguments::fromValue([
            'values' => ['tag-a', 'tag-a'],
        ], 'arguments');

        $this->expectException(DomainRuleViolation::class);
        $this->expectExceptionMessage(
            'Argument [values] exceeds the list limit of 1.',
        );

        $arguments->stringList('values', 1);
    }
}
