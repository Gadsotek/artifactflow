<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Identity\WorkspaceContext;
use App\Application\PageCatalog\PageRelationReviewQueue;
use App\Application\PageCatalog\ReviewPageRelation;
use App\Domain\DomainRuleViolation;
use App\Http\Requests\PageCatalog\PageRelationFiltersRequest;
use App\Http\Requests\PageCatalog\ReviewPageRelationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class PageRelationController
{
    use Concerns\ResolvesAuthenticatedUser;

    public function index(PageRelationFiltersRequest $request, PageRelationReviewQueue $queue, WorkspaceContext $workspaceContext): View
    {
        $actor = $this->authenticatedUser($request);
        $workspace = $request->filled('workspace_uid') ? $request->string('workspace_uid')->lower()->toString() : null;
        $token = $request->filled('token_uid') ? $request->string('token_uid')->lower()->toString() : null;
        $after = $request->filled('after') ? $request->string('after')->lower()->toString() : null;
        $before = $request->filled('before') ? $request->string('before')->lower()->toString() : null;

        return view('pages.relation-review', [
            'queue' => $queue->forActor($actor, $workspace, $token, $after, $before),
            'workspaces' => $workspaceContext->itemsFor($actor),
            'filters' => ['workspace_uid' => $workspace, 'token_uid' => $token],
            'hasCursor' => $before !== null || $after !== null,
        ]);
    }

    public function update(ReviewPageRelationRequest $request, string $relation, ReviewPageRelation $review): RedirectResponse
    {
        try {
            $review->handle(
                $this->authenticatedUser($request),
                $relation,
                $request->string('decision')->toString(),
                $request->filled('snapshot') ? $request->string('snapshot')->toString() : null,
            );
        } catch (DomainRuleViolation $error) {
            throw ValidationException::withMessages(['decision' => $error->getMessage()]);
        }

        return redirect()->route('pages.relations.index', array_filter($request->safe()->only(['workspace_uid', 'token_uid'])))
            ->with('status', 'Review saved.');
    }
}
