<?php

declare(strict_types=1);

namespace App\Application\Mcp\Input;

use App\Application\Mcp\McpToolArguments;
use App\Application\PageCatalog\PageRelationDeclaration;
use App\Application\PageCatalog\PageRelations;
use App\Domain\DomainRuleViolation;
use App\Domain\PageCatalog\PageRelationType;
use Illuminate\Support\Str;

final class McpRelationDeclarations
{
    /** @return list<PageRelationDeclaration> */
    public static function fromArguments(McpToolArguments $args): array
    {
        $relations = [];
        foreach ($args->objectList('relations', PageRelations::MAX_DECLARATIONS) as $input) {
            $input->rejectUnknown(['type', 'page_uid', 'note']);
            $type = PageRelationType::tryFrom($input->requiredString('type'));
            $uid = $input->requiredString('page_uid');
            if ($type === null || !Str::isUlid($uid)) {
                throw new DomainRuleViolation('Each relation requires a supported type and a page UID.');
            }
            $relations[] = new PageRelationDeclaration($type, strtolower($uid), $input->nullableString('note'));
        }

        return $relations;
    }
}
