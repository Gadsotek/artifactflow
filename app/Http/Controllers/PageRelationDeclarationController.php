<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\PageCatalog\DeclarePageRelation;
use App\Application\PageCatalog\PageRelationDeclaration;
use App\Application\PageCatalog\PageRelationReadModel;
use App\Domain\DomainRuleViolation;
use App\Domain\PageCatalog\PageRelationState;
use App\Domain\PageCatalog\PageRelationType;
use App\Http\Requests\PageCatalog\DeclarePageRelationRequest;
use App\Http\Requests\PageCatalog\PageRelationDraftRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final readonly class PageRelationDeclarationController
{
    use Concerns\ResolvesAuthenticatedUser;

    public function __construct(private DeclarePageRelation $declarations, private PageRelationReadModel $read)
    {
    }

    public function create(PageRelationDraftRequest $request): View
    {
        $actor = $this->authenticatedUser($request);
        $source = null;
        if ($request->filled('source_page_uid')) {
            $source = $this->declarations->editableSource($actor, $request->string('source_page_uid')->lower()->toString());
            abort_if($source === null, 404);
        }
        $previousSource = $request->old('source_page_uid');
        if (is_string($previousSource) && Str::isUlid($previousSource)) {
            $source = $this->declarations->editableSource($actor, strtolower($previousSource));
        }

        $targetInput = $request->old('target_page_uid');
        $target = is_string($targetInput) && Str::isUlid($targetInput)
            ? ($this->read->pages($actor, [strtolower($targetInput)])[strtolower($targetInput)] ?? null) : null;

        return view('pages.relation-create', [
            'source' => $source,
            'target' => $target,
            'types' => PageRelationType::cases(),
        ]);
    }

    public function store(DeclarePageRelationRequest $request): RedirectResponse
    {
        try {
            $relation = $this->declarations->handle(
                $this->authenticatedUser($request),
                $request->string('source_page_uid')->lower()->toString(),
                new PageRelationDeclaration(
                    PageRelationType::from($request->string('type')->toString()),
                    $request->string('target_page_uid')->lower()->toString(),
                    $request->filled('note') ? $request->string('note')->toString() : null,
                ),
            );
        } catch (DomainRuleViolation $error) {
            throw ValidationException::withMessages(['relationship' => $error->getMessage()]);
        }

        if ($relation->state === PageRelationState::Proposed) {
            return redirect()->route('pages.relations.index')->with('status', 'Replacement proposed.');
        }

        return redirect()->route('pages.show', $relation->source_page_uid)->with('status', 'Relationship added.');
    }
}
