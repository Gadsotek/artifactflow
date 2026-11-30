<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Mcp\McpAccessTokenIssuer;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpToolErrorMapper;
use App\Application\Mcp\McpToolResult;
use App\Application\Mcp\Output\McpOperationReceipt;
use App\Application\PageCatalog\HardDeletePage;
use App\Application\PageCatalog\HardDeletePageCommand;
use App\Application\PageCatalog\McpPageDeletionApprovals;
use App\Domain\DomainRuleViolation;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_page')]
#[Description('Permanently delete an owned page and its retained versions using mcp:delete. First call with only page_uid to request approval and give approval_url to a human workspace administrator. After approval, call with the same page_uid, request_uid, and the exact page title as confirmation. Approval expires after ten minutes and applies only to this page revision and token.')]
#[IsDestructive]
final class DeletePageTool extends ArtifactFlowTool
{
    /** @return array<string, \Illuminate\JsonSchema\Types\Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'page_uid' => $schema->string()->required(),
            'request_uid' => $schema->string(),
            'confirmation' => $schema->string(),
        ];
    }

    public function handle(Request $request, McpPageDeletionApprovals $approvals, HardDeletePage $delete, McpToolErrorMapper $errors): Response|ResponseFactory
    {
        return $this->invoke(
            $request,
            McpAccessTokenIssuer::SCOPE_DELETE,
            true,
            static function (User $actor, McpAccessToken $token, McpToolArguments $arguments) use ($approvals, $delete, $errors): McpToolResult {
                $pageUid = $arguments->requiredUid('page_uid');

                return $errors->guard(static function () use ($actor, $arguments, $approvals, $delete, $pageUid): McpToolResult {
                    if ($arguments->has('request_uid')) {
                        $delete->handle($actor, new HardDeletePageCommand(
                            $pageUid,
                            $arguments->requiredRawString('confirmation'),
                            $arguments->requiredUid('request_uid'),
                        ));

                        return McpToolResult::success(new McpOperationReceipt(['uid' => $pageUid, 'deleted' => true]));
                    }
                    if ($arguments->has('confirmation')) {
                        throw new DomainRuleViolation('Supply request_uid together with confirmation.');
                    }
                    $approval = $approvals->issue($actor, $pageUid);

                    return McpToolResult::success(new McpOperationReceipt([
                        'uid' => $pageUid,
                        'deleted' => false,
                        'request_uid' => $approval->uid,
                        'approval_url' => route('pages.deletion-approval.show', ['deletionRequest' => $approval->uid]),
                        'expires_at' => $approval->expires_at->toISOString(),
                    ]));
                });
            }
        );
    }
}
