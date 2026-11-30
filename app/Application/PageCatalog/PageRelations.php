<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Application\Audit\AuditLogger;
use App\Application\Events\DomainEventRecorder;
use App\Application\Mcp\McpRequestContext;
use App\Domain\DomainRuleViolation;
use App\Domain\Events\DomainEventType;
use App\Domain\PageCatalog\PageRelationState;
use App\Domain\PageCatalog\PageRelationType;
use App\Domain\PageCatalog\PageStatus;
use App\Models\Page;
use App\Models\PageRelation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class PageRelations
{
    public const int MAX_DECLARATIONS = 20;

    public function __construct(
        private PageAccess $access,
        private PageVersionChangeSummaryRules $textRules,
        private McpRequestContext $mcp,
        private DomainEventRecorder $events,
        private AuditLogger $audit,
    ) {
    }

    /**
     * Graph mutations take the graph lock before locking pages in UID order.
     * Call inside the caller's write transaction before publishing content.
     *
     * @param list<PageRelationDeclaration> $declarations
     * @return array<string, Page>
     */
    public function prepare(User $actor, array $declarations, ?string $sourceUid, ?string $parentUid = null): array
    {
        if ($declarations === []) {
            return [];
        }
        $this->lockGraph();
        $uids = array_column($declarations, 'targetUid');
        $pages = $this->lockPages(array_values(array_filter([...$uids, $sourceUid, $parentUid], is_string(...))));
        $this->access->flushCache();
        $seen = [];
        foreach ($declarations as $declaration) {
            $target = $pages[$declaration->targetUid] ?? null;
            if ($target === null || $target->status === PageStatus::Archived || !$this->access->canView($actor, $target)) {
                throw new DomainRuleViolation('A relation target is unavailable.');
            }
            if ($sourceUid === $target->uid) {
                throw new DomainRuleViolation('A page cannot relate to itself.');
            }
            $key = $declaration->type->value . ':' . $target->uid;
            if (isset($seen[$key])) {
                throw new DomainRuleViolation('The relation list contains a duplicate declaration.');
            }
            $seen[$key] = true;
            $this->textRules->normalize($declaration->note);
            if ($declaration->type === PageRelationType::Supersedes && $sourceUid !== null) {
                $this->ensureAcyclic($sourceUid, $target->uid);
            }
        }

        return $pages;
    }

    /**
     * @param list<PageRelationDeclaration> $declarations
     * @param array<string, Page> $pages
     * @return list<PageRelation>
     */
    public function persist(User $actor, Page $source, array $declarations, array $pages): array
    {
        $stored = [];
        foreach ($declarations as $declaration) {
            $target = $pages[$declaration->targetUid];
            $keys = ['source_page_uid' => $source->uid, 'target_page_uid' => $target->uid, 'type' => $declaration->type];
            $existing = PageRelation::query()->where($keys)->first();
            $targetVersion = $declaration->type === PageRelationType::DerivedFrom ? $target->current_version_uid : null;
            if ($existing !== null && $existing->note === $declaration->note && $existing->target_version_uid === $targetVersion) {
                $stored[] = $existing;
                continue;
            }
            if ($existing === null) {
                $existing = PageRelation::query()->forceCreate($keys + [
                    'state' => $declaration->type === PageRelationType::Supersedes ? PageRelationState::Proposed : PageRelationState::Confirmed,
                    'note' => $declaration->note,
                    'target_version_uid' => $targetVersion,
                    'proposed_by_user_uid' => $actor->uid,
                    'mcp_access_token_uid' => $this->mcp->accessTokenUid(),
                ]);
            } else {
                $existing->forceFill(['note' => $declaration->note, 'target_version_uid' => $targetVersion])->save();
            }
            $this->record($actor, $existing, DomainEventType::PageRelationDeclared, 'Page relation declared.', $existing->state->value);
            $stored[] = $existing;
        }

        return $stored;
    }

    public function lockGraph(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(720, 60931)');
    }

    /**
     * @param list<string> $uids
     * @return array<string, Page>
     */
    public function lockPages(array $uids): array
    {
        $pages = [];
        foreach (Page::query()->whereKey($uids)->orderBy('uid')->lockForUpdate()->get() as $page) {
            $pages[$page->uid] = $page;
        }

        return $pages;
    }

    public function ensureAcyclic(string $sourceUid, string $targetUid): void
    {
        $cycle = DB::scalar(<<<'SQL'
            WITH RECURSIVE successors(uid) AS (
                SELECT CAST(? AS char(26))
                UNION
                SELECT edge.source_page_uid FROM page_relations AS edge JOIN successors ON successors.uid = edge.target_page_uid
                WHERE edge.type = 'supersedes'
            ) SELECT EXISTS(SELECT 1 FROM successors WHERE uid = ?)
            SQL, [$sourceUid, $targetUid]);
        if ($cycle === true) {
            throw new DomainRuleViolation('The supplied supersession would create a cycle.');
        }
    }

    public function record(User $actor, PageRelation $relation, DomainEventType $type, string $summary, string $decision): void
    {
        $facts = [
            'relation_uid' => $relation->uid,
            'source_page_uid' => $relation->source_page_uid,
            'target_page_uid' => $relation->target_page_uid,
            'relation_type' => $relation->type->value,
            'decision' => $decision,
        ] + $this->mcp->auditMetadata();
        $event = $this->events->record($type, 'page', $relation->source_page_uid, $facts);
        $this->audit->record($event, $actor->uid, 'page_relation', $relation->uid, $type, $summary, $facts);
    }
}
