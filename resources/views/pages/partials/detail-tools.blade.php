<div class="af-detail-tools" role="group" aria-label="Page tools" data-page-tools>
    <div class="af-detail-inner af-detail-tool-row">
        <button data-open-editor-dialog="page-versions-dialog" type="button" title="Version history">
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 12a8 8 0 1 0 2.3-5.7L4 8.5M4 4v4.5h4.5M12 7v5l3 2"/></svg>
            <span>Versions</span>
        </button>
        @if ($canMutateContent)
            <a href="{{ route('pages.relations.create', ['source_page_uid' => $page->uid]) }}">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M10 13a4 4 0 0 0 6 .4l3-3a4 4 0 0 0-5.6-5.6L12 6m2 5a4 4 0 0 0-6-.4l-3 3a4 4 0 0 0 5.6 5.6L12 18"/></svg>
                <span>Add relationship</span>
            </a>
        @endif
        <details class="af-more-tools">
            <summary aria-label="More actions">
                <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/></svg>
                More
            </summary>
            <div class="af-detail-menu">
                <div role="group" aria-labelledby="detail-group-details">
                    <p id="detail-group-details">Page details</p>
                    <button data-open-editor-dialog="page-metadata-dialog" type="button" title="Metadata">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 5h16M4 12h16M4 19h16M8 3v4m8 3v4M10 17v4"/></svg>
                        <span>Metadata</span>
                    </button>
                    <button data-open-editor-dialog="page-provenance-dialog" type="button" title="Provenance">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="7" cy="5" r="2"/><circle cx="7" cy="19" r="2"/><circle cx="18" cy="7" r="2"/><path d="M7 7v10m0-3h4a7 7 0 0 0 7-5"/></svg>
                        <span>Provenance</span>
                    </button>
                    <button data-open-editor-dialog="page-activity-dialog" type="button" title="Page activity">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 18V9m5 9V5m6 13v-7m5 7V3"/></svg>
                        <span>Activity</span>
                    </button>
                </div>
                <div role="group" aria-labelledby="detail-group-organize">
                    <p id="detail-group-organize">Organize</p>
                    <a href="{{ route('pages.create', ['workspace_uid' => $page->workspace_uid, 'parent_page_uid' => $page->uid]) }}">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M14 3H5v18h6M14 3l5 5h-5V3Zm5 5v3m-2 2v8m-4-4h8"/></svg>
                        Add child page
                    </a>
                    <button data-open-editor-dialog="page-structure-dialog" type="button" title="Page hierarchy">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="9" y="3" width="6" height="5" rx="1"/><rect x="2" y="16" width="6" height="5" rx="1"/><rect x="16" y="16" width="6" height="5" rx="1"/><path d="M12 8v4M5 16v-4h14v4"/></svg>
                        <span>Structure</span>
                    </button>
                    @if ($canMoveWorkspace)
                        <button data-open-editor-dialog="page-workspace-move-dialog" type="button" title="Move workspace">
                            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 7h9m0 0-3-3m3 3-3 3m10 7h-9m0 0 3-3m-3 3 3 3M5 17V9m14 6V7"/></svg>
                            <span>Move workspace</span>
                        </button>
                    @endif
                </div>
                <div class="af-detail-manage" role="group" aria-labelledby="detail-group-manage">
                    <p id="detail-group-manage">Manage</p>
                    <button data-open-editor-dialog="page-access-dialog" type="button" title="Access overrides">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 3 4 7v5c0 5 3.4 8.7 8 10 4.6-1.3 8-5 8-10V7l-8-4Zm0 5v8m-4-4h8"/></svg>
                        <span>Access</span>
                    </button>
                    @if ($canManageAccess)
                        <button data-open-editor-dialog="page-external-share-dialog" type="button"
                            @if ($externalSharingUnavailableReason !== null) data-external-sharing-disabled title="{{ $externalSharingUnavailableReason }}" @endif
                        >
                            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M14 5h5v5m0-5-8 8M10 7H5v12h12v-5"/></svg>
                            <span>Share externally</span>
                            @if ($externalSharingUnavailableReason === null && $externalShareInventory->activeCount > 0)
                                <span aria-label="{{ $externalShareInventory->activeCount }} active external shares">({{ $externalShareInventory->activeCount }})</span>
                            @endif
                        </button>
                    @endif
                    @if ($canEdit || $canArchive || $canDelete)
                        <button data-open-editor-dialog="page-lifecycle-dialog" type="button" title="Lifecycle">
                            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 3v4m0 10v4M3 12h4m10 0h4M5.6 5.6l2.8 2.8m7.2 7.2 2.8 2.8m0-12.8-2.8 2.8m-7.2 7.2-2.8 2.8"/><circle cx="12" cy="12" r="3"/></svg>
                            <span>Lifecycle</span>
                        </button>
                    @endif
                </div>
            </div>
        </details>
    </div>
</div>
