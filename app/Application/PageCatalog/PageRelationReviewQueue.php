<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Application\Provenance\VersionGrounding;
use App\Domain\PageCatalog\PageRelationState;
use App\Models\Page;
use App\Models\PageRelation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final readonly class PageRelationReviewQueue
{
    private const int PAGE_SIZE = 12;

    public function __construct(private PageRelationReadModel $read, private ReviewPageRelation $review)
    {
    }

    public function forActor(User $actor, ?string $workspaceUid, ?string $tokenUid, ?string $after, ?string $before): PageRelationReviewPage
    {
        $query = $this->read->visibleRelations($actor, PageRelationState::Proposed);
        if ($workspaceUid !== null) {
            $query->whereIn('target_page_uid', Page::query()->where('workspace_uid', $workspaceUid)->select('uid'));
        }
        if ($tokenUid !== null) {
            $query->where('mcp_access_token_uid', $tokenUid);
        }
        if ($before !== null) {
            $query->where('uid', '<', $before);
        } elseif ($after !== null) {
            $query->where('uid', '>', $after);
        }
        $relations = $before === null ? $query->lazyById(40, 'uid') : $query->lazyByIdDesc(40, 'uid');
        $items = [];
        $hasMore = false;
        foreach ($relations as $relation) {
            $pages = $this->read->pages($actor, [$relation->source_page_uid, $relation->target_page_uid]);
            $source = $pages[$relation->source_page_uid] ?? null;
            $target = $pages[$relation->target_page_uid] ?? null;
            if ($source === null || $target === null || !$this->review->allowed($actor, $relation, $source, $target)) {
                continue;
            }
            if (count($items) === self::PAGE_SIZE) {
                $hasMore = true;
                break;
            }
            $items[] = [
                'relation' => $relation,
                'source' => $source,
                'target' => $target,
                'sourceGrounding' => VersionGrounding::forVersion($source->currentVersion()->first()),
                'targetGrounding' => VersionGrounding::forVersion($target->currentVersion()->first()),
                'snapshot' => ReviewPageRelation::snapshot($relation, $source, $target),
            ];
        }
        if ($before !== null) {
            $items = array_reverse($items);
        }
        $previous = $after !== null || ($before !== null && $hasMore);
        $next = $before !== null || $hasMore;

        return new PageRelationReviewPage(
            $items,
            $previous ? ($items[0]['relation']->uid ?? null) : null,
            $next ? (($items[count($items) - 1]['relation'] ?? null)?->uid) : null,
        );
    }

    /** @return list<array{relation: PageRelation, related: Page, label: string, canRemove: bool}> */
    public function onPage(User $actor, Page $page): array
    {
        $rows = PageRelation::query()->where(static fn (Builder $query): Builder => $query
            ->where('source_page_uid', $page->uid)->orWhere('target_page_uid', $page->uid))->orderBy('uid')->limit(50)->get();
        $pages = $this->read->pages($actor, array_values($rows->map(
            static fn (PageRelation $row): string => $row->source_page_uid === $page->uid ? $row->target_page_uid : $row->source_page_uid,
        )->all()));
        $items = [];
        foreach ($rows as $row) {
            $outgoing = $row->source_page_uid === $page->uid;
            $other = $pages[$outgoing ? $row->target_page_uid : $row->source_page_uid] ?? null;
            if ($other !== null) {
                $items[] = [
                    'relation' => $row,
                    'related' => $other,
                    'label' => $outgoing ? $row->type->label() : $row->type->inverseLabel(),
                    'canRemove' => $this->review->allowed(
                        $actor,
                        $row,
                        $outgoing ? $page : $other,
                        $outgoing ? $other : $page,
                    ),
                ];
            }
        }

        return $items;
    }
}
