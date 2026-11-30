<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class() extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE passages ADD COLUMN stemmed_search_vector tsvector GENERATED ALWAYS AS (
                setweight(jsonb_to_tsvector('english'::regconfig, heading_path, '["string"]'::jsonb), 'A') ||
                setweight(to_tsvector('english'::regconfig, excerpt), 'B')
            ) STORED
            SQL);
        DB::statement('CREATE INDEX passages_stemmed_search_vector_gin ON passages USING gin (stemmed_search_vector)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE passages DROP COLUMN stemmed_search_vector');
    }
};
