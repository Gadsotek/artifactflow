<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Application\Mcp\Output\McpVersionHistoryPayload;
use App\Models\Page;
use App\Models\User;

final readonly class McpListVersionsTool
{
    public const int DEFAULT_LIMIT = 10;
    public const int MAX_LIMIT = 20;

    public function __construct(private McpPageResolver $pages)
    {
    }

    public function handle(User $actor, string $pageUid, int $offset, int $limit, McpUntrustedFormat $format): McpToolResult
    {
        $page = $this->pages->viewablePage($actor, $pageUid);
        if (!$page instanceof Page) {
            return McpToolResult::notFound();
        }

        $rows = $page->versions()->orderByDesc('version_number')->offset($offset)->limit($limit + 1)
            ->get(['uid', 'version_number', 'source', 'change_summary', 'created_at']);

        return McpToolResult::success(new McpVersionHistoryPayload(
            $page->uid,
            $page->current_version_uid,
            array_values($rows->take($limit)->all()),
            $rows->count() > $limit ? (string) ($offset + $limit) : null,
            $format,
        ));
    }
}
