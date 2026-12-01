<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\Input\McpSearchInput;
use App\Application\Mcp\McpPayloadEncoder;
use App\Application\Mcp\McpUntrustedFormat;
use App\Application\Mcp\McpWirePayload;
use App\Application\PageCatalog\PageSearchMatchMode;

final readonly class McpSearchPayload implements McpWirePayload
{
    /**
     * @param list<McpSearchResultView> $results
     */
    public function __construct(
        public array $results,
        public int $totalCount,
        public int $offset,
        private McpUntrustedFormat $format = McpUntrustedFormat::Wrapped,
        private bool $compact = false,
        private ?PageSearchMatchMode $matchMode = null,
        private ?string $spellingHint = null,
        private bool $includeRevisions = true,
        private int $responseBudgetBytes = McpSearchInput::DEFAULT_RESPONSE_BUDGET,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        $payload = [
            'prompt_read_first' => McpUntrustedText::PROMPT_READ_FIRST,
            'total_count' => $this->totalCount,
            'next_cursor' => null,
            'results' => [],
        ];
        if ($this->matchMode !== null) {
            $payload['match_mode'] = $this->matchMode->value;
        }
        if ($this->spellingHint !== null) {
            $payload['did_you_mean'] = (new McpUntrustedText($this->spellingHint))->toWire(false);
        }
        $wire = $this->format($payload);

        foreach ($this->results as $index => $result) {
            $candidate = $payload;
            $candidate['results'][] = $result->toWire(
                compact: $this->compact,
                includeRevisions: $this->includeRevisions,
                omitEmptyHierarchy: $this->format === McpUntrustedFormat::Declared,
            );
            $nextOffset = $this->offset + $index + 1;
            $candidate['next_cursor'] = $nextOffset < $this->totalCount ? (string) $nextOffset : null;

            $candidateWire = $this->format($candidate);

            if (strlen(json_encode($candidateWire, McpPayloadEncoder::JSON_FLAGS)) > $this->responseBudgetBytes) {
                if ($index === 0) {
                    // Keep the first match reachable even if its tags or hierarchy fill the budget.
                    $candidate['results'] = [$result->toWire(includeDetails: false, compact: $this->compact, includeRevisions: $this->includeRevisions)];
                    $wire = $this->format($candidate);
                }
                if ($this->format === McpUntrustedFormat::Declared) {
                    $wire['truncated'] = true;
                }

                break;
            }

            $payload = $candidate;
            $wire = $candidateWire;
        }

        return $wire;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function format(array $payload): array
    {
        $wire = McpDeclaredText::format($payload, $this->format, [
            'results[].title', 'results[].tags[]', 'results[].snippet', 'results[].workspace_path[]',
            'results[].hierarchy.parent.title', 'results[].hierarchy.ancestors[].title',
            'results[].category', 'results[].description', 'did_you_mean',
            'results[].superseded_by.title',
        ]);

        if ($this->format === McpUntrustedFormat::Declared) {
            $wire['truncated'] = false;
        }

        return $wire;
    }
}
