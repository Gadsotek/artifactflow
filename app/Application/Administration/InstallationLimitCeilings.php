<?php

declare(strict_types=1);

namespace App\Application\Administration;

final class InstallationLimitCeilings
{
    // Markdown and image writes retain their fixed ceiling. HTML is bounded
    // by the operator's PAGE_HTML_MAX_BYTES and the shared read ceiling.
    public const int CONTENT_BYTES = 5 * 1024 * 1024;
    public const int ARTIFACT_READ_BYTES = 64 * 1024 * 1024;
    public const int WORKSPACE_STORAGE_BYTES = 10 * 1024 * 1024 * 1024;
    public const int PAGE_STORAGE_BYTES = 1024 * 1024 * 1024;
    public const int PAGE_VERSIONS = 1000000;
    public const int TAGS_PER_PAGE = 1000000;
    public const int EXTERNAL_SHARE_EXPIRY_DAYS = 30;
    public const int EXTERNAL_SHARE_EXPIRY_HOURS = 720;
    public const int MCP_TOKEN_TTL_DAYS = 365;
}
