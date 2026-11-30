<?php

declare(strict_types=1);

namespace App\Http\Requests\PageCatalog;

use App\Domain\PageCatalog\PageRelationType;
use App\Http\Requests\AppFormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

final class DeclarePageRelationRequest extends AppFormRequest
{
    /** @return array<string, list<string|Enum>> */
    public function rules(): array
    {
        return [
            'source_page_uid' => ['required', 'ulid'],
            'target_page_uid' => ['required', 'ulid'],
            'type' => ['required', Rule::enum(PageRelationType::class)],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
