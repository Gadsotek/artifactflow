<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\PageCatalog\McpPageDeletionApprovals;
use App\Domain\DomainRuleViolation;
use App\Http\Requests\PageCatalog\McpPageDeletionApprovalRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class McpPageDeletionApprovalController
{
    use Concerns\ResolvesAuthenticatedUser;

    public function show(Request $request, string $deletionRequest, McpPageDeletionApprovals $approvals): View
    {
        try {
            $review = $approvals->review($this->authenticatedUser($request), $deletionRequest);
        } catch (DomainRuleViolation) {
            abort(410, 'The deletion request has expired or the page has changed.');
        }

        return view('pages.deletion-approval', [
            'page' => $review->page,
            'requestUid' => $review->request->uid,
            'tokenName' => $review->token->name,
            'principalName' => $review->token->principal->name,
            'expiresAt' => $review->request->expires_at->utc()->format('Y-m-d H:i T'),
        ]);
    }

    public function store(McpPageDeletionApprovalRequest $request, string $deletionRequest, McpPageDeletionApprovals $approvals): RedirectResponse
    {
        try {
            $review = $approvals->review($this->authenticatedUser($request), $deletionRequest, $request->string('confirmation')->toString());
        } catch (DomainRuleViolation $error) {
            throw ValidationException::withMessages(['confirmation' => $error->getMessage()]);
        }

        return redirect()->route('pages.show', $review->page)->with('status', 'Permanent deletion authorized for this request.');
    }
}
