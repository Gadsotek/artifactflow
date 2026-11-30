<?php

declare(strict_types=1);

namespace App\Application\Mcp\Input;

use App\Application\Mcp\McpSearchAliases;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpUntrustedFormat;
use App\Application\PageCatalog\PageSearchSort;
use App\Application\PageCatalog\TagSynchronizer;
use App\Domain\DomainRuleViolation;
use App\Domain\PageCatalog\PageContentEncoding;
use App\Domain\PageCatalog\PageRelationState;
use App\Domain\PageCatalog\PageStatus;
use App\Domain\PageCatalog\PageType;
use App\Domain\Provenance\ProvenanceSearchScope;
use Carbon\CarbonImmutable;

final readonly class McpSearchInput
{
    public const int DEFAULT_LIMIT = 10;
    public const int MAX_LIMIT = 20;
    public const int MAX_TAGS = McpPassageSearchInput::MAX_TAGS;
    public const int DEFAULT_RESPONSE_BUDGET = 5_000;
    public const int MAX_RESPONSE_BUDGET = 20_000;

    /**
     * @param list<string> $tagUids
     * @param list<string> $tagNames
     * @param list<string> $preferredTagNames
     * @param list<string> $queryAliases
     */
    private function __construct(
        public ?string $query,
        public ?string $workspaceUid,
        public ?PageType $type,
        public ?PageStatus $status,
        public ?string $categoryUid,
        public array $tagUids,
        public ?string $ownerUserUid,
        public ?string $aiProvider,
        public ?string $aiModelQuery,
        public ProvenanceSearchScope $provenanceScope,
        public bool $includeArchived,
        public bool $includeSnippet,
        public PageSearchSort $sort,
        public int $limit,
        public int $offset,
        public McpUntrustedFormat $untrustedFormat,
        public bool $includeDescendants,
        public ?CarbonImmutable $documentDateFrom,
        public ?CarbonImmutable $documentDateTo,
        public bool $documentDateAscending,
        public ?string $categoryName,
        public array $tagNames,
        public bool $matchAllTags,
        public bool $compact,
        public array $preferredTagNames,
        public array $queryAliases,
        public bool $includeRevisions,
        public int $responseBudgetBytes,
        public bool $includeSuperseded,
        public ?PageRelationState $relationState,
    ) {
    }

    public static function fromArguments(McpToolArguments $arguments): self
    {
        $provenanceScope = ProvenanceSearchScope::tryFrom($arguments->string(
            'provenance_scope',
            ProvenanceSearchScope::AnyVersion->value,
        ));

        if (!$provenanceScope instanceof ProvenanceSearchScope) {
            throw new DomainRuleViolation('Argument [provenance_scope] has an unsupported value.');
        }

        $sort = PageSearchSort::tryFrom($arguments->string('sort', PageSearchSort::Relevance->value))
            ?? PageSearchSort::Relevance;

        $limit = $arguments->has('limit') ? $arguments->requiredNonNegativeInt('limit') : self::DEFAULT_LIMIT;

        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new DomainRuleViolation('Argument [limit] must be between 1 and ' . self::MAX_LIMIT . '.');
        }

        $budget = $arguments->has('response_budget_bytes')
            ? $arguments->requiredNonNegativeInt('response_budget_bytes')
            : self::DEFAULT_RESPONSE_BUDGET;
        if ($budget < self::DEFAULT_RESPONSE_BUDGET || $budget > self::MAX_RESPONSE_BUDGET) {
            throw new DomainRuleViolation('Argument [response_budget_bytes] must be between 5000 and 20000.');
        }

        $from = $arguments->calendarDate('document_date_from');
        $to = $arguments->calendarDate('document_date_to');
        if ($from !== null && $to !== null && $from->greaterThan($to)) {
            throw new DomainRuleViolation('Argument [document_date_from] must be on or before [document_date_to].');
        }
        $order = $arguments->string('order', 'desc');
        if (!in_array($order, ['asc', 'desc'], true) || ($arguments->has('order') && $sort !== PageSearchSort::DocumentDate)) {
            throw new DomainRuleViolation('Argument [order] must be asc or desc and requires sort: document_date.');
        }
        $tagMatch = $arguments->string('tag_match', 'any');
        if (!in_array($tagMatch, ['any', 'all'], true)) {
            throw new DomainRuleViolation('Argument [tag_match] must be any or all.');
        }
        $tagNames = $arguments->stringList('tags', 20);
        $preferredTagNames = $arguments->stringList('prefer_tags', 10);
        foreach ([...$tagNames, ...$preferredTagNames] as $tagName) {
            if (mb_strlen($tagName) > TagSynchronizer::MAX_NAME_LENGTH || !PageContentEncoding::isStorable($tagName)) {
                throw new DomainRuleViolation('Tag filters must contain valid text of at most 80 characters per name.');
            }
        }
        $view = $arguments->string('view', 'standard');
        if (!in_array($view, ['standard', 'compact'], true)) {
            throw new DomainRuleViolation('Argument [view] must be standard or compact.');
        }
        $query = $arguments->nullableString('query');
        $aliases = $arguments->stringList('query_aliases', McpSearchAliases::MAX_ALIASES);
        McpSearchAliases::validate($aliases);
        if ($query === null && $aliases !== []) {
            throw new DomainRuleViolation('Argument [query_aliases] requires a primary query.');
        }
        $relationState = $arguments->has('relation_state')
            ? PageRelationState::tryFrom($arguments->requiredRawString('relation_state'))
                ?? throw new DomainRuleViolation('Argument [relation_state] must be proposed or confirmed.')
            : null;

        return new self(
            query: $query,
            workspaceUid: $arguments->nullableString('workspace_uid'),
            type: $arguments->pageType('type'),
            status: $arguments->pageStatus('status'),
            categoryUid: $arguments->nullableString('category_uid'),
            tagUids: $arguments->boundedUidList('tag_uids', self::MAX_TAGS),
            ownerUserUid: $arguments->nullableString('owner_user_uid'),
            aiProvider: $arguments->nullableString('ai_provider'),
            aiModelQuery: $arguments->nullableString('ai_model_query'),
            provenanceScope: $provenanceScope,
            includeArchived: $arguments->bool('include_archived', false),
            includeSnippet: $arguments->bool('include_snippet', false),
            sort: $sort,
            limit: $limit,
            offset: $arguments->cursorOffset(),
            untrustedFormat: McpUntrustedFormat::fromArguments($arguments),
            includeDescendants: $arguments->bool('include_descendants', true),
            documentDateFrom: $from,
            documentDateTo: $to,
            documentDateAscending: $order === 'asc',
            categoryName: $arguments->nullableString('category'),
            tagNames: $tagNames,
            matchAllTags: $tagMatch === 'all',
            compact: $view === 'compact',
            preferredTagNames: $preferredTagNames,
            queryAliases: $aliases,
            includeRevisions: $arguments->bool('include_revisions', true),
            responseBudgetBytes: $budget,
            includeSuperseded: $arguments->bool('include_superseded', true),
            relationState: $relationState,
        );
    }
}
