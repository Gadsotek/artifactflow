<?php

declare(strict_types=1);

namespace App\Application\Mcp\Input;

use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpUntrustedFormat;
use App\Application\PageCatalog\PageSearchFilters;
use App\Application\PageCatalog\PageSearchSort;
use App\Application\PassageRetrieval\PassageSources;
use App\Domain\DomainRuleViolation;
use Illuminate\Support\Str;

final readonly class McpPassageSearchInput
{
    public const int MAX_TAGS = 50;
    public const int DEFAULT_PER_PAGE = 3;
    public const int MAX_LIMIT = 10;

    private function __construct(
        public string $query,
        public int $limit,
        public int $maxPerPage,
        public ?string $pageUid,
        public PageSearchFilters $filters,
        public McpUntrustedFormat $untrustedFormat,
        public bool $includeLocator,
    ) {
    }

    public static function fromArguments(McpToolArguments $args): self
    {
        $query = $args->requiredString('query');
        if (mb_strlen($query) > 200 || preg_match('/\A\s*\z/u', $query) === 1 || str_contains($query, "\0")) {
            throw new DomainRuleViolation('Query must contain 1 to 200 searchable characters.');
        }
        $limit = $args->has('limit') ? $args->requiredNonNegativeInt('limit') : 5;
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new DomainRuleViolation('Limit must be between 1 and 10.');
        }
        $maxPerPage = $args->has('max_per_page') ? $args->requiredNonNegativeInt('max_per_page') : self::DEFAULT_PER_PAGE;
        if ($maxPerPage < 1 || $maxPerPage > self::MAX_LIMIT) {
            throw new DomainRuleViolation('Argument [max_per_page] must be between 1 and 10.');
        }

        $type = $args->has('type') ? $args->requiredPageType('type') : null;
        if ($type !== null && !in_array($type, PassageSources::SUPPORTED, true)) {
            throw new DomainRuleViolation('Passage search supports Markdown, static HTML, PDF, and DOCX.');
        }

        $uids = [];
        foreach (['workspace_uid', 'page_uid', 'category_uid', 'owner_user_uid'] as $field) {
            $uid = $args->has($field) ? $args->requiredString($field) : null;
            if ($uid !== null && !Str::isUlid($uid)) {
                throw new DomainRuleViolation(sprintf('Argument [%s] must be a ULID.', $field));
            }
            $uids[$field] = $uid;
        }
        $tagUids = $args->boundedUidList('tag_uids', self::MAX_TAGS);
        $status = $args->pageStatus('status');
        if ($args->has('status') && $status === null) {
            throw new DomainRuleViolation('Argument [status] must be a page status.');
        }

        return new self($query, $limit, $maxPerPage, $uids['page_uid'], new PageSearchFilters(
            query: $query,
            workspaceUid: $uids['workspace_uid'],
            type: $type,
            statuses: $status === null ? PageSearchFilters::activeStatuses() : [$status],
            categoryUids: $uids['category_uid'] === null ? [] : [$uids['category_uid']],
            tagUids: $tagUids,
            ownerUserUid: $uids['owner_user_uid'],
            sort: PageSearchSort::Relevance,
            includeDescendants: $args->bool('include_descendants', true),
            includeSuperseded: $args->bool('include_superseded', true),
        ), McpUntrustedFormat::fromArguments($args), $args->bool('include_locator', true));
    }
}
