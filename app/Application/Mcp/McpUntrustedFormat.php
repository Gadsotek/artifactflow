<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Domain\DomainRuleViolation;

enum McpUntrustedFormat: string
{
    case Wrapped = 'wrapped';
    case Declared = 'declared';

    public static function fromArguments(McpToolArguments $arguments): self
    {
        if (!$arguments->has('untrusted_format')) {
            return self::Wrapped;
        }

        return self::tryFrom($arguments->requiredRawString('untrusted_format'))
            ?? throw new DomainRuleViolation('Argument [untrusted_format] must be wrapped or declared.');
    }
}
