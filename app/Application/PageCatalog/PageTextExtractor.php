<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Application\PassageRetrieval\HtmlSourceDocument;
use App\Domain\PageCatalog\PageType;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use LogicException;

final class PageTextExtractor
{
    public function extract(PageType $type, string $content): string
    {
        return match ($type) {
            PageType::Markdown => $this->extractMarkdownText($content),
            PageType::HtmlArtifact => $this->extractHtmlText($content),
            default => throw new LogicException('Page type does not expose textual content.'),
        };
    }

    public function extractSource(PageType $type, string $content): string
    {
        $this->ensureTextual($type);

        $sourceText = preg_replace('/[^\pL\pN_]+/u', ' ', $content) ?? $content;

        return $this->normalizeWhitespace($sourceText);
    }

    private function extractMarkdownText(string $markdown): string
    {
        $text = preg_replace('/\[\[([^\]]+)]]/', ' $1 ', $markdown) ?? $markdown;
        // Strip HTML tags BEFORE the Markdown-punctuation pass. That pass rewrites '>'
        // (blockquote markers) to spaces, so if it ran first a literal '</data>' in the
        // body would become an unterminated '<data ' and strip_tags() would swallow the
        // rest of the document — silently truncating extracted_text at the first tag.
        $text = strip_tags($text);
        $text = preg_replace('/```[a-zA-Z0-9_-]*\s*/', ' ', $text) ?? $text;
        $text = preg_replace('/[`*_>#\-\[\]()!]/', ' ', $text) ?? $text;

        return $this->normalizeWhitespace($text);
    }

    private function extractHtmlText(string $html): string
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $root = $document->documentElement;
        if (!$root instanceof Element || HtmlSourceDocument::excluded($root)) {
            return '';
        }

        $text = '';
        if ($document->body instanceof Element) {
            $this->appendHtmlText($document->body, $text, 0);
        }

        $text = preg_replace('/ *\t */', "\t", $text) ?? $text;

        return trim(preg_replace('/[ \t]*\n(?:[ \t]*\n)*[ \t]*/', "\n", $text) ?? $text);
    }

    private function appendHtmlText(Node $node, string &$text, int $depth): void
    {
        if ($node instanceof Text) {
            $text .= preg_replace('/\s+/u', ' ', $node->data) ?? $node->data;

            return;
        }

        if (!$node instanceof Element || HtmlSourceDocument::excluded($node) || $depth >= 128) {
            return;
        }
        $tag = $node->localName;
        if ($tag === 'img') {
            $alt = trim($node->getAttribute('alt') ?? '');
            if ($alt !== '') {
                $text .= ' ' . $alt . ' ';
            }

            return;
        }
        $block = HtmlSourceDocument::isBlock($node) || in_array($tag, ['table', 'tr', 'br'], true);
        if ($block) {
            $text .= "\n";
        } elseif (in_array($tag, ['th', 'td'], true)) {
            $text .= "\t";
        }
        foreach ($node->childNodes as $child) {
            $this->appendHtmlText($child, $text, $depth + 1);
        }
        if ($block) {
            $text .= "\n";
        }
    }

    private function normalizeWhitespace(string $text): string
    {
        $normalized = preg_replace('/\s+/', ' ', $text) ?? $text;

        return trim($normalized);
    }

    private function ensureTextual(PageType $type): void
    {
        if (!in_array($type, [PageType::Markdown, PageType::HtmlArtifact], true)) {
            throw new LogicException('Page type does not expose textual content.');
        }
    }
}
