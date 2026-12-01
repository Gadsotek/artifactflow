<?php

declare(strict_types=1);

namespace App\Application\Mcp;

use App\Application\PageCatalog\ImageArtifactLimits;
use App\Application\PageCatalog\RasterImageInspector;
use App\Domain\DomainRuleViolation;

/**
 * Strict JSON/Base64 adapter in front of the existing raster upload boundary.
 * It never logs or reflects submitted encoded or decoded image data.
 */
final readonly class McpImageUpload
{
    public function __construct(
        private ImageArtifactLimits $limits,
        private RasterImageInspector $inspector,
    ) {
    }

    public function decode(string $encoded, string $declaredMediaType): string
    {
        $decoded = McpBase64Upload::decode($encoded, 'image_base64', $this->limits->maxUploadBytes());

        $image = $this->inspector->inspectUpload($decoded);

        if ($image->mediaType !== $declaredMediaType) {
            throw new DomainRuleViolation('Declared image media type does not match the uploaded image.');
        }

        return $decoded;
    }
}
