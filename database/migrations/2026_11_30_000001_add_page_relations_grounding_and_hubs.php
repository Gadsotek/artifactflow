<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        Schema::table('page_versions', function (Blueprint $table): void {
            $table->jsonb('grounding_sources')->nullable();
            $table->date('grounding_verified_at')->nullable();
        });
        Schema::table('pages', function (Blueprint $table): void {
            $table->boolean('is_hub')->default(false);
            $table->string('hub_scope', 12)->default('workspace');
        });
        DB::statement("ALTER TABLE pages ADD CONSTRAINT pages_hub_scope_check CHECK (hub_scope IN ('workspace', 'category'))");
        DB::statement("CREATE UNIQUE INDEX pages_workspace_hub_unique ON pages (workspace_uid) WHERE is_hub AND hub_scope = 'workspace' AND status <> 'archived'");
        DB::statement("CREATE UNIQUE INDEX pages_category_hub_unique ON pages (category_uid) WHERE is_hub AND hub_scope = 'category' AND status <> 'archived'");
        Schema::create('page_relations', function (Blueprint $table): void {
            $table->ulid('uid')->primary();
            $table->foreignUlid('source_page_uid')->constrained('pages', 'uid')->cascadeOnDelete();
            $table->foreignUlid('target_page_uid')->constrained('pages', 'uid')->cascadeOnDelete();
            $table->ulid('target_version_uid')->nullable();
            $table->string('type', 20);
            $table->string('state', 12);
            $table->string('note', 255)->nullable();
            $table->foreignUlid('proposed_by_user_uid')->nullable()->constrained('users', 'uid')->nullOnDelete();
            $table->foreignUlid('mcp_access_token_uid')->nullable()->constrained('mcp_access_tokens', 'uid')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['source_page_uid', 'target_page_uid', 'type'], 'page_relations_identity_unique');
            $table->index(['target_page_uid', 'type', 'state']);
            $table->index(['state', 'created_at']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE page_relations ADD CONSTRAINT page_relations_valid CHECK (
                source_page_uid <> target_page_uid
                AND type IN ('supersedes', 'complements', 'conflicts_with', 'derived_from')
                AND (state = 'confirmed' OR (state = 'proposed' AND type = 'supersedes'))
            )
            SQL);
        DB::statement("CREATE UNIQUE INDEX page_relations_confirmed_successor_unique ON page_relations (target_page_uid) WHERE type = 'supersedes' AND state = 'confirmed'");
    }

    public function down(): void
    {
        Schema::dropIfExists('page_relations');
        Schema::table('pages', function (Blueprint $table): void {
            $table->dropColumn(['is_hub', 'hub_scope']);
        });
        Schema::table('page_versions', function (Blueprint $table): void {
            $table->dropColumn(['grounding_sources', 'grounding_verified_at']);
        });
    }
};
