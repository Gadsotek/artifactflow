<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Domain\PageCatalog\InvalidPageStatusTransition;
use App\Domain\PageCatalog\PageStatus;
use App\Models\User;

final readonly class ChangePageEditorialStatus
{
    public function __construct(
        private MarkPageApproved $approve,
        private DeprecatePage $deprecate,
        private RestoreDeprecatedPage $restoreDraft,
    ) {
    }

    public function handle(User $actor, string $pageUid, PageStatus $status): void
    {
        match ($status) {
            PageStatus::Approved => $this->approve->handle($actor, new MarkPageApprovedCommand($pageUid)),
            PageStatus::Deprecated => $this->deprecate->handle($actor, new DeprecatePageCommand($pageUid), allowDraft: true),
            PageStatus::Draft => $this->restoreDraft->handle($actor, new RestoreDeprecatedPageCommand($pageUid)),
            PageStatus::Archived => throw new InvalidPageStatusTransition('Archiving requires page administration.'),
        };
    }
}
