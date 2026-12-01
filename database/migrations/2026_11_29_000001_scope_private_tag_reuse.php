<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        Schema::table('tags', function (Blueprint $table): void {
            $table->foreignUlid('authority_workspace_uid')->nullable()->constrained('workspaces', 'uid')->nullOnDelete();
            $table->dropUnique('tags_slug_unique');
            $table->unique(['slug', 'authority_workspace_uid', 'created_by_user_uid'], 'tags_authority_slug_unique');
            $table->index('authority_workspace_uid');
        });
    }

    public function down(): void
    {
        // PostgreSQL refuses this rollback if distinct identities now share a slug.
        // Never merge their page attachments to satisfy the old constraint.
        Schema::table('tags', function (Blueprint $table): void {
            $table->unique('slug');
            $table->dropUnique('tags_authority_slug_unique');
            $table->dropConstrainedForeignId('authority_workspace_uid');
        });
    }
};
