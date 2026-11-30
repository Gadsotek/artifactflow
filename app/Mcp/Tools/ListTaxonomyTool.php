<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Mcp\Input\McpListTaxonomyInput;
use App\Application\Mcp\McpAccessTokenIssuer;
use App\Application\Mcp\McpListTaxonomyTool as Handler;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpToolResult;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_taxonomy')]
#[Description('List searchable global tags and workspace-qualified categories reachable by this token.')]
#[IsReadOnly]
final class ListTaxonomyTool extends ArtifactFlowTool
{
    public function __construct(
        \App\Application\Mcp\McpRequestContext $mcpContext,
        \App\Application\Mcp\McpToolGuard $guard,
        \Illuminate\Http\Request $httpRequest,
        \App\Application\Mcp\McpPayloadEncoder $payloadEncoder,
        private readonly Handler $handler,
    ) {
        parent::__construct($mcpContext, $guard, $httpRequest, $payloadEncoder);
    }

    /**
     * @return array<string, \Illuminate\JsonSchema\Types\Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'workspace_uid' => $schema->string()->description('Optionally narrow taxonomy to one reachable workspace.'),
            'kind' => $schema->string()->enum(McpListTaxonomyInput::KINDS)->default('all')
                ->description('Choose categories, tags, or both before pagination.'),
            'limit' => $schema->integer()->min(1)->max(McpListTaxonomyInput::MAX_LIMIT)->default(McpListTaxonomyInput::DEFAULT_LIMIT)
                ->description('Combined number of categories and tags on one page.'),
            'cursor' => $schema->string()->description('Use next_cursor from the previous response with the same workspace and kind filters.'),
            'untrusted_format' => $this->untrustedFormatSchema($schema),
        ];
    }

    public function handle(Request $request): Response|\Laravel\Mcp\ResponseFactory
    {
        return $this->invoke(
            $request,
            McpAccessTokenIssuer::SCOPE_SEARCH,
            false,
            fn (User $actor, McpAccessToken $token, McpToolArguments $arguments): McpToolResult => $this->handler->handle(
                $actor,
                McpListTaxonomyInput::fromArguments($arguments),
            ),
        );
    }
}
