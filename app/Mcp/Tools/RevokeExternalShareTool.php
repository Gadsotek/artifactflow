<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\ExternalSharing\RevokeExternalShare;
use App\Application\ExternalSharing\RevokeExternalShareCommand;
use App\Application\Mcp\McpAccessTokenIssuer;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpToolErrorMapper;
use App\Application\Mcp\McpToolResult;
use App\Application\Mcp\Output\McpOperationReceipt;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('revoke_external_share')]
#[Description('Revoke an external share for a page you own and can edit within the token’s workspace scope. This ends future access for existing viewing sessions.')]
final class RevokeExternalShareTool extends ArtifactFlowTool
{
    /** @return array<string, \Illuminate\JsonSchema\Types\Type> */
    public function schema(JsonSchema $schema): array
    {
        return ['page_uid' => $schema->string()->required(), 'share_uid' => $schema->string()->required()];
    }

    public function handle(Request $request, RevokeExternalShare $revoke, McpToolErrorMapper $errors): Response|ResponseFactory
    {
        return $this->invoke(
            $request,
            McpAccessTokenIssuer::SCOPE_SHARE,
            true,
            static fn (User $actor, McpAccessToken $token, McpToolArguments $arguments): McpToolResult => $errors->guard(
                static fn (): McpToolResult => McpToolResult::success(new McpOperationReceipt([
                    'revoked' => $revoke->handle($actor, new RevokeExternalShareCommand(
                        $arguments->requiredUid('page_uid'),
                        $arguments->requiredUid('share_uid'),
                    ), forMcp: true),
                ])),
            )
        );
    }
}
