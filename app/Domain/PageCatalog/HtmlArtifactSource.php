<?php

declare(strict_types=1);

namespace App\Domain\PageCatalog;

final class HtmlArtifactSource
{
    public static function hasHtmlOpening(string $source): bool
    {
        return preg_match('/\A(?:\xEF\xBB\xBF)?\s*<(?:!doctype\s+html|(?!svg\b|math\b)[a-z][a-z0-9-]*)(?=[\s\/>])/i', $source) === 1;
    }
}
