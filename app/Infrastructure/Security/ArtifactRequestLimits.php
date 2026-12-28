<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Administration\InstallationLimitCeilings;
use App\Application\Administration\InstallationLimitValues;
use App\Application\Mcp\McpBase64Upload;
use App\Application\PageCatalog\DocxProcessorConfiguration;
use App\Application\PageCatalog\PdfProcessorConfiguration;
use App\Application\PageCatalog\PositiveIntegerConfiguration;
use App\Application\PageCatalog\XlsxProcessorConfiguration;
use Illuminate\Contracts\Config\Repository;

final readonly class ArtifactRequestLimits
{
    // Reserve room for multipart headers, form fields or the MCP request envelope.
    private const int REQUEST_OVERHEAD_BYTES = 64 * 1024;

    public function __construct(
        private string $upload,
        private string $post,
        private string $normalBody,
        private string $draftBody,
    ) {
    }

    public static function configurationProblem(Repository $config, ?InstallationLimitValues $installation = null): ?string
    {
        $html = $installation->maxHtmlBytes ?? PositiveIntegerConfiguration::tryFrom($config->get('pages.max_html_bytes'));
        $markdown = $installation->maxMarkdownBytes ?? PositiveIntegerConfiguration::tryFrom($config->get('pages.max_markdown_bytes'));
        $image = PositiveIntegerConfiguration::tryFrom($config->get('pages.max_image_bytes'));
        $read = $installation->artifactMaxBytes ?? PositiveIntegerConfiguration::tryFrom($config->get('pages.artifact_max_bytes'));

        if ($html === null || $html > InstallationLimitCeilings::ARTIFACT_READ_BYTES) {
            return 'PAGE_HTML_MAX_BYTES must be a positive integer up to the 64 MiB artifact read ceiling.';
        }

        if ($read === null || $markdown === null || $image === null) {
            return 'ARTIFACT_MAX_BYTES, PAGE_MARKDOWN_MAX_BYTES and PAGE_IMAGE_MAX_BYTES must be positive integers.';
        }

        if ($read > InstallationLimitCeilings::ARTIFACT_READ_BYTES) {
            return 'ARTIFACT_MAX_BYTES must not exceed the 64 MiB artifact read ceiling.';
        }

        if ($markdown > InstallationLimitCeilings::CONTENT_BYTES) {
            return 'Markdown write limit must not exceed the HTTP request envelope.';
        }

        if ($image > InstallationLimitCeilings::CONTENT_BYTES) {
            return 'Image write limit must not exceed the production HTTP request envelope.';
        }

        if ($read < $html) {
            return 'ARTIFACT_MAX_BYTES must be at least PAGE_HTML_MAX_BYTES.';
        }

        // A saved read limit may narrow image uploads below the deployment
        // default. ImageArtifactLimits applies this same minimum at runtime.
        if ($read < $markdown || ($installation === null && $read < $image)) {
            return 'Artifact read limit must be greater than or equal to every content write limit.';
        }

        // Mirror the enabled processors' upload bounds using the supplied read limit.
        $binary = min($read, max(
            $config->get('image_parser.enabled', true) === true ? $image : 0,
            $config->get('pdf_processor.enabled') === true ? PdfProcessorConfiguration::MAX_INPUT_BYTES : 0,
            $config->get('xlsx_processor.enabled') === true ? XlsxProcessorConfiguration::MAX_INPUT_BYTES : 0,
            $config->get('docx_processor.enabled') === true ? DocxProcessorConfiguration::MAX_INPUT_BYTES : 0,
        ));
        $normal = $config->get('pages.caddy_max_body', '25MB');
        $draft = $config->get('pages.draft_preview_max_body', '6MB');

        $limits = new self(
            (string) ini_get('upload_max_filesize'),
            (string) ini_get('post_max_size'),
            is_string($normal) ? $normal : '',
            is_string($draft) ? $draft : '',
        );

        return $limits->problem($html, $markdown, $binary);
    }

    public function problem(int $htmlBytes, int $markdownBytes, int $binaryBytes): ?string
    {
        $file = max($htmlBytes, $binaryBytes);
        if ($this->phpBytes($this->upload) < $file) {
            return sprintf('PHP_UPLOAD_MAX_FILESIZE (upload_max_filesize) must cover the largest enabled file upload (%d bytes).', $file);
        }

        $required = max($htmlBytes, $markdownBytes, McpBase64Upload::maximumEncodedBytes($binaryBytes))
            + self::REQUEST_OVERHEAD_BYTES;
        foreach ([
            'PHP_POST_MAX_SIZE (post_max_size)' => $this->phpBytes($this->post),
            'CADDY_MAX_BODY' => $this->caddyBytes($this->normalBody),
        ] as $setting => $bytes) {
            if ($bytes < $required) {
                return sprintf(
                    '%s must be at least %d bytes to fit the largest enabled payload plus 64 KiB of request overhead.',
                    $setting,
                    $required,
                );
            }
        }

        $draft = $htmlBytes + self::REQUEST_OVERHEAD_BYTES;
        if ($this->caddyBytes($this->draftBody) < $draft) {
            return sprintf('ARTIFACT_DRAFT_PREVIEW_MAX_BODY must be at least %d bytes to fit PAGE_HTML_MAX_BYTES plus 64 KiB for multipart data.', $draft);
        }

        return null;
    }

    private function phpBytes(string $value): int
    {
        // PHP accepts partial or overflowing quantities with a warning. Require
        // an unambiguous positive byte count or a binary K/M/G quantity.
        if (preg_match('/\A([1-9][0-9]*)([KMG]?)\z/i', $value, $parts) !== 1) {
            return 0;
        }

        $amount = filter_var($parts[1], FILTER_VALIDATE_INT);
        $multiplier = ini_parse_quantity('1' . $parts[2]);

        return $amount !== false && $amount <= intdiv(PHP_INT_MAX, $multiplier) ? $amount * $multiplier : 0;
    }

    private function caddyBytes(string $value): int
    {
        // Caddy uses go-humanize. MB is decimal there, whereas MiB is binary.
        if (preg_match('/\A([0-9]+(?:\.[0-9]+)?)([KMG]I?)?B?\z/i', $value, $parts) !== 1) {
            return 0;
        }

        $bytes = (float) $parts[1] * match (strtoupper($parts[2] ?? '')) {
            'K' => 1000,
            'M' => 1000 ** 2,
            'G' => 1000 ** 3,
            'KI' => 1024,
            'MI' => 1024 ** 2,
            'GI' => 1024 ** 3,
            default => 1,
        };

        return $bytes < PHP_INT_MAX ? (int) $bytes : 0;
    }
}
