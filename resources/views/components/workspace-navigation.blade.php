<aside class="af-workspace-navigation" aria-label="Workspaces" data-workspace-navigation>
    <div class="af-section-heading">
        <h2>Workspaces</h2>
        <button class="af-icon-button" data-open-editor-dialog="{{ $createDialog }}" type="button" aria-label="Create workspace" title="Create workspace">+</button>
    </div>
    <div class="af-workspace-search">
        <label class="sr-only" for="workspace-navigation-search">Find a workspace</label>
        <div class="af-search-field">
            <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4.5 4.5"/></svg>
            <input id="workspace-navigation-search" class="af-search-input" type="search" placeholder="Filter workspaces…" data-workspace-search autocomplete="off">
        </div>
    </div>
    <ul class="af-workspace-list" aria-label="Workspace selection">
        @if (!$dashboard)
            <li><a class="af-workspace-link {{ $currentWorkspaceUid === 'all' ? 'af-option-active' : '' }}" @if ($currentWorkspaceUid === 'all') aria-current="true" @endif href="{{ route('pages.index', ['workspace_uid' => 'all']) }}">
                <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                <span>All accessible workspaces</span>
            </a></li>
        @endif
        @foreach ($childrenByParent[''] ?? [] as $workspace)
            @include('components.workspace-navigation-item', ['children' => $childrenByParent[$workspace->uid] ?? []])
        @endforeach
    </ul>
    <p class="af-empty-note" data-workspace-empty hidden>No matching workspaces.</p>
</aside>
