<?php

declare(strict_types=1);

namespace App\Http\Requests\PageCatalog;

use App\Http\Requests\AppFormRequest;

final class PageRelationFiltersRequest extends AppFormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'workspace_uid' => ['nullable', 'ulid'],
            'token_uid' => ['nullable', 'ulid'],
            'before' => ['nullable', 'ulid', 'prohibits:after'],
            'after' => ['nullable', 'ulid'],
        ];
    }
}
