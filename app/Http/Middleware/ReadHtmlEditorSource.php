<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Administration\InstallationLimitSettings;
use App\Domain\PageCatalog\PageCreationMode;
use App\Domain\PageCatalog\PageType;
use App\Domain\PageCatalog\PageVersionSource;
use App\Models\Page;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** Restore the editor's exact bytes before source validation and old-input flashing. */
final readonly class ReadHtmlEditorSource
{
    public function __construct(private InstallationLimitSettings $limits)
    {
    }

    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->has('html_source')) {
            return $next($request);
        }

        $page = $request->route('page');
        $editingHtml = $page instanceof Page
            ? $page->type === PageType::HtmlArtifact && $request->input('mode') === PageVersionSource::Editor->value
            : $request->input('type') === PageType::HtmlArtifact->value && $request->input('mode') === PageCreationMode::HtmlPaste->value;
        $file = $request->file('html_source');
        if (!$editingHtml || $request->hasAny(['content', 'html_file']) || !$file instanceof UploadedFile || !$file->isValid()) {
            throw ValidationException::withMessages(['content' => 'Submit one valid HTML editor source.']);
        }

        $size = $file->getSize();
        if (!is_int($size) || $size > $this->limits->integer('pages.max_html_bytes')) {
            throw ValidationException::withMessages(['content' => 'Page content exceeds the configured size limit.']);
        }

        // The multipart file is only a transport for pasted text. Keep the
        // editor mode, validation, scanning and provenance of a text submission.
        $request->merge(['content' => $file->getContent()]);

        return $next($request);
    }
}
