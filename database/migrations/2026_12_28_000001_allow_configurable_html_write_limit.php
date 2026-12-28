<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class() extends Migration {
    public function up(): void
    {
        // Deployment-specific limits belong to the application. Retain the
        // absolute 64 MiB ceiling and the separate write <= read constraint.
        DB::statement(
            'ALTER TABLE installation_settings '
                . 'DROP CONSTRAINT installation_settings_content_http_envelope_check, '
                . 'ADD CONSTRAINT installation_settings_content_http_envelope_check '
                . 'CHECK (max_markdown_bytes <= 5242880 AND max_html_bytes <= 67108864)',
        );
    }

    public function down(): void
    {
        DB::table('installation_settings')->where('max_html_bytes', '>', 5242880)
            ->update(['max_html_bytes' => 5242880]);

        DB::statement(
            'ALTER TABLE installation_settings '
                . 'DROP CONSTRAINT installation_settings_content_http_envelope_check, '
                . 'ADD CONSTRAINT installation_settings_content_http_envelope_check '
                . 'CHECK (max_markdown_bytes <= 5242880 AND max_html_bytes <= 5242880)',
        );
    }
};
