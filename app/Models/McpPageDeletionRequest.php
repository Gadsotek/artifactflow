<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\PageCatalog\PageStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $uid
 * @property string $page_uid
 * @property string $token_uid
 * @property string $page_workspace_uid
 * @property string|null $version_uid
 * @property int $metadata_revision
 * @property int $preview_access_revision
 * @property PageStatus $page_status
 * @property string|null $approved_by_user_uid
 * @property Carbon $expires_at
 */
final class McpPageDeletionRequest extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $primaryKey = 'uid';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'metadata_revision' => 'integer',
            'preview_access_revision' => 'integer',
            'page_status' => PageStatus::class,
            'expires_at' => 'datetime',
        ];
    }
}
