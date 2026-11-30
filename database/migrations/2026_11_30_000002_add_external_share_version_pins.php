<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        Schema::table('external_shares', function (Blueprint $table): void {
            // Keep the pin when retention prunes its version, so it never becomes a live link.
            $table->ulid('pinned_version_uid')->nullable();
        });
    }

    public function down(): void
    {
        // Removing the column would make a previously pinned link follow the live page.
        \Illuminate\Support\Facades\DB::table('external_shares')->whereNotNull('pinned_version_uid')->delete();
        Schema::table('external_shares', function (Blueprint $table): void {
            $table->dropColumn('pinned_version_uid');
        });
    }
};
