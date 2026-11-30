<?php

declare(strict_types=1);

namespace App\Application\PassageRetrieval;

use App\Domain\PageCatalog\PageContentEncoding;

final readonly class ExtractedTextPassages
{
    private const int WINDOW_BYTES = 1_024;

    public function extract(string $text, bool $limited): PassageExtraction
    {
        $collector = new PassageCollector();
        if (!PageContentEncoding::isStorable($text)) {
            $collector->markLimited();

            return $collector->result();
        }
        if ($limited) {
            $collector->markLimited();
        }

        $length = strlen($text);
        for ($offset = 0; $offset < $length && $collector->advance(); $offset += strlen($window)) {
            $window = mb_strcut($text, $offset, self::WINDOW_BYTES, 'UTF-8');
            if ($offset + strlen($window) < $length) {
                $lineEnd = strrpos($window, "\n");
                $break = $lineEnd !== false && $lineEnd >= self::WINDOW_BYTES / 2 ? $lineEnd : strrpos($window, ' ');
                if ($break !== false && $break >= self::WINDOW_BYTES / 2) {
                    $window = substr($window, 0, $break + 1);
                }
            }
            $leftTrimmed = ltrim($window);
            $excerpt = rtrim($leftTrimmed);
            if ($excerpt === '') {
                continue;
            }
            $start = $offset + strlen($window) - strlen($leftTrimmed);
            $collector->add(new SourcePassage([], $excerpt, [
                'kind' => 'extracted_text',
                'start_byte' => $start,
                'end_byte' => $start + strlen($excerpt),
            ]));
        }

        return $collector->result();
    }
}
