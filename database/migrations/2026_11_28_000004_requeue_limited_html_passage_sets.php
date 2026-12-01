<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class() extends Migration {
    public function up(): void
    {
        // Previous extractors marked column-header tables without row headers as
        // limited. Requeue current HTML projections without changing retained bytes.
        DB::table('passage_sets')->where('outcome', 'limited')->whereIn(
            'page_version_uid',
            DB::table('pages')->select('current_version_uid')->where('type', 'html_artifact')->whereNotNull('current_version_uid'),
        )->delete();
    }

    public function down(): void
    {
        // Evidence is derived from retained source and repopulated by reconciliation.
    }
};
