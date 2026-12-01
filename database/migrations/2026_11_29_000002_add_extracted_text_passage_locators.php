<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class() extends Migration {
    public function up(): void
    {
        $this->replaceLocatorConstraint("'markdown_source', 'html_source_ranges', 'extracted_text'");
    }

    public function down(): void
    {
        $documents = DB::table('page_versions')->join('pages', 'pages.uid', '=', 'page_versions.page_uid')
            ->whereIn('pages.type', ['pdf', 'docx'])->select('page_versions.uid');
        DB::table('passage_sets')->whereIn('page_version_uid', $documents)->delete();
        DB::table('passage_index_failures')->whereIn('page_version_uid', $documents)->delete();
        $this->replaceLocatorConstraint("'markdown_source', 'html_source_ranges'");
    }

    private function replaceLocatorConstraint(string $kinds): void
    {
        DB::statement(<<<SQL
            ALTER TABLE passages DROP CONSTRAINT passages_evidence_check,
            ADD CONSTRAINT passages_evidence_check CHECK (
                ordinal BETWEEN 0 AND 255 AND octet_length(excerpt) BETWEEN 1 AND 4096
                AND jsonb_typeof(heading_path) = 'array'
                AND COALESCE(source_locator->>'kind', '') IN ($kinds)
            )
            SQL);
    }
};
