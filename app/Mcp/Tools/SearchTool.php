<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Mcp\Input\McpSearchInput;
use App\Application\Mcp\McpAccessTokenIssuer;
use App\Application\Mcp\McpSearchAliases;
use App\Application\Mcp\McpSearchTool as Handler;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpToolResult;
use App\Application\PageCatalog\PageSearchSort;
use App\Application\PageCatalog\TagSynchronizer;
use App\Domain\PageCatalog\PageStatus;
use App\Domain\PageCatalog\PageType;
use App\Domain\Provenance\ProvenanceSearchScope;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search')]
#[Description('Search ArtifactFlow pages reachable by this token. Results include an authorized total and a next_cursor. The default 5,000-byte budget may return fewer rows. Set response_budget_bytes to request up to 20,000 bytes.')]
#[IsReadOnly]
final class SearchTool extends ArtifactFlowTool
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
            'query' => $schema->string()->description('Full-text query. Quotes select a phrase, OR selects alternatives, and a leading minus excludes a term.'),
            'query_aliases' => $schema->array()->max(McpSearchAliases::MAX_ALIASES)
                ->items($schema->string()->max(McpSearchAliases::MAX_ALIAS_LENGTH))
                ->description('Alternate phrases, such as a glossary translation, tried when an ordinary query has no authorized matches.'),
            'workspace_uid' => $schema->string()->description('Narrow to a reachable workspace and its reachable descendants.'),
            'include_descendants' => $schema->boolean()->default(true)
                ->description('Use false to search only the selected workspace.'),
            'type' => $schema->string()->enum([
                PageType::Markdown->value,
                PageType::HtmlArtifact->value,
                PageType::Image->value,
                PageType::Pdf->value,
                PageType::Xlsx->value,
                PageType::Docx->value,
            ]),
            'status' => $schema->string()->enum(PageStatus::class),
            'category_uid' => $schema->string(),
            'category' => $schema->string()->description('Exact category name, case insensitive. Use workspace_uid to narrow it.'),
            'tag_uids' => $schema->array()->max(McpSearchInput::MAX_TAGS)
                ->items($schema->string()->pattern('^[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}$'))
                ->description('Filter by visible tag ULIDs. Any match is enough by default.'),
            'tags' => $schema->array()->max(20)->items($schema->string()->max(TagSynchronizer::MAX_NAME_LENGTH))
                ->description('Filter by exact tag names, case insensitive.'),
            'tag_match' => $schema->string()->enum(['any', 'all'])->default('any')
                ->description('Require any or all of the supplied names and UIDs within each filter.'),
            'prefer_tags' => $schema->array()->max(10)->items($schema->string()->max(TagSynchronizer::MAX_NAME_LENGTH))
                ->description('When sorting by relevance, rank results with these tag names first while retaining other matches.'),
            'owner_user_uid' => $schema->string(),
            'ai_provider' => $schema->string()
                ->description('Exact normalized producer provider key, such as anthropic or openai.'),
            'ai_model_query' => $schema->string()
                ->description('Case-insensitive substring of a declared model ID or model label.'),
            'provenance_scope' => $schema->string()
                ->enum(ProvenanceSearchScope::class)
                ->default(ProvenanceSearchScope::AnyVersion->value),
            'include_archived' => $schema->boolean()->default(false),
            'include_superseded' => $schema->boolean()->default(true)
                ->description('Include pages with a visible confirmed successor. Standard results report visible proposals in pending_supersede.'),
            'relation_state' => $schema->string()->enum(\App\Domain\PageCatalog\PageRelationState::class)
                ->description('Find pages that declare a visible relation in this state.'),
            'include_snippet' => $schema->boolean()
                ->description('Include a content snippet; requires the mcp:read scope.')
                ->default(false),
            'sort' => $schema->string()->enum(PageSearchSort::class)->default(PageSearchSort::Relevance->value)
                ->description('Use document_date for original dates, newest first with undated pages last.'),
            'order' => $schema->string()->enum(['asc', 'desc'])
                ->description('Direction for document_date sort. Undated pages always follow dated pages.'),
            'document_date_from' => $schema->string()->format('date')->description('Inclusive original date lower bound.'),
            'document_date_to' => $schema->string()->format('date')->description('Inclusive original date upper bound.'),
            'limit' => $schema->integer()->min(1)->max(McpSearchInput::MAX_LIMIT)->default(McpSearchInput::DEFAULT_LIMIT)
                ->description('Maximum results to return before applying the response-size budget.'),
            'cursor' => $schema->string()->description('Use next_cursor from the previous response with the same search filters and sort.'),
            'response_budget_bytes' => $schema->integer()->min(McpSearchInput::DEFAULT_RESPONSE_BUDGET)
                ->max(McpSearchInput::MAX_RESPONSE_BUDGET)->default(McpSearchInput::DEFAULT_RESPONSE_BUDGET)
                ->description('Maximum encoded result bytes. Use 20000 for more rows with standard result detail.'),
            'untrusted_format' => $this->untrustedFormatSchema($schema),
            'include_revisions' => $schema->boolean()->default(true)
                ->description('Include content and metadata revisions in standard results for use in subsequent writes.'),
            'view' => $schema->string()->enum(['standard', 'compact'])->default('standard')
                ->description('Compact lists only UID, title, tags, and original document date.'),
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
                $token,
                McpSearchInput::fromArguments($arguments),
            ),
        );
    }
}
