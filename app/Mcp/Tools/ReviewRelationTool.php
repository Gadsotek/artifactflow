<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Mcp\McpAccessTokenIssuer;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpToolErrorMapper;
use App\Application\Mcp\McpToolResult;
use App\Application\Mcp\Output\McpOperationReceipt;
use App\Application\PageCatalog\ReviewPageRelation;
use App\Domain\DomainRuleViolation;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('review_relation')]
#[Description('Review your own supersession proposal when the operator allows MCP self-review. The original token must still own and be able to edit both pages. Acceptance can deprecate the replaced page.')]
final class ReviewRelationTool extends ArtifactFlowTool
{
    private const array DECISIONS = ['accept', 'reject', 'complements', 'conflicts_with'];

    public function shouldRegister(): bool
    {
        return config()->boolean('pages.mcp_self_confirm_supersession');
    }

    /** @return array<string, \Illuminate\JsonSchema\Types\Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'relation_uid' => $schema->string()->required(),
            'decision' => $schema->string()->enum(self::DECISIONS)->required(),
        ];
    }

    public function handle(Request $request, ReviewPageRelation $review, McpToolErrorMapper $errors): Response|ResponseFactory
    {
        return $this->invoke(
            $request,
            McpAccessTokenIssuer::SCOPE_ORGANIZE,
            true,
            static function (User $actor, McpAccessToken $token, McpToolArguments $arguments) use ($review, $errors): McpToolResult {
                $uid = $arguments->requiredUid('relation_uid');
                $decision = $arguments->requiredString('decision');
                if (!in_array($decision, self::DECISIONS, true)) {
                    throw new DomainRuleViolation('The requested relation decision is unavailable.');
                }

                return $errors->guard(static function () use ($review, $actor, $uid, $decision): McpToolResult {
                    $review->handle($actor, $uid, $decision);

                    return McpToolResult::success(new McpOperationReceipt(['relation_uid' => $uid, 'decision' => $decision]));
                });
            }
        );
    }
}
