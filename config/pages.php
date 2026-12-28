<?php

declare(strict_types=1);

return [
    'supersession_deprecates' => (bool) env('PAGE_SUPERSESSION_DEPRECATES', true),
    'mcp_self_confirm_supersession' => (bool) env('PAGE_MCP_SELF_CONFIRM_SUPERSESSION', false),
    'search_query_aliases' => env('PAGE_SEARCH_QUERY_ALIASES', ''),
    'max_markdown_bytes' => (int) env('PAGE_MARKDOWN_MAX_BYTES', 5 * 1024 * 1024),
    'max_html_bytes' => env('PAGE_HTML_MAX_BYTES', 5 * 1024 * 1024),
    'caddy_max_body' => env('CADDY_MAX_BODY', '25MB'),
    'draft_preview_max_body' => env('ARTIFACT_DRAFT_PREVIEW_MAX_BODY', '6MB'),
    'max_image_bytes' => (int) env('PAGE_IMAGE_MAX_BYTES', 5 * 1024 * 1024),
    'max_image_pixels' => (int) env('PAGE_IMAGE_MAX_PIXELS', 16 * 1024 * 1024),
    'max_image_dimension' => (int) env('PAGE_IMAGE_MAX_DIMENSION', 16384),
    'artifact_max_bytes' => (int) env('ARTIFACT_MAX_BYTES', 10 * 1024 * 1024),
    'max_workspace_storage_bytes' => (int) env('PAGE_WORKSPACE_MAX_STORAGE_BYTES', 1024 * 1024 * 1024),
    'max_page_storage_bytes' => (int) env('PAGE_MAX_PAGE_STORAGE_BYTES', 100 * 1024 * 1024),
    'max_page_versions' => (int) env('PAGE_MAX_PAGE_VERSIONS', 200),
    'max_tags_per_page' => (int) env('PAGE_MAX_TAGS_PER_PAGE', 25),
    'workspace_invitation_ttl_days' => (int) env('WORKSPACE_INVITATION_TTL_DAYS', 7),
    'workspace_rename_cooldown_seconds' => (int) env('WORKSPACE_RENAME_COOLDOWN_SECONDS', 60),
];
