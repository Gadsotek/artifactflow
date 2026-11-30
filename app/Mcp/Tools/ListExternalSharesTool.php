<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\ExternalSharing\ListExternalShares;
use App\Application\Mcp\McpAccessTokenIssuer;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpToolErrorMapper;
use App\Application\Mcp\McpToolResult;
use App\Application\Mcp\Output\McpExternalShareInventory;
use App\Domain\DomainRuleViolation;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_external_shares')]
#[Description('List external share metadata for a page you own and can edit in the token’s workspace scope. Share secrets and link URLs are never included. has_open_view_session reports whether a viewing session record is retained.')]
#[IsReadOnly]
final class ListExternalSharesTool extends ArtifactFlowTool
{
    /** @return array<string, \Illuminate\JsonSchema\Types\Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'page_uid' => $schema->string()->required(),
            'limit' => $schema->integer()->min(1)->max(20)->default(10),
            'cursor' => $schema->string()->description('Use next_cursor from a previous listing of this page.'),
        ];
    }

    public function handle(Request $request, ListExternalShares $list, McpToolErrorMapper $errors): Response|ResponseFactory
    {
        return $this->invoke(
            $request,
            McpAccessTokenIssuer::SCOPE_SHARE,
            false,
            static function (User $actor, McpAccessToken $token, McpToolArguments $arguments) use ($list, $errors): McpToolResult {
                $limit = $arguments->has('limit') ? $arguments->requiredNonNegativeInt('limit') : 10;
                if ($limit < 1 || $limit > 20) {
                    throw new DomainRuleViolation('Argument [limit] must be between 1 and 20.');
                }
                $cursor = $arguments->has('cursor') ? $arguments->requiredUid('cursor') : null;

                return $errors->guard(static fn (): McpToolResult => McpToolResult::success(new McpExternalShareInventory(
                    $list->forMcp($actor, $arguments->requiredUid('page_uid'), $limit, $cursor),
                )));
            }
        );
    }
}
