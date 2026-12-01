<?php

declare(strict_types=1);

namespace App\Http\Requests\PageCatalog;

use App\Http\Requests\AppFormRequest;

final class McpPageDeletionApprovalRequest extends AppFormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['confirmation' => ['required', 'string', 'max:255']];
    }
}
