<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class() extends Migration {
    public function up(): void
    {
        DB::statement("ALTER TABLE pages ADD COLUMN stemmed_search_vector tsvector NOT NULL DEFAULT ''::tsvector");
        DB::statement('CREATE INDEX pages_stemmed_search_vector_gin_idx ON pages USING GIN (stemmed_search_vector)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE pages DROP COLUMN stemmed_search_vector');
    }
};
