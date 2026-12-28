import './create-page-mode';
import {
  confirmedCreation,
  confirmedVersion,
  editorSubmitHandler,
  htmlSourceFile,
  setHtmlSource,
} from './editor-submission';
import { initialiseUnsavedGuard } from './editor-unsaved-guard';

async function submitContentForm(form, textarea, status, errorBox, { creating, language }) {
  const source = textarea.value;
  const summary = form.querySelector('[name="change_summary"]');
  const submittedSummary = summary?.value;
  let response;
  let saved;

  try {
    // The guard independently serializes the form and needs the actual text
    // for same-length edits. Only replace the source on the outgoing request.
    const body = new FormData(form);
    if (language === 'html' && !textarea.disabled) {
      setHtmlSource(
        body,
        htmlSourceFile(source, Number(form.dataset.htmlMaxBytes), form.dataset.editorLineEnding),
      );
    }

    response = await fetch(form.action, {
      method: form.method || 'POST',
      body,
      credentials: 'same-origin',
      redirect: 'error',
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    });
    saved = creating
      ? await confirmedCreation(response, window.location.origin)
      : await confirmedVersion(response);
  } catch (error) {
    const message =
      error instanceof Error && !(error instanceof TypeError)
        ? error.message
        : 'Save not confirmed. Check your connection and sign-in before retrying.';
    if (errorBox instanceof HTMLElement) {
      errorBox.textContent = message;
      errorBox.hidden = false;
      errorBox.scrollIntoView({ block: 'nearest' });
    }
    if (status instanceof HTMLElement) {
      status.textContent =
        !response && creating ? message : response?.status === 409 ? 'Save blocked' : 'Save failed';
    }
    return false;
  }

  // A slow save must not discard edits made while the request was in flight.
  if (!creating && (textarea.value !== source || summary?.value !== submittedSummary)) {
    const base = form.querySelector('[name="base_version_uid"]');
    if (base instanceof HTMLInputElement) base.value = saved;
    if (status instanceof HTMLElement)
      status.textContent = 'Previous draft saved. Unsaved changes remain.';
    return false;
  }

  return saved;
}

// Bind draft protection as soon as the source controls become available,
// independently of CodeMirror and the rich editor loading.
for (const form of document.querySelectorAll('[data-content-editor]')) {
  const textarea = form.querySelector('[data-editor-textarea]');
  if (!(textarea instanceof HTMLTextAreaElement)) continue;

  const status = form.querySelector('[data-editor-status]');
  const errorBox = form.querySelector('[data-concurrency-error], [data-editor-save-error]');
  const prepare = () => {
    form.dispatchEvent(new Event('artifactflow:editor-sync'));

    if (errorBox instanceof HTMLElement) {
      errorBox.hidden = true;
      errorBox.textContent = '';
    }

    if (status instanceof HTMLElement) {
      status.textContent = 'Saving…';
    }
  };

  form.addEventListener(
    'submit',
    editorSubmitHandler(form, prepare, (options) =>
      submitContentForm(form, textarea, status, errorBox, options),
    ),
  );
  initialiseUnsavedGuard(form);
}
