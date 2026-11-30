<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Mcp\Input\McpCreateImageInput;
use App\Application\Mcp\McpAccessTokenIssuer;
use App\Application\Mcp\McpCreateImageTool as Handler;
use App\Application\Mcp\McpProvenanceArguments;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpToolResult;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_image')]
#[Description('Create a PNG/JPEG image page after isolated normalization; submitted image bytes are discarded.')]
final class CreateImageTool extends ArtifactFlowTool
{
    public function __construct(
        \App\Application\Mcp\McpRequestContext $mcpContext,
        \App\Application\Mcp\McpToolGuard $guard,
        \Illuminate\Http\Request $httpRequest,
        \App\Application\Mcp\McpPayloadEncoder $payloadEncoder,
        private readonly Handler $handler,
        private readonly McpProvenanceSchema $provenanceSchema,
        private readonly McpProvenanceArguments $provenanceArguments,
    ) {
        parent::__construct($mcpContext, $guard, $httpRequest, $payloadEncoder);
    }

    /** @return array<string, \Illuminate\JsonSchema\Types\Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'workspace_uid' => $schema->string()->required(),
            'title' => $schema->string()->required(),
            'image_base64' => $schema->string()
                ->description('Canonical standard Base64 PNG/JPEG bytes; data URLs and remote URLs are not accepted.')
                ->required(),
            'media_type' => $schema->string()->enum(['image/png', 'image/jpeg'])->required(),
            'change_summary' => $schema->string()
                ->description('Required concise summary of what this image version contains, up to 255 characters.')
                ->required(),
            'description' => $schema->string(),
            'document_date' => $this->documentDateSchema($schema),
            'status' => $this->initialStatusSchema($schema),
            'category_uid' => $schema->string()->description('Existing category in the target workspace.'),
            'category_name' => $schema->string()->description('Resolve or create a target-workspace category atomically. Requires mcp:organize.'),
            'parent_page_uid' => $schema->string()->description('Existing visible parent page in the target workspace.'),
            'tags' => $schema->array()
                ->description('Tag names may create global taxonomy and therefore also require mcp:organize.')
                ->items($schema->string()),
            'provenance' => $this->provenanceSchema->make($schema),
            'include_related' => $schema->boolean()->default(true)->description('Return related accessible pages when the token has search and read scopes.'),
            'relations' => $this->relationsSchema($schema),
            'untrusted_format' => $this->untrustedFormatSchema($schema),
        ];
    }

    public function handle(Request $request): Response|\Laravel\Mcp\ResponseFactory
    {
        return $this->invoke(
            $request,
            [McpAccessTokenIssuer::SCOPE_CREATE, McpAccessTokenIssuer::SCOPE_UPLOAD],
            true,
            fn (User $actor, McpAccessToken $token, McpToolArguments $arguments): McpToolResult => $this->handler->handle(
                $actor,
                $token,
                McpCreateImageInput::fromArguments($arguments, $this->provenanceArguments),
            ),
        );
    }
}
