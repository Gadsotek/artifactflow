<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use App\Application\Mcp\McpWirePayload;
use App\Models\Page;

final readonly class McpRelationDetails implements McpWirePayload
{
    /**
     * @param list<array<string, mixed>>|null $relations
     * @param list<array{page_uid: string, direction: 'incoming'|'outgoing'}> $pending
     */
    public function __construct(
        private ?Page $successor,
        private int $openConflicts,
        private ?array $relations = null,
        private bool $hub = false,
        private array $pending = [],
    ) {
    }

    /** @return array{pending_supersede?: list<array{page_uid: string, direction: 'incoming'|'outgoing'}>} */
    public function pendingWire(): array
    {
        return $this->pending === [] ? [] : ['pending_supersede' => $this->pending];
    }

    /** @return array<string, mixed> */
    public function toWire(bool $includeNotice = true): array
    {
        $wire = [
            'superseded_by' => $this->successor === null ? null : [
                'uid' => $this->successor->uid,
                'title' => (new McpUntrustedText($this->successor->title))->toWire($includeNotice),
            ],
            'open_conflicts' => $this->openConflicts,
        ];
        if ($this->relations !== null) {
            $wire['relations'] = $this->relations;
            if ($this->hub) {
                $groups = [];
                foreach ($this->relations as $relation) {
                    $type = $relation['type'] ?? null;
                    if (is_string($type)) {
                        $groups[$type][] = $relation;
                    }
                }
                $wire['relations_by_type'] = $groups;
            }
        }

        return $wire;
    }
}
