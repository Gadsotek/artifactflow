<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\PageCatalog\PageRelationState;
use App\Domain\PageCatalog\PageRelationType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $uid
 * @property string $source_page_uid
 * @property string $target_page_uid
 * @property string|null $target_version_uid
 * @property PageRelationType $type
 * @property PageRelationState $state
 * @property string|null $note
 * @property string|null $mcp_access_token_uid
 * @property Carbon $created_at
 */
final class PageRelation extends Model
{
    use HasUlids;

    /** @var list<string> */
    protected $guarded = ['*'];
    protected $primaryKey = 'uid';

    /** @return array<string, class-string> */
    protected function casts(): array
    {
        return ['type' => PageRelationType::class, 'state' => PageRelationState::class];
    }
}
