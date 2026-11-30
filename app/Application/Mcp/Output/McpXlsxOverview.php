<?php

declare(strict_types=1);

namespace App\Application\Mcp\Output;

use RuntimeException;

/** A read projection of a canonical, already validated XLSX manifest. */
final readonly class McpXlsxOverview
{
    public const int SAMPLE_CELLS_PER_SHEET = 12;

    /**
     * @param list<array{name: array<string, string>, row_extent: int, column_extent: int}> $sheets
     */
    private function __construct(public array $sheets, public ?McpUntrustedText $sample)
    {
    }

    public static function fromManifest(string $manifest, bool $includeSample): self
    {
        $decoded = json_decode($manifest, true, 32, JSON_THROW_ON_ERROR);
        $worksheets = is_array($decoded) ? ($decoded['sheets'] ?? null) : null;
        if (!is_array($worksheets)) {
            throw new RuntimeException('Stored XLSX manifest has invalid worksheets.');
        }
        $sheets = [];
        $sample = [];
        foreach ($worksheets as $sheet) {
            if (!is_array($sheet)
                || !is_string($sheet['name'] ?? null)
                || !is_int($sheet['rowExtent'] ?? null)
                || !is_int($sheet['columnExtent'] ?? null)
                || !is_array($sheet['cells'] ?? null)) {
                throw new RuntimeException('Stored XLSX manifest has an invalid worksheet.');
            }
            $sheets[] = [
                'name' => (new McpUntrustedText($sheet['name']))->toWire(),
                'row_extent' => $sheet['rowExtent'],
                'column_extent' => $sheet['columnExtent'],
            ];
            if (!$includeSample) {
                continue;
            }
            $sample[] = '[' . $sheet['name'] . ']';
            foreach (array_slice($sheet['cells'], 0, self::SAMPLE_CELLS_PER_SHEET) as $cell) {
                if (is_array($cell) && is_string($cell['coordinate'] ?? null) && is_string($cell['display'] ?? null)) {
                    $sample[] = $cell['coordinate'] . ' ' . mb_substr($cell['display'], 0, 160);
                }
            }
        }

        return new self($sheets, $includeSample ? new McpUntrustedText(implode("\n", $sample)) : null);
    }
}
