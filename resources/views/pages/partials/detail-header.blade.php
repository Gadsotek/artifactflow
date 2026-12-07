<header class="af-detail-header" aria-labelledby="detail-page-title">
    <div class="af-detail-inner">
        <div class="af-detail-location">
            <nav class="af-breadcrumbs" aria-label="Page location">
                <a href="{{ route('pages.index') }}">Library</a>
                @if ($workspace !== null)
                    <span aria-hidden="true">/</span><span>{{ $workspace->name }}</span>
                @endif
                @if ($pageHierarchy->parent !== null)
                    <span aria-hidden="true">/</span>
                    <a href="{{ route('pages.show', $pageHierarchy->parent->pageUid) }}">{{ $pageHierarchy->parent->title }}</a>
                @endif
            </nav>
            <a class="af-detail-return" href="{{ route('pages.index') }}" data-back-to-library hidden>← Library</a>
        </div>

        <div class="af-detail-heading">
            <div class="af-detail-identity">
                <div class="af-detail-title">
                    <h1 id="detail-page-title">{{ $page->title }}</h1>
                    <form method="POST" action="{{ route('pages.favorite', $page) }}">
                        @csrf
                        @method($isFavorite ? 'DELETE' : 'PUT')
                        <button class="af-detail-favorite" type="submit" aria-label="Favorite" aria-pressed="{{ $isFavorite ? 'true' : 'false' }}" title="{{ $isFavorite ? 'Remove favorite' : 'Add to favorites' }}">
                            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m12 3 2.8 5.7 6.3.9-4.5 4.4 1 6.2-5.6-3-5.6 3 1-6.2-4.5-4.4 6.3-.9Z"/></svg>
                        </button>
                    </form>
                </div>
                <div class="af-detail-meta">
                    <span>{{ $page->type->label() }}</span>
                    <span class="af-detail-status" data-status="{{ $page->status->value }}">{{ ucfirst($page->status->value) }}</span>
                    @if ($pagePresenceEnabled)
                        <div
                            class="af-page-presence"
                            data-page-presence
                            data-page-presence-page-uid="{{ $page->uid }}"
                            data-page-presence-endpoint="{{ route('pages.presence.update', $page, false) }}"
                            data-page-presence-current-user-uid="{{ $pagePresenceActorUid }}"
                            data-page-presence-current-user-name="{{ $pagePresenceActorName }}"
                            hidden
                        >
                            <span data-page-presence-status role="status" aria-live="polite"></span>
                        </div>
                    @endif
                </div>
            </div>

            <div class="af-detail-actions" role="group" aria-label="Page actions">
                @if ($canOpenContentEditor)
                    <button class="af-detail-edit" data-open-editor-dialog="{{ $contentEditorDialogId }}" type="button">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m4 20 4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20Zm10-13 3 3"/></svg>
                        {{ $contentEditorLabel }}
                    </button>
                @endif
                <div class="af-detail-sharing" data-copy-page-link-control>
                    <button type="button" data-open-editor-dialog="page-share-dialog" aria-label="Share page">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m8 11 8-5m-8 7 8 5"/><circle cx="5" cy="12" r="3"/><circle cx="18" cy="5" r="3"/><circle cx="18" cy="19" r="3"/></svg>
                        Share
                    </button>
                    <button type="button" aria-label="Copy page link" title="Copy page link" data-copy-page-link data-copy-page-link-url="{{ route('pages.show', $page) }}">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M10 13a4 4 0 0 0 6 .4l3-3a4 4 0 0 0-5.6-5.6L12 6m2 5a4 4 0 0 0-6-.4l-3 3a4 4 0 0 0 5.6 5.6L12 18"/></svg>
                    </button>
                    <span class="af-detail-copy-status" data-copy-page-link-status role="status" aria-live="polite"></span>
                </div>
            </div>
        </div>
    </div>
</header>
