<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Mcp\Input\McpFindRelatedInput;
use App\Application\Mcp\McpAccessTokenIssuer;
use App\Application\Mcp\McpRelatedPages;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpToolResult;
use App\Domain\PageCatalog\PageType;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('find_related')]
#[Description('Find up to five reachable overlapping artifacts before writing. Use an existing page_uid, or provide workspace_uid and title with optional type, category_uid, tags, and text content.')]
#[IsReadOnly]
final class FindRelatedTool extends ArtifactFlowTool
{
    /** @return array<string, \Illuminate\JsonSchema\Types\Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'page_uid' => $schema->string()->description('Use an existing visible page as the seed. Omit all draft fields.'),
            'workspace_uid' => $schema->string()->description('Target workspace for a draft, required with title.'),
            'title' => $schema->string()->max(255),
            'type' => $schema->string()->enum(PageType::class),
            'category_uid' => $schema->string(),
            'tags' => $schema->array()->max(20)->items($schema->string()->max(80)),
            'content' => $schema->string()->max(McpFindRelatedInput::MAX_TEXT_CHARACTERS)
                ->description('Optional draft text used to find relevant passages.'),
            'untrusted_format' => $this->untrustedFormatSchema($schema),
        ];
    }

    public function handle(Request $request, McpRelatedPages $related): Response|ResponseFactory
    {
        return $this->invoke(
            $request,
            [McpAccessTokenIssuer::SCOPE_SEARCH, McpAccessTokenIssuer::SCOPE_READ],
            false,
            static fn (User $actor, McpAccessToken $token, McpToolArguments $arguments): McpToolResult =>
                $related->find($actor, McpFindRelatedInput::fromArguments($arguments))
        );
    }
}
