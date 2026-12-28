import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
import test from 'node:test';
import { setImmediate } from 'node:timers/promises';
import {
  confirmedCreation,
  confirmedVersion,
  editorSubmitHandler,
  htmlSourceFile,
  readHtmlFile,
  setHtmlSource,
  setSourceActive,
} from '../resources/js/editor-submission.js';

test('existing pages load draft protection before the dialog and independently of CodeMirror', async (t) => {
  const app = new URL('../resources/js/app.js', import.meta.url);
  const form = Promise.withResolvers();
  const editor = Promise.withResolvers();
  const requested = new Set();
  globalThis.document = {
    querySelector: (selector) => /\[data-(content-editor|editor-dialog)\]/u.test(selector),
    formReady: form.promise,
    editorReady: editor.promise,
  };
  // Exercise the real entry point, holding the two lazy imports independently.
  const hooks = registerHooks({
    resolve(specifier, context, next) {
      if (context.parentURL !== app.href) return next(specifier, context);
      requested.add(specifier);
      const stub =
        {
          './editor-form': 'await document.formReady',
          './content-editor': 'await document.editorReady',
        }[specifier] ?? '';
      return { shortCircuit: true, url: 'data:text/javascript,' + encodeURIComponent(stub) };
    },
  });
  t.after(() => {
    form.resolve();
    editor.resolve();
    hooks.deregister();
    delete globalThis.document;
  });
  await import(app.href);
  await setImmediate();
  assert.ok(requested.has('./editor-form'));
  assert.ok(!requested.has('./editor-dialog'));
  form.resolve();
  await setImmediate();
  assert.ok(requested.has('./editor-dialog'));
  assert.ok(requested.has('./content-editor'));
});

function creationForm() {
  const type = { value: 'html_artifact' };
  const view = Object.assign(new EventTarget(), {
    location: { assign() {}, reload() {} },
  });
  return Object.assign(new EventTarget(), {
    type,
    inert: false,
    dataset: { editorLanguageSelect: 'type', editorLanguage: 'markdown' },
    elements: { namedItem: (name) => (name === 'type' ? type : null) },
    hasAttribute: (name) => ['data-create-page-form', 'data-native-submit'].includes(name),
    ownerDocument: { defaultView: view },
  });
}

const submitEvent = () => new Event('submit', { cancelable: true });

test('a version stays editable until confirmation, then locks through reload and history restore', async () => {
  const form = creationForm();
  form.hasAttribute = () => false;
  const view = form.ownerDocument.defaultView;
  const request = Promise.withResolvers();
  const events = [];
  form.addEventListener('artifactflow:editor-saved', () => events.push(['saved', form.inert]));
  view.location.reload = () => events.push(['reload', form.inert]);
  let posts = 0;
  const submit = editorSubmitHandler(
    form,
    () => {},
    async () => {
      posts++;
      return posts === 1 ? false : request.promise;
    },
  );
  await submit(submitEvent());
  assert.equal(form.inert, false);
  assert.deepEqual(events, []);
  const saving = submit(submitEvent());
  assert.equal(form.inert, false);
  await submit(submitEvent());
  assert.equal(posts, 2);
  request.resolve('01j00000000000000000000000');
  await saving;
  assert.deepEqual(events, [
    ['saved', true],
    ['reload', true],
  ]);
  await submit(submitEvent());
  assert.equal(posts, 2);
  assert.equal(form.inert, true);
  view.dispatchEvent(Object.assign(new Event('pageshow'), { persisted: true }));
  assert.equal(form.inert, false);
});

test('creation blocks repeated submits during the POST and after confirmation until navigation', async () => {
  const form = creationForm();
  form.dataset.editorLanguage = 'html';
  const request = Promise.withResolvers();
  let posts = 0;
  const submit = editorSubmitHandler(
    form,
    () => {},
    () => {
      posts++;
      return request.promise;
    },
  );
  const first = submit(submitEvent());
  assert.equal(form.inert, true);
  const pending = submitEvent();
  await submit(pending);
  assert.equal(pending.defaultPrevented, true);
  request.resolve(true);
  await first;
  const navigating = submitEvent();
  await submit(navigating);
  assert.equal(navigating.defaultPrevented, true);
  assert.equal(form.inert, true);
  assert.equal(posts, 1);

  const restored = Object.assign(new Event('pageshow'), { persisted: true });
  form.ownerDocument.defaultView.dispatchEvent(restored);
  assert.equal(form.inert, false);
  await submit(submitEvent());
  assert.equal(posts, 2);
});

test('a failed creation unlocks the form for a corrected submission', async () => {
  const form = creationForm();
  form.dataset.editorLanguage = 'html';
  let posts = 0;
  const submit = editorSubmitHandler(
    form,
    () => {},
    async () => ++posts === 2,
  );
  await submit(submitEvent());
  assert.equal(form.inert, false);
  await submit(submitEvent());
  assert.equal(posts, 2);
  assert.equal(form.inert, true);
});

test('the live page type chooses JSON or native submission even if the editor language is stale', async () => {
  const form = creationForm();
  const saves = [];
  const submit = editorSubmitHandler(
    form,
    () => {},
    async (options) => {
      saves.push(options);
      return false;
    },
  );
  const html = submitEvent();
  await submit(html);
  assert.equal(html.defaultPrevented, true);
  assert.deepEqual(saves, [{ creating: true, language: 'html' }]);

  form.type.value = 'markdown';
  form.dataset.editorLanguage = 'html';
  const markdown = submitEvent();
  await submit(markdown);
  assert.equal(markdown.defaultPrevented, false);
  assert.equal(saves.length, 1);
});

test('a stale creation form only navigates after a confirmed page creation', async () => {
  const origin = 'https://example.test';
  const page_uid = '01j00000000000000000000000';
  const result = { saved: true, page_uid, url: `/pages/${page_uid}` };
  const invalid = Response.json({ errors: { content: ['Limit changed.'] } }, { status: 422 });
  await assert.rejects(confirmedCreation(invalid, origin), /Limit changed/);
  await assert.rejects(confirmedCreation(new Response('Rejected', { status: 413 }), origin), /413/);
  await assert.rejects(confirmedCreation(new Response('<p>Sign in</p>'), origin));
  await assert.rejects(
    confirmedCreation(
      Response.json({ ...result, url: '//other.test/' + page_uid }, { status: 201 }),
      origin,
    ),
  );
  await assert.rejects(confirmedCreation(Response.json(result), origin));
  assert.equal(
    await confirmedCreation(Response.json(result, { status: 201 }), origin),
    origin + result.url,
  );
});

test('editing HTML preserves leading and trailing newlines and counts the restored bytes', async () => {
  for (const [style, ending] of [
    ['lf', '\n'],
    ['crlf', '\r\n'],
    ['cr', '\r'],
  ]) {
    const source = '\n<p>Old</p>\n';
    const expected = ending + '<p>Old</p>' + ending + '<p>New</p>';
    const file = htmlSourceFile(source + '<p>New</p>', expected.length, style);
    assert.equal(await file.text(), expected);
    assert.throws(
      () => htmlSourceFile(source + '<p>New</p>', expected.length - 1, style),
      /size limit/,
    );
  }
});

test('only an explicit version confirmation acknowledges an editor save', async () => {
  const version_uid = '01j00000000000000000000000';
  const confirmation = { saved: true, version_uid };
  assert.equal(await confirmedVersion(Response.json(confirmation)), version_uid);
  const followed = Response.json(confirmation);
  Object.defineProperty(followed, 'redirected', { value: true });
  for (const response of [
    followed,
    new Response('<html>Validation failed</html>'),
    Response.json({ saved: true }),
    Response.json({ version_uid }),
    Response.json(confirmation, { status: 500 }),
    new Response(null, { status: 204 }),
  ]) {
    await assert.rejects(confirmedVersion(response));
  }
});

test('validation, conflicting updates and oversized requests leave a useful error', async () => {
  const invalid = Response.json({ errors: { content: ['Page too large.'] } }, { status: 422 });
  await assert.rejects(confirmedVersion(invalid), /Page too large/);
  await assert.rejects(
    confirmedVersion(new Response('Page changed', { status: 409 })),
    /Page changed/,
  );
  await assert.rejects(confirmedVersion(new Response('', { status: 413 })), /413/);
});

test('multipart editor source preserves LF and UTF-8 bytes at the exact limit', async () => {
  const start = '<p>café</p>' + '\n'.repeat(1008);
  const source = start + 'a'.repeat(6 * 1024 * 1024 - Buffer.byteLength(start));
  const data = new FormData();
  data.set('content', source);
  data.set('mode', 'html_paste');
  setHtmlSource(data, htmlSourceFile(source, 6 * 1024 * 1024));
  const body = await new Request('https://example.test', { method: 'POST', body: data }).formData();
  assert.equal(body.has('content'), false);
  assert.equal(body.get('mode'), 'html_paste');
  assert.equal(body.get('html_source').size, 6 * 1024 * 1024);
  assert.equal(await body.get('html_source').text(), source);
  assert.throws(() => htmlSourceFile(source + '!', 6 * 1024 * 1024), /size limit/);
});

test('file previews preserve a UTF-8 BOM and reject invalid bytes instead of replacing them', async () => {
  const source = '\uFEFF<p>Old</p>\r\n';
  assert.equal(await readHtmlFile(new File([source], 'report.html')), source);
  await assert.rejects(readHtmlFile(new File([Uint8Array.of(255)], 'invalid.html')), /UTF-8/);
});

test('switching a source off excludes its control without clearing the selection', () => {
  const section = {};
  for (const control of [
    { type: 'file', value: 'report.html' },
    { type: 'textarea', value: '<p>draft</p>' },
  ]) {
    const original = control.value;
    setSourceActive(section, control, false);
    assert.equal(section.hidden, true);
    assert.equal(control.disabled, true);
    setSourceActive(section, control, true);
    assert.equal(control.disabled, false);
    assert.equal(section.hidden, false);
    assert.equal(control.value, original);
  }
});
