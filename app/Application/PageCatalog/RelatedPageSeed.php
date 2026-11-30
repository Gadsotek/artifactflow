<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Domain\PageCatalog\PageType;
use App\Models\Page;
use App\Models\PageVersion;
use App\Models\Tag;

final readonly class RelatedPageSeed
{
    /** @param list<string> $tags */
    public function __construct(
        public string $workspaceUid,
        public string $title,
        public ?PageType $type,
        public ?string $categoryUid,
        public array $tags,
        public ?string $text,
        public ?string $pageUid = null,
    ) {
    }

    public static function fromPage(Page $page, ?PageVersion $version, bool $useText): self
    {
        $page->loadMissing('tags');

        return new self(
            $page->workspace_uid,
            $page->title,
            $page->type,
            $page->category_uid,
            array_values(array_map(static fn (Tag $tag): string => $tag->name, $page->tags->all())),
            $useText && $version?->uid === $page->current_version_uid ? $version?->extracted_text : null,
            $page->uid,
        );
    }
}
