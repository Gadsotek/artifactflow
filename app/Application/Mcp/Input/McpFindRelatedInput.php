<?php

declare(strict_types=1);

namespace App\Application\Mcp\Input;

use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpUntrustedFormat;
use App\Application\PageCatalog\RelatedPageSeed;
use App\Domain\DomainRuleViolation;
use App\Domain\PageCatalog\PageContentEncoding;
use Illuminate\Support\Str;

final readonly class McpFindRelatedInput
{
    public const int MAX_TEXT_CHARACTERS = 8_000;

    private function __construct(public ?string $pageUid, public ?RelatedPageSeed $seed, public McpUntrustedFormat $format)
    {
    }

    public static function fromArguments(McpToolArguments $args): self
    {
        $format = McpUntrustedFormat::fromArguments($args);
        if ($args->has('page_uid')) {
            foreach (['workspace_uid', 'title', 'type', 'category_uid', 'tags', 'content'] as $draftField) {
                if ($args->has($draftField)) {
                    throw new DomainRuleViolation('Use either page_uid or draft fields.');
                }
            }

            return new self(self::uid($args, 'page_uid'), null, $format);
        }

        $title = $args->requiredString('title');
        $text = $args->nullableString('content');
        $tags = $args->stringList('tags', 20);
        if (mb_strlen($title) > 255 || !PageContentEncoding::isStorable($title)
            || ($text !== null && (mb_strlen($text) > self::MAX_TEXT_CHARACTERS || !PageContentEncoding::isStorable($text)))) {
            throw new DomainRuleViolation('Draft title and content must be valid text within their length limits.');
        }
        foreach ($tags as $tag) {
            if (mb_strlen($tag) > 80 || !PageContentEncoding::isStorable($tag)) {
                throw new DomainRuleViolation('Draft tags must be valid text of at most 80 characters each.');
            }
        }

        return new self(null, new RelatedPageSeed(
            workspaceUid: self::uid($args, 'workspace_uid'),
            title: $title,
            type: $args->has('type') ? $args->requiredPageType('type') : null,
            categoryUid: $args->has('category_uid') ? self::uid($args, 'category_uid') : null,
            tags: $tags,
            text: $text,
        ), $format);
    }

    private static function uid(McpToolArguments $args, string $key): string
    {
        $uid = $args->requiredString($key);
        if (!Str::isUlid($uid)) {
            throw new DomainRuleViolation(sprintf('Argument [%s] must be a ULID.', $key));
        }

        return strtolower($uid);
    }
}
