export function editorLanguage(form) {
  const name = form.dataset.editorLanguageSelect;
  const type = name ? form.elements.namedItem(name)?.value : form.dataset.editorLanguage;
  return type === 'html' || type === 'html_artifact' ? 'html' : 'markdown';
}

export function editorSubmitHandler(form, prepare, save) {
  const creating = form.hasAttribute('data-create-page-form');
  const view = form.ownerDocument.defaultView;
  let saving = false;
  const unlock = () => {
    saving = false;
    form.inert = false;
  };

  view.addEventListener('pageshow', (event) => {
    if (event.persisted) unlock();
  });

  return async (event) => {
    if (saving) {
      event.preventDefault();
      return;
    }

    // The selection can change while the editor is still loading its syntax module.
    const language = editorLanguage(form);
    if (form.hasAttribute('data-native-submit') && language !== 'html') {
      prepare();
      return;
    }

    // Keep HTML drafts local even when a new server limit rejects the file
    // before Laravel can restore old input.
    event.preventDefault();
    saving = true;
    let navigating = false;
    try {
      prepare();
      if (creating) form.inert = true;
      const saved = await save({ creating, language });
      if (!saved) return;

      // Editing is allowed during a version POST. Once this exact draft is
      // confirmed, stop accepting input before dropping the unload guard.
      form.inert = true;
      form.dispatchEvent(new Event('artifactflow:editor-saved'));
      if (creating) view.location.assign(saved);
      else view.location.reload();
      navigating = true;
    } finally {
      if (!navigating) unlock();
    }
  };
}

export async function readHtmlFile(file) {
  const bytes = await file.arrayBuffer();
  try {
    // File.text() strips the BOM and substitutes malformed UTF-8. Both
    // change the bytes signed for preview compared to the actual upload.
    return new TextDecoder('utf-8', { fatal: true, ignoreBOM: true }).decode(bytes);
  } catch {
    throw new Error('HTML artifact uploads must be valid UTF-8.');
  }
}

// Both CodeMirror and textarea.value expose LF. Restore the original document
// convention for edits, then measure the exact bytes that will be sent.
export function htmlSourceFile(source, maxBytes, lineEnding = 'lf') {
  const separator = lineEnding === 'crlf' ? '\r\n' : lineEnding === 'cr' ? '\r' : '\n';
  const content = separator === '\n' ? source : source.replaceAll('\n', separator);
  const file = new File([content], 'editor.html', { type: 'text/html' });
  if (maxBytes > 0 && file.size > maxBytes) {
    throw new Error(`HTML exceeds the configured size limit of ${maxBytes} bytes.`);
  }
  return file;
}

export function setHtmlSource(data, file) {
  data.delete('content');
  data.set('html_source', file);
}

export function setSourceActive(section, control, active) {
  if (section) section.hidden = !active;
  if (!control) return;
  control.disabled = !active;
  if (control.type === 'file') control.required = active;
}

const uidPattern = /^[0-9a-hjkmnp-tv-z]{26}$/iu;
const unconfirmed = 'The server did not confirm the save. Your draft is still here.';

async function confirmedSave(response) {
  if (response.status === 409) {
    throw new Error((await response.text()).trim() || 'This page changed since you opened it.');
  }

  if (response.status === 422) {
    const payload = await response.json().catch(() => null);
    const detail = Object.values(payload?.errors ?? {})
      .flat()
      .find((message) => typeof message === 'string' && message.trim() !== '');
    throw new Error(detail || 'Check the page content and change summary before saving.');
  }

  if (!response.ok) {
    throw new Error(`The page could not be saved (HTTP ${response.status}).`);
  }

  const result = await response.json().catch(() => null);
  if (response.redirected || result?.saved !== true) throw new Error(unconfirmed);
  return result;
}

export async function confirmedCreation(response, origin) {
  const result = await confirmedSave(response);
  if (
    response.status !== 201 ||
    typeof result.page_uid !== 'string' ||
    !uidPattern.test(result.page_uid) ||
    typeof result.url !== 'string'
  ) {
    throw new Error(unconfirmed);
  }
  const target = new URL(result.url, origin);
  if (target.origin !== origin || !target.pathname.endsWith('/' + result.page_uid)) {
    throw new Error(unconfirmed);
  }
  return target.href;
}

export async function confirmedVersion(response) {
  const result = await confirmedSave(response);
  if (typeof result.version_uid !== 'string' || !uidPattern.test(result.version_uid)) {
    throw new Error(unconfirmed);
  }

  return result.version_uid;
}
