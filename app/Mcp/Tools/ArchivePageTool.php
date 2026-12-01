<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Mcp\McpAccessTokenIssuer;
use App\Application\Mcp\McpToolArguments;
use App\Application\Mcp\McpToolErrorMapper;
use App\Application\Mcp\McpToolResult;
use App\Application\Mcp\Output\McpOperationReceipt;
use App\Application\PageCatalog\ArchivePage;
use App\Application\PageCatalog\ArchivePageCommand;
use App\Application\PageCatalog\UnarchivePage;
use App\Application\PageCatalog\UnarchivePageCommand;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('archive_page')]
#[Description('Archive an owned page using mcp:archive. Set archived: false to restore it to draft. Obtain user consent before setting confirmed: true.')]
final class ArchivePageTool extends ArtifactFlowTool
{
    /** @return array<string, \Illuminate\JsonSchema\Types\Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'page_uid' => $schema->string()->required(),
            'archived' => $schema->boolean()->default(true),
            'confirmed' => $schema->boolean()->required(),
        ];
    }

    public function handle(Request $request, ArchivePage $archive, UnarchivePage $restore, McpToolErrorMapper $errors): Response|ResponseFactory
    {
        return $this->invoke(
            $request,
            McpAccessTokenIssuer::SCOPE_ARCHIVE,
            true,
            static function (User $actor, McpAccessToken $token, McpToolArguments $arguments) use ($archive, $restore, $errors): McpToolResult {
                $uid = $arguments->requiredUid('page_uid');
                $confirmed = $arguments->bool('confirmed', false);
                $archived = $arguments->bool('archived', true);

                return $errors->guard(static function () use ($archive, $restore, $actor, $uid, $confirmed, $archived): McpToolResult {
                    $page = $archived
                        ? $archive->handle($actor, new ArchivePageCommand($uid, $confirmed), forMcp: true)
                        : $restore->handle($actor, new UnarchivePageCommand($uid, $confirmed), forMcp: true);

                    return McpToolResult::success(new McpOperationReceipt(['uid' => $page->uid, 'status' => $page->status->value]));
                });
            }
        );
    }
}
