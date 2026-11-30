<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpPayloadEncoder;

use App\Application\Mcp\McpUntrustedFormat;
use App\Application\Mcp\McpWirePayload;
use App\Application\Provenance\VersionGrounding;
use App\Models\IndexedPassage;
use App\Models\Page;
use App\Models\PageVersion;
use Illuminate\Support\Str;
use LogicException;

final class McpPassageResults implements McpWirePayload
{
    private const int MAX_BYTES = 65_536;
    /** @var list<array<string, mixed>> */
    private array $results = [];
    private int $bytes;

    public function __construct(
        private readonly int $queryTermCount,
        private readonly McpUntrustedFormat $format = McpUntrustedFormat::Wrapped,
        private readonly bool $includeLocator = true,
    ) {
        $this->bytes = strlen(json_encode($this->toWire(), McpPayloadEncoder::JSON_FLAGS));
    }

    public function tryAppend(Page $page, PageVersion $version, IndexedPassage $passage, bool $limited, ?McpWorkspacePath $workspace = null, ?int $matchedTerms = null, ?McpRelationDetails $relations = null, ?VersionGrounding $grounding = null): bool
    {
        $appUrl = config('app.url');
        if (!is_string($appUrl) || $appUrl === '') {
            throw new LogicException('Passage citations require an application URL.');
        }
        $hit = [
            'page_uid' => $page->uid,
            'version_uid' => $version->uid,
            'version_number' => $version->version_number,
            'type' => $page->type->value,
            'status' => $page->status->value,
            'title' => (new McpUntrustedText($page->title))->toWire(),
            'heading_path' => array_map(static fn (string $heading): array => (new McpUntrustedText($heading))->toWire(), $passage->heading_path),
            'excerpt' => (new McpUntrustedText($passage->excerpt))->toWire(),
            'citation_url' => rtrim($appUrl, '/') . route('pages.versions.show', ['page' => $page->uid, 'version' => $version->uid], absolute: false),
            'index_limited' => $limited,
        ];
        if ($this->includeLocator) {
            $hit['source_locator'] = $passage->source_locator;
        }
        if ($matchedTerms !== null) {
            $hit['matched_term_count'] = $matchedTerms;
        }
        if ($page->document_date !== null) {
            $hit['document_date'] = $page->document_date->toDateString();
        }
        if ($page->category !== null) {
            $hit['category'] = (new McpUntrustedText($page->category->name))->toWire();
            $hit['category_uid'] = $page->category_uid;
        }
        if ($page->description !== null) {
            $hit['description'] = (new McpUntrustedText(Str::limit($page->description, 180)))->toWire();
        }
        if ($workspace !== null) {
            $hit += $workspace->toWire();
        }
        if ($relations !== null) {
            $hit += $relations->toWire() + $relations->pendingWire();
            $hit['grounding'] = $grounding?->summary();
        }

        $bytes = $this->format === McpUntrustedFormat::Declared
            ? strlen(json_encode($this->format([...$this->results, $hit]), McpPayloadEncoder::JSON_FLAGS))
            : $this->bytes + strlen(json_encode($hit, McpPayloadEncoder::JSON_FLAGS)) + ($this->results === [] ? 0 : 1);
        if ($bytes > self::MAX_BYTES) {
            return false;
        }
        $this->results[] = $hit;
        $this->bytes = $bytes;

        return true;
    }

    public function count(): int
    {
        return count($this->results);
    }

    /** @return array<string, mixed> */
    public function toWire(): array
    {
        return $this->format($this->results);
    }

    /**
     * @param list<array<string, mixed>> $results
     * @return array<string, mixed>
     */
    private function format(array $results): array
    {
        return McpDeclaredText::format(['query_term_count' => $this->queryTermCount, 'results' => $results], $this->format, [
            'results[].title', 'results[].heading_path[]', 'results[].excerpt', 'results[].workspace_path[]',
            'results[].category', 'results[].description',
            'results[].superseded_by.title',
        ]);
    }
}
