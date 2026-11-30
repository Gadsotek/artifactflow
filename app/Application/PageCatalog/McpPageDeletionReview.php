<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Models\McpAccessToken;
use App\Models\McpPageDeletionRequest;
use App\Models\Page;

final readonly class McpPageDeletionReview
{
    public function __construct(
        public McpPageDeletionRequest $request,
        public Page $page,
        public McpAccessToken $token,
    ) {
    }
}
