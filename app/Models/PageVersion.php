<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\PageCatalog\PageSecurityScanStatus;
use App\Domain\PageCatalog\PageVersionSource;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $uid
 * @property string $page_uid
 * @property int $version_number
 * @property string $content_storage_path
 * @property string $content_hash
 * @property int $byte_size
 * @property PageSecurityScanStatus $scan_status
 * @property list<array{severity: string, code: string, message: string}>|null $scan_findings
 * @property PageVersionSource $source
 * @property string|null $change_summary
 * @property string $created_by_user_uid
 * @property string|null $extracted_text
 * @property string|null $source_text
 * @property list<array{kind: string, ref?: string, version?: string, date?: string}>|null $grounding_sources
 * @property \Carbon\CarbonImmutable|null $grounding_verified_at
 * @property User $creator
 * @property PdfVersionFact|null $pdfFacts
 * @property XlsxVersionFact|null $xlsxFacts
 * @property DocxVersionFact|null $docxFacts
 * @property \Illuminate\Database\Eloquent\Collection<int, PageVersionDerivative> $derivatives
 */
final class PageVersion extends Model
{
    /** @use HasFactory<\Database\Factories\PageVersionFactory> */
    use HasFactory;
    use HasUlids;

    protected $primaryKey = 'uid';

    /**
     * Immutable version content and scan metadata are persisted only by page
     * versioning use cases.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'byte_size' => 'integer',
            'scan_status' => PageSecurityScanStatus::class,
            'scan_findings' => 'array',
            'source' => PageVersionSource::class,
            'grounding_sources' => 'array',
            'grounding_verified_at' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_uid', 'uid');
    }

    /**
     * @return BelongsTo<Page, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_uid', 'uid');
    }

    /**
     * @return HasOne<PdfVersionFact, $this, PdfVersionFact|null>
     */
    public function pdfFacts(): HasOne
    {
        return $this->hasOne(PdfVersionFact::class, 'page_version_uid', 'uid');
    }

    /**
     * @return HasOne<XlsxVersionFact, $this, XlsxVersionFact|null>
     */
    public function xlsxFacts(): HasOne
    {
        return $this->hasOne(XlsxVersionFact::class, 'page_version_uid', 'uid');
    }

    /** @return HasOne<DocxVersionFact, $this, DocxVersionFact|null> */
    public function docxFacts(): HasOne
    {
        return $this->hasOne(DocxVersionFact::class, 'page_version_uid', 'uid');
    }

    /**
     * @return HasMany<PageVersionDerivative, $this>
     */
    public function derivatives(): HasMany
    {
        return $this->hasMany(PageVersionDerivative::class, 'page_version_uid', 'uid');
    }
}
