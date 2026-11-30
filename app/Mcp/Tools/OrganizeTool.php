<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Mcp\Input\McpOrganizeInput;
use App\Application\Mcp\McpAccessTokenIssuer;
use App\Application\Mcp\McpOrganizeTool as Handler;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpToolResult;
use App\Domain\PageCatalog\PageStatus;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('organize')]
#[Description('Rename, categorize, tag, reparent, or set the original document date of an editable page with metadata concurrency protection.')]
final class OrganizeTool extends ArtifactFlowTool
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

    /** @return array<string, \Illuminate\JsonSchema\Types\Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'page_uid' => $schema->string()->required(),
            'expected_metadata_revision' => $schema->integer()
                ->description('Must match metadata_revision returned by read or search.')
                ->required(),
            'title' => $schema->string(),
            'status' => $schema->string()
                ->enum([PageStatus::Draft->value, PageStatus::Approved->value, PageStatus::Deprecated->value])
                ->description('Apply an allowed editorial status transition. To return an approved page to draft, append a new content version.'),
            'document_date' => $this->documentDateSchema($schema)
                ->description('Set the original document date in YYYY-MM-DD format, or null to clear it.')
                ->nullable(),
            'parent_page_uid' => $schema->string()
                ->description('Set a visible parent in the same workspace, or null to detach.')
                ->nullable(),
            'category_uid' => $schema->string()
                ->description('Set a category in the page workspace, or null to clear it.')
                ->nullable(),
            'tags' => $schema->array()
                ->description('Replace the complete tag set; an empty list clears it.')
                ->items($schema->string()),
            'untrusted_format' => $this->untrustedFormatSchema($schema),
            'relations' => $this->relationsSchema($schema),
            'is_hub' => $schema->boolean()->description('Designate or clear the scope’s hub page.'),
            'hub_scope' => $schema->string()->enum(\App\Domain\PageCatalog\PageHubScope::class)
                ->description('Optional with is_hub: true. Use category for the page’s current category.'),
        ];
    }

    public function handle(Request $request): Response|\Laravel\Mcp\ResponseFactory
    {
        return $this->invoke(
            $request,
            McpAccessTokenIssuer::SCOPE_ORGANIZE,
            true,
            fn (User $actor, McpAccessToken $token, McpToolArguments $arguments): McpToolResult => $this->handler->handle(
                $actor,
                McpOrganizeInput::fromArguments($arguments),
            ),
        );
    }
}
