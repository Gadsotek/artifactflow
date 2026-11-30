<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Mcp\McpPayloadEncoder;
use App\Application\Mcp\McpRequestContext;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpToolError;
use App\Application\Mcp\McpToolGuard;
use App\Application\Mcp\McpToolResult;
use App\Application\Mcp\McpUntrustedFormat;
use App\Domain\DomainRuleViolation;
use App\Domain\PageCatalog\PageStatus;
use App\Models\McpAccessToken;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\JsonSchema\Types\StringType;
use JsonException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

/**
 * Shared framework adapter for ArtifactFlow tools. Business authorization and
 * write throttling remain in the application layer; Laravel MCP owns framing.
 */
abstract class ArtifactFlowTool extends Tool
{
    public function __construct(
        private readonly McpRequestContext $mcpContext,
        private readonly McpToolGuard $guard,
        private readonly HttpRequest $httpRequest,
        private readonly McpPayloadEncoder $payloadEncoder,
    ) {
    }

    public function toArray(): array
    {
        $tool = parent::toArray();
        $tool['inputSchema']['additionalProperties'] = false;

        return $tool;
    }

    final protected function untrustedFormatSchema(JsonSchema $schema): StringType
    {
        return $schema->string()->enum(McpUntrustedFormat::class)->default(McpUntrustedFormat::Wrapped->value)
            ->description('Use declared to send designated plain-text fields as strings with their untrusted paths listed once. Wrapped preserves field-level envelopes.');
    }

    final protected function documentDateSchema(JsonSchema $schema): StringType
    {
        return $schema->string()->format('date')->description('Original document date in YYYY-MM-DD format.');
    }

    final protected function initialStatusSchema(JsonSchema $schema): StringType
    {
        $statuses = array_filter(PageStatus::cases(), static fn (PageStatus $status): bool => $status->canStartNewPage());

        return $schema->string()->enum(array_column($statuses, 'value'))->default(PageStatus::Draft->value);
    }

    final protected function relationsSchema(JsonSchema $schema): \Illuminate\JsonSchema\Types\ArrayType
    {
        return $schema->array()->max(\App\Application\PageCatalog\PageRelations::MAX_DECLARATIONS)
            ->items($schema->object([
                'type' => $schema->string()->enum(\App\Domain\PageCatalog\PageRelationType::class)->required(),
                'page_uid' => $schema->string()->required(),
                'note' => $schema->string()->max(255),
            ])->withoutAdditionalProperties())->description('Declare relations to visible pages. Supersedes requires review.');
    }

    /**
     * @param Closure(User, McpAccessToken, McpToolArguments): McpToolResult $run
     * @param string|list<string> $scopes
     *
     * @throws AuthenticationException
     * @throws JsonException
     */
    final protected function invoke(
        Request $request,
        string|array $scopes,
        bool $rateLimited,
        Closure $run,
    ): Response|ResponseFactory {
        $actor = $request->user('mcp');
        $token = $this->httpRequest->attributes->get('mcp_access_token');

        if (!$actor instanceof User || !$token instanceof McpAccessToken) {
            throw new AuthenticationException('Unauthenticated.');
        }

        try {
            $arguments = McpToolArguments::fromValue($request->all(), 'arguments');
        } catch (DomainRuleViolation $exception) {
            return $this->response(McpToolResult::error(McpToolError::invalidRequest(
                $exception->getMessage(),
            )));
        }

        $agentSessionId = $this->httpRequest->header('Mcp-Agent-Session');
        $sessionId = is_string($agentSessionId) ? $agentSessionId : null;

        try {
            $result = $this->guard->run(
                $token,
                $scopes,
                $rateLimited,
                function (McpAccessToken $liveToken) use ($arguments, $run, $sessionId): McpToolResult {
                    $arguments->rejectUnknown(array_keys($this->schema(new JsonSchemaTypeFactory())));
                    $this->mcpContext->activate($liveToken, $sessionId);

                    try {
                        return $run($liveToken->principal, $liveToken, $arguments);
                    } finally {
                        $this->mcpContext->clear();
                    }
                },
            );
        } catch (DomainRuleViolation $exception) {
            $result = McpToolResult::error(McpToolError::invalidRequest($exception->getMessage()));
        }

        return $this->response($result);
    }

    /**
     * @throws JsonException
     */
    private function response(McpToolResult $result): Response|ResponseFactory
    {
        $json = json_encode(
            $this->payloadEncoder->encode($result->payload),
            McpPayloadEncoder::JSON_FLAGS,
        );

        if ($result->isError) {
            return Response::error($json);
        }

        $text = Response::text($json);

        if ($result->image === null) {
            return $text;
        }

        return Response::make([
            $text,
            Response::image($result->image->bytes, $result->image->mediaType),
        ]);
    }
}
