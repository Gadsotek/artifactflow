import './theme';

if (document.querySelector('[data-copy-text]')) {
  void import('./copy-text');
}

if (document.querySelector('[data-quick-navigation]')) {
  void import('./quick-navigation');
  void import('./library-navigation');
}

const contentEditor = document.querySelector('[data-content-editor]');
const editorFormReady =
  contentEditor || document.querySelector('[data-create-page-form]')
    ? import('./editor-form')
    : Promise.resolve();

if (contentEditor) {
  void import('./content-editor');
}

if (document.querySelector('[data-create-page-category]')) {
  void import('./create-page-category');
}

if (document.querySelector('[data-multi-select]')) {
  void import('./multi-select');
}

if (document.querySelector('[data-taggable-input]')) {
  void import('./taggable-input');
}

if (document.querySelector('[data-workspace-tabs]')) {
  void import('./workspace-tabs');
}

if (document.querySelector('[data-workspace-navigation]')) {
  void import('./workspace-navigation');
}

if (document.querySelector('[data-page-workspace-move-form]')) {
  void import('./page-workspace-move');
}

if (document.querySelector('[data-relation-form]')) {
  void import('./page-relation-picker');
}

if (document.querySelector('[data-html-draft-preview]')) {
  void import('./html-draft-preview');
}

if (document.querySelector('[data-editor-dialog]')) {
  // Capture the original draft before the dialog can expose the textarea.
  // The full editor can finish loading while the user is already editing.
  void editorFormReady.then(() => import('./editor-dialog'));
}

if (document.querySelector('[data-known-user-picker]')) {
  void import('./known-user-autocomplete');
}

if (document.querySelector('[data-copy-page-link]')) {
  void import('./copy-page-link');
}

if (document.querySelector('[data-external-share-management]')) {
  void import('./external-share-management');
}

if (document.querySelector('[data-two-factor-challenge]')) {
  void import('./two-factor-challenge');
}

if (document.querySelector('[data-two-factor-enrollment-timer]')) {
  void import('./two-factor-enrollment-timer');
}

if (document.querySelector('[data-realtime-enabled="true"][data-realtime-config]')) {
  void import('./realtime').then(() => {
    if (document.querySelector('[data-live-page-catalog]')) {
      void import('./page-catalog-live');
    }

    if (document.querySelector('[data-page-presence]')) {
      void import('./page-presence');
    }
  });
}

if (document.querySelector('[data-mermaid-diagram]')) {
  void import('./mermaid-renderer').then(({ renderMermaidDiagrams }) => renderMermaidDiagrams());
}

if (document.querySelector('[data-artifact-preview]')) {
  void import('./artifact-fullscreen');
  void import('./artifact-preview-refresh');
}

if (document.querySelector('[data-xlsx-preview]')) {
  void import('./xlsx-external-link-confirmation').then(
    ({ initialiseXlsxExternalLinkConfirmation }) => initialiseXlsxExternalLinkConfirmation(),
  );
}
