<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Domain\PageCatalog\PageStatus;
use App\Models\Page;
use App\Models\PageRelation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final readonly class DeclarePageRelation
{
    public function __construct(private PageAccess $access, private PageRelations $relations)
    {
    }

    public function editableSource(User $actor, string $uid): ?Page
    {
        $page = Page::query()->find($uid);

        return $page !== null && $this->canDeclare($actor, $page) ? $page : null;
    }

    public function handle(User $actor, string $sourceUid, PageRelationDeclaration $declaration): PageRelation
    {
        if ($this->editableSource($actor, $sourceUid) === null) {
            throw (new AuthorizationException())->asNotFound();
        }

        return DB::transaction(function () use ($actor, $sourceUid, $declaration): PageRelation {
            $pages = $this->relations->prepare($actor, [$declaration], $sourceUid);
            $source = $pages[$sourceUid] ?? null;
            if ($source === null || !$this->canDeclare($actor, $source)) {
                throw (new AuthorizationException())->asNotFound();
            }

            return $this->relations->persist($actor, $source, [$declaration], $pages)[0];
        });
    }

    private function canDeclare(User $actor, Page $page): bool
    {
        return !$actor->is_service_account
            && $page->status !== PageStatus::Archived
            && $this->access->canEdit($actor, $page);
    }
}
