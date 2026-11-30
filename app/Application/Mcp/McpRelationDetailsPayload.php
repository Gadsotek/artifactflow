<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Application\Mcp\Output\McpRelationDetails;
use App\Application\Mcp\Output\McpUntrustedText;
use App\Application\PageCatalog\PageRelationReadModel;
use App\Domain\PageCatalog\PageRelationState;
use App\Domain\PageCatalog\PageRelationType;
use App\Models\Page;
use App\Models\PageRelation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final readonly class McpRelationDetailsPayload
{
    public function __construct(private PageRelationReadModel $readModel)
    {
    }

    public function forPage(User $actor, Page $page, bool $withRelations = false): McpRelationDetails
    {
        $edges = PageRelation::query()->where(static fn (Builder $query): Builder => $query
            ->where('source_page_uid', $page->uid)->orWhere('target_page_uid', $page->uid))
            ->orderBy('uid')->limit(100)->get();
        $successor = $edges->isEmpty() ? null : $this->readModel->successor($actor, $page->uid);
        if ($edges->isEmpty()) {
            return new McpRelationDetails(null, 0, $withRelations ? [] : null, $withRelations && $page->is_hub);
        }

        $otherPages = $this->readModel->pages($actor, array_values($edges->map(
            static fn (PageRelation $edge): string => $edge->source_page_uid === $page->uid ? $edge->target_page_uid : $edge->source_page_uid,
        )->all()));
        $conflicts = [];
        $relations = [];
        $pendingIncoming = [];
        $pendingOutgoing = [];
        foreach ($edges as $edge) {
            $incoming = $edge->source_page_uid !== $page->uid;
            $other = $otherPages[$incoming ? $edge->source_page_uid : $edge->target_page_uid] ?? null;
            if ($other === null) {
                continue;
            }
            if ($successor === null && $edge->type === PageRelationType::ConflictsWith
                && !isset($conflicts[$other->uid]) && $this->readModel->successor($actor, $other->uid) === null) {
                $conflicts[$other->uid] = true;
            }
            if ($edge->type === PageRelationType::Supersedes && $edge->state === PageRelationState::Proposed) {
                if ($incoming && count($pendingIncoming) < 3) {
                    $pendingIncoming[] = ['page_uid' => $other->uid, 'direction' => 'incoming'];
                } elseif (!$incoming && count($pendingOutgoing) < 3) {
                    $pendingOutgoing[] = ['page_uid' => $other->uid, 'direction' => 'outgoing'];
                }
            }
            if ($withRelations) {
                $relations[] = [
                    'uid' => $edge->uid,
                    'page_uid' => $other->uid,
                    'title' => (new McpUntrustedText($other->title))->toWire(),
                    'type' => $edge->type->value,
                    'state' => $edge->state->value,
                    'direction' => $incoming ? 'incoming' : 'outgoing',
                    'proposed_at' => $edge->created_at->toISOString(),
                    'note' => $edge->note === null ? null : (new McpUntrustedText($edge->note))->toWire(),
                    'source_changed' => $edge->type === PageRelationType::DerivedFrom
                        && $edge->target_version_uid !== ($incoming ? $page->current_version_uid : $other->current_version_uid),
                ];
            }
        }

        return new McpRelationDetails(
            $successor,
            count($conflicts),
            $withRelations ? $relations : null,
            $withRelations && $page->is_hub,
            [...$pendingIncoming, ...$pendingOutgoing],
        );
    }
}
