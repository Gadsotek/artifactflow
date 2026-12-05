@use('App\Domain\PageCatalog\PageSecurityScanStatus')
@use('App\Domain\PageCatalog\PageStatus')
@use('App\Domain\PageCatalog\PageType')
<x-layouts.app title="{{ $page->title }}">
    <div class="af-app-surface min-h-screen bg-zinc-50 dark:bg-zinc-950">
        @include('pages.partials.detail-header')
        @include('pages.partials.detail-tools')

        <main class="af-document-layout af-document-layout-wide mx-auto max-w-[100rem] px-6 py-8">
            @if ($pagePresenceEnabled && $page->current_version_uid !== null)
                <div
                    class="af-callout mb-6 flex flex-wrap items-center justify-between gap-3"
                    data-page-version-notice
                    data-current-version-uid="{{ $page->current_version_uid }}"
                    hidden
                    role="status"
                    aria-live="polite"
                >
                    <span>A newer version is available.</span>
                    <a class="af-secondary-button" href="{{ route('pages.show', $page) }}">View newer version</a>
                </div>
            @endif

            @if (session('status'))
                <div class="af-callout mb-6">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-6 border-l-4 border-red-600 bg-red-50 px-4 py-3 text-sm text-red-950 dark:bg-red-950 dark:text-red-100">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            @if ($pageHierarchy->children !== [])
                <nav class="af-child-pages" aria-label="Child pages">
                    <span>In this page</span>
                    @foreach ($pageHierarchy->children as $childPage)
                        <a href="{{ route('pages.show', $childPage->pageUid) }}">{{ $childPage->title }} →</a>
                    @endforeach
                </nav>
            @endif

            <x-page-share-dialog :page="$page" :can-manage-access="$canManageAccess" />
            <article class="af-document-canvas">
                @if ($page->description !== null)
                    <p class="mb-6 max-w-3xl text-sm leading-6 text-zinc-600 dark:text-zinc-400">{{ $page->description }}</p>
                @endif

                @if ($pageSuccessor !== null)
                    <div class="mb-6 border-l-4 border-orange-500 px-4 py-3 text-sm">
                        Replaced by <a class="font-semibold underline" href="{{ route('pages.show', $pageSuccessor) }}">{{ $pageSuccessor->title }}</a>.
                    </div>
                @endif
                @if ($page->is_hub)
                    <p class="mb-3 text-sm font-semibold">{{ ucfirst($page->hub_scope->value) }} hub</p>
                @endif
                @if ($pageRelations !== [])
                    @include('pages.partials.relations')
                @endif
                @if ($page->status === PageStatus::Deprecated)
                    <div class="mb-6 border-l-4 border-orange-500 bg-orange-50 px-4 py-3 text-sm text-orange-950 dark:bg-orange-950 dark:text-orange-100">
                        <p class="font-semibold">This page is deprecated.</p>
                        <p class="mt-1">Its guidance may be outdated. Verify the current source before relying on it.</p>
                    </div>
                @endif

                @if ($contentUnavailable)
                    <div class="mb-6 border-l-4 border-red-600 bg-red-50 px-4 py-3 text-sm text-red-950 dark:bg-red-950 dark:text-red-100">
                        Stored page content is unavailable.
                    </div>
                @endif

                @if ($version?->scan_status === PageSecurityScanStatus::Warnings)
                    <div class="mb-6 border-l-4 border-amber-500 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:bg-amber-950 dark:text-amber-100">
                        <p class="font-semibold">Security warnings recorded for this version.</p>
                        @if (is_array($version->scan_findings) && $version->scan_findings !== [])
                            <ul class="mt-2 list-disc space-y-1 pl-5">
                                @foreach ($version->scan_findings as $finding)
                                    <li>{{ $finding['message'] }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif

                @if ($page->type === PageType::Markdown)
                    <div class="artifactflow-markdown rounded-md border border-zinc-200 bg-white p-6 text-zinc-900 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-100">
                        {!! $renderedMarkdown ?? '' !!}
                    </div>
                @elseif ($page->type === PageType::HtmlArtifact)
                    <div class="space-y-4">
                        <div class="af-artifact-profile">
                            <div>
                                <p class="text-sm font-semibold text-zinc-950 dark:text-zinc-50">HTML artifact</p>
                                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Stored as immutable version {{ $version?->version_number }}.</p>
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400"><span class="font-semibold">Sandbox profile:</span> Scripts only · no same-origin, forms, top navigation, or outbound network.</p>
                            </div>
                        </div>
                        @if ($artifactPreviewUrl !== null)
                            <div
                                class="af-artifact-preview flex flex-col gap-2"
                                data-artifact-preview
                                data-artifact-preview-refresh-endpoint="{{ route('pages.artifact-preview-url', $page, false) }}"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    @include('pages.partials.artifact-sensitive-data-warning')
                                    <button type="button" class="inline-flex items-center gap-1.5 rounded-md border border-zinc-300 bg-white px-3 py-1.5 text-sm font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800" data-artifact-fullscreen-toggle aria-expanded="false" hidden>
                                        <span data-artifact-fullscreen-label>Fullscreen</span>
                                    </button>
                                </div>
                                <iframe class="af-artifact-iframe h-[calc(100vh-13rem)] min-h-[38rem] w-full rounded-md border border-zinc-300 bg-white dark:border-zinc-700 dark:bg-zinc-900" data-artifact-preview-frame loading="lazy" referrerpolicy="no-referrer" sandbox="allow-scripts" allow="" src="{{ $artifactPreviewUrl }}" title="Artifact preview"></iframe>
                            </div>
                        @endif
                    </div>
                @elseif ($page->type === PageType::Image)
                    <div class="space-y-4">
                        <div class="af-artifact-profile">
                            <div>
                                <p class="text-sm font-semibold text-zinc-950 dark:text-zinc-50">Image artifact</p>
                                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Stored as normalized immutable version {{ $version?->version_number }}.</p>
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400"><span class="font-semibold">Sandbox profile:</span> Scriptless opaque frame · isolated artifact origin · no outbound network.</p>
                            </div>
                        </div>
                        @if ($artifactPreviewUrl !== null)
                            <div
                                class="af-artifact-preview flex flex-col gap-2"
                                data-artifact-preview
                                data-image-preview
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-xs text-zinc-500 dark:text-zinc-400">The browser receives only the normalized raster image inside the isolated viewer.</span>
                                    <button type="button" class="inline-flex items-center gap-1.5 rounded-md border border-zinc-300 bg-white px-3 py-1.5 text-sm font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800" data-artifact-fullscreen-toggle aria-expanded="false" hidden>
                                        <span data-artifact-fullscreen-label>Fullscreen</span>
                                    </button>
                                </div>
                                <iframe class="af-artifact-iframe h-[calc(100vh-13rem)] min-h-[38rem] w-full rounded-md border border-zinc-300 bg-white dark:border-zinc-700 dark:bg-zinc-900" data-artifact-preview-frame loading="eager" referrerpolicy="no-referrer" sandbox="" allow="" src="{{ $artifactPreviewUrl }}" title="Image preview"></iframe>
                            </div>
                        @endif
                    </div>
                @elseif ($page->type === PageType::Pdf)
                    <div class="space-y-4">
                        <div class="af-artifact-profile">
                            <div>
                                <p class="text-sm font-semibold text-zinc-950 dark:text-zinc-50">PDF artifact</p>
                                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Stored as immutable version {{ $version?->version_number }}.</p>
                                @if ($pdfExtractionStatus !== null)
                                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400" data-pdf-extraction-state="{{ $pdfExtractionStatus->stateValue }}">Text extraction: {{ $pdfExtractionStatus->label }}</p>
                                @endif
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400"><span class="font-semibold">Viewer profile:</span> Browser-native PDF on the isolated, cookieless artifact origin. The frame is intentionally not sandboxed because native viewers do not render inside a sandbox.</p>
                            </div>
                            @if ($pdfArtifactsEnabled)
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($canReprocessPdf)
                                        <form method="POST" action="{{ route('pages.pdf.reprocess', $page) }}">
                                            @csrf
                                            <input type="hidden" name="current_version_uid" value="{{ $baseVersionUid }}">
                                            <button class="af-secondary-button" type="submit">Reprocess PDF text</button>
                                        </form>
                                    @endif
                                    <a class="af-secondary-button" href="{{ route('pages.pdf.download', $page) }}">Download PDF</a>
                                </div>
                            @endif
                        </div>
                        @if ($artifactPreviewUrl !== null)
                            <div
                                class="af-artifact-preview flex flex-col gap-2"
                                data-artifact-preview
                                data-pdf-preview
                            >
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">Viewing is download-equivalent. Your browser may expose save, print, copy, and link controls.</span>
                                <iframe class="af-artifact-iframe h-[calc(100vh-13rem)] min-h-[38rem] w-full rounded-md border border-zinc-300 bg-white dark:border-zinc-700 dark:bg-zinc-900" data-artifact-preview-frame loading="eager" referrerpolicy="no-referrer" allow="" src="{{ $artifactPreviewUrl }}" title="PDF preview"></iframe>
                            </div>
                        @else
                            <div class="af-callout">The retained PDF is currently unavailable.</div>
                        @endif
                    </div>
                @elseif ($page->type === PageType::Xlsx)
                    <div class="space-y-4">
                        <div class="af-artifact-profile">
                            <div>
                                <p class="text-sm font-semibold text-zinc-950 dark:text-zinc-50">Excel workbook</p>
                                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Exact original retained as immutable version {{ $version?->version_number }}. Preview contains only bounded visible-sheet data.</p>
                                @if ($xlsxFacts !== null)
                                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400" data-xlsx-facts>
                                        {{ $xlsxFacts->visible_sheet_count }} visible {{ $xlsxFacts->visible_sheet_count === 1 ? 'sheet' : 'sheets' }} ·
                                        {{ $xlsxFacts->cell_count }} projected {{ $xlsxFacts->cell_count === 1 ? 'cell' : 'cells' }} ·
                                        {{ $xlsxFacts->formula_count }} {{ $xlsxFacts->formula_count === 1 ? 'formula' : 'formulas' }}
                                    </p>
                                @endif
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400"><span class="font-semibold">Viewer profile:</span> Application-owned read-only grid on the opaque, cookieless artifact origin. Formulas are never recalculated; cached values may be stale.</p>
                            </div>
                            @if ($xlsxArtifactsEnabled)
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($canReprocessXlsx)
                                        <form method="POST" action="{{ route('pages.xlsx.reprocess', $page) }}">
                                            @csrf
                                            <input type="hidden" name="current_version_uid" value="{{ $baseVersionUid }}">
                                            <button class="af-secondary-button" type="submit">Reprocess workbook preview</button>
                                        </form>
                                    @endif
                                    <a class="af-secondary-button" href="{{ route('pages.document-original.download', $page) }}">Download original XLSX</a>
                                </div>
                            @endif
                        </div>
                        @if ($artifactPreviewUrl !== null)
                            <div
                                class="af-artifact-preview flex flex-col gap-2"
                                data-artifact-preview
                                data-xlsx-preview
                                data-artifact-preview-refresh-endpoint="{{ route('pages.artifact-preview-url', $page, false) }}"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-xs text-zinc-500 dark:text-zinc-400">Hidden sheets, rows, columns, objects, charts, comments, and advanced formatting are not shown. Downloading the original opens untrusted workbook bytes locally.</span>
                                    <button type="button" class="inline-flex items-center gap-1.5 rounded-md border border-zinc-300 bg-white px-3 py-1.5 text-sm font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800" data-artifact-fullscreen-toggle aria-expanded="false" hidden>
                                        <span data-artifact-fullscreen-label>Fullscreen</span>
                                    </button>
                                </div>
                                <iframe class="af-artifact-iframe h-[calc(100vh-13rem)] min-h-[38rem] w-full rounded-md border border-zinc-300 bg-white dark:border-zinc-700 dark:bg-zinc-900" data-artifact-preview-frame loading="eager" referrerpolicy="no-referrer" sandbox="allow-scripts" allow="" src="{{ $artifactPreviewUrl }}" title="Read-only Excel preview"></iframe>
                            </div>
                        @else
                            <div class="af-callout">The retained workbook preview is currently unavailable.</div>
                        @endif
                    </div>
                @elseif ($page->type === PageType::Docx)
                    <div class="space-y-4">
                        <div class="af-artifact-profile">
                            <div>
                                <p class="text-sm font-semibold text-zinc-950 dark:text-zinc-50">Word document</p>
                                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Exact original retained as immutable version {{ $version?->version_number }}. The preview is a validated, searchable PDF derivative.</p>
                                @if ($docxFacts !== null)
                                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400" data-docx-facts>{{ $docxFacts->page_count }} preview {{ $docxFacts->page_count === 1 ? 'page' : 'pages' }} · {{ $docxFacts->external_hyperlink_count }} external {{ $docxFacts->external_hyperlink_count === 1 ? 'link' : 'links' }} in original</p>
                                @endif
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400"><span class="font-semibold">Viewer profile:</span> Browser-native PDF on the isolated, cookieless artifact origin. External links become inert visible text; bounded internal document links may remain interactive.</p>
                            </div>
                            @if ($docxArtifactsEnabled)
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($canReprocessDocx)
                                        <form method="POST" action="{{ route('pages.docx.reprocess', $page) }}">
                                            @csrf
                                            <input type="hidden" name="current_version_uid" value="{{ $baseVersionUid }}">
                                            <button class="af-secondary-button" type="submit">Regenerate Word preview</button>
                                        </form>
                                    @endif
                                    <a class="af-secondary-button" href="{{ route('pages.document-original.download', $page) }}">Download original DOCX</a>
                                </div>
                            @endif
                        </div>
                        @if ($artifactPreviewUrl !== null)
                            <div class="af-artifact-preview flex flex-col gap-2" data-artifact-preview data-docx-preview>
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">Viewing the derived PDF is download-equivalent. The original DOCX is never sent to the browser unless you explicitly download it.</span>
                                <iframe class="af-artifact-iframe h-[calc(100vh-13rem)] min-h-[38rem] w-full rounded-md border border-zinc-300 bg-white dark:border-zinc-700 dark:bg-zinc-900" data-artifact-preview-frame loading="eager" referrerpolicy="no-referrer" allow="" src="{{ $artifactPreviewUrl }}" title="Word document PDF preview"></iframe>
                            </div>
                        @else
                            <div class="af-callout">The Word document preview is currently unavailable.</div>
                        @endif
                    </div>
                @endif
            </article>

            @if ($canMutateContent && $page->type === PageType::Image)
                @include('pages.partials.image-content-dialog')
            @elseif ($canMutateContent && $page->type === PageType::Pdf && $pdfArtifactsEnabled)
                @include('pages.partials.pdf-content-dialog')
            @elseif ($canMutateContent && $page->type === PageType::Xlsx && $xlsxArtifactsEnabled)
                @include('pages.partials.xlsx-content-dialog')
            @elseif ($canMutateContent && $page->type === PageType::Docx && $docxArtifactsEnabled)
                @include('pages.partials.docx-content-dialog')
            @elseif ($canMutateContent && $sourcePreview !== null)
                @include('pages.partials.content-dialog')
            @endif
            @include('pages.partials.metadata-dialog')
            @if ($canMoveWorkspace)
                @include('pages.partials.workspace-move-dialog')
            @endif
            @include('pages.partials.structure-dialog')
            @include('pages.partials.versions-dialog')
            @include('pages.partials.provenance-dialog')
            @include('pages.partials.activity-dialog')
            @include('pages.partials.access-dialog')
            @if ($canManageAccess)
                @include('pages.partials.external-share-dialog')
            @endif
            @include('pages.partials.lifecycle-dialog')
        </main>
    </div>
</x-layouts.app>
