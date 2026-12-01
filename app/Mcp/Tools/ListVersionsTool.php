<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Mcp\McpAccessTokenIssuer;
use App\Application\Mcp\McpListVersionsTool as Handler;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpToolResult;
use App\Application\Mcp\McpUntrustedFormat;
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

#[Name('list_versions')]
#[Description('List retained version metadata, newest first, for a page you can read. Use version_uid with read or revert.')]
#[IsReadOnly]
final class ListVersionsTool extends ArtifactFlowTool
{
    /** @return array<string, \Illuminate\JsonSchema\Types\Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'page_uid' => $schema->string()->required(),
            'limit' => $schema->integer()->min(1)->max(Handler::MAX_LIMIT)->default(Handler::DEFAULT_LIMIT),
            'cursor' => $schema->string()->description('Use next_cursor from the previous response for the same page.'),
            'untrusted_format' => $this->untrustedFormatSchema($schema),
        ];
    }

    public function handle(Request $request, Handler $handler): Response|ResponseFactory
    {
        return $this->invoke(
            $request,
            McpAccessTokenIssuer::SCOPE_READ,
            false,
            static function (User $actor, McpAccessToken $token, McpToolArguments $args) use ($handler): McpToolResult {
                $limit = $args->has('limit') ? $args->requiredNonNegativeInt('limit') : Handler::DEFAULT_LIMIT;
                if ($limit < 1 || $limit > Handler::MAX_LIMIT) {
                    throw new DomainRuleViolation('Argument [limit] must be between 1 and ' . Handler::MAX_LIMIT . '.');
                }

                return $handler->handle($actor, $args->requiredString('page_uid'), $args->cursorOffset(), $limit, McpUntrustedFormat::fromArguments($args));
            },
        );
    }
}
