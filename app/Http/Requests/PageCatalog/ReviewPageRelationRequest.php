<?php

declare(strict_types=1);

namespace App\Http\Requests\PageCatalog;

use App\Http\Requests\AppFormRequest;

final class ReviewPageRelationRequest extends AppFormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:accept,reject,complements,conflicts_with,remove'],
            'snapshot' => ['nullable', 'alpha_num:ascii', 'size:64'],
            'workspace_uid' => ['nullable', 'ulid'],
            'token_uid' => ['nullable', 'ulid'],
        ];
    }
}
