<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        Schema::create('mcp_page_deletion_requests', static function (Blueprint $table): void {
            $table->ulid('uid')->primary();
            $table->foreignUlid('page_uid')->references('uid')->on('pages')->cascadeOnDelete();
            $table->foreignUlid('token_uid')->references('uid')->on('mcp_access_tokens')->cascadeOnDelete();
            // Capture the workspace at request time. A later page move
            // invalidates approval without also updating this snapshot.
            $table->ulid('page_workspace_uid');
            $table->ulid('version_uid')->nullable();
            $table->unsignedBigInteger('metadata_revision');
            $table->unsignedBigInteger('preview_access_revision');
            $table->string('page_status', 24);
            $table->foreignUlid('approved_by_user_uid')->nullable()->references('uid')->on('users')->nullOnDelete();
            $table->timestampTz('expires_at');
            $table->unique(['page_uid', 'token_uid']);
            $table->index('token_uid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_page_deletion_requests');
    }
};
