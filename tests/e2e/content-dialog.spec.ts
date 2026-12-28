import { expect, test, type Page } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { runAppCommand } from './helpers/app-command';

async function openCreationForm(page: Page, format: 'HTML' | 'Markdown') {
  if (process.env.E2E_APP_COMMAND_TARGET !== 'run-e2e-app-cmd') {
    throw new Error('This test requires the isolated make e2e environment.');
  }

  const suffix = randomUUID().replaceAll('-', '');
  const email = `editor-dialog-${suffix}@example.test`;
  const password = `af${suffix}`;
  runAppCommand(
    `php artisan artifactflow:create-user --name=EditorDialogE2E --email=${email} --password=${password}`,
    'Failed to prepare the editor dialog e2e account',
  );

  await page.goto('/login');
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page).toHaveURL(/\/dashboard$/u);

  await page.goto('/pages/create');
  const createEditor = page.locator('[data-content-editor]');
  await expect(createEditor).toHaveAttribute('data-editor-ready', 'true');
  await page.locator('input[name="title"]').fill(`${format} editor dialog ${suffix.slice(0, 8)}`);
  return createEditor;
}

async function openSavedEditor(page: Page, format: 'HTML' | 'Markdown') {
  const create = await openCreationForm(page, format);
  const html = format === 'HTML';
  if (html) {
    await create.locator('[name=type]').selectOption('html_artifact');
    await create.locator('[name=mode]').selectOption('html_upload');
    await create.locator('[name=html_file]').setInputFiles({
      name: 'report.html',
      mimeType: 'text/html',
      buffer: Buffer.from('<p>Old report</p>'),
    });
  } else {
    await create.locator('[data-rich-markdown-editor]').fill('Old report');
  }

  await create.getByRole('button', { name: 'Save page' }).click();
  await expect(page).toHaveURL(/\/pages\/[0-9a-hjkmnp-tv-z]{26}$/u);
  const open = page.getByRole('button', {
    name: html ? 'Edit HTML source' : 'Edit Markdown',
    exact: true,
  });
  const form = page.locator('[data-editor-dialog] [data-content-editor]');
  await expect(form).toHaveAttribute('data-editor-ready', 'true');
  await expect(open).toHaveAttribute('data-editor-dialog-trigger-ready', '');
  await open.click();
  return {
    form,
    open,
    source: form.locator('[data-editor-textarea]'),
    surface: form.locator(html ? '.cm-content' : '[data-rich-markdown-editor]'),
    save: form.getByRole('button', { name: 'Save new version' }),
  };
}

type SavedEditor = Awaited<ReturnType<typeof openSavedEditor>>;

async function holdEditorBundle(page: Page) {
  const manifest = JSON.parse(
    readFileSync(new URL('../../public/build/manifest.json', import.meta.url), 'utf8'),
  );
  const asset = '**/build/' + manifest['resources/js/content-editor.js'].file;
  const requested = Promise.withResolvers<void>();
  const gate = Promise.withResolvers<void>();
  await page.route(
    asset,
    async (route) => {
      requested.resolve();
      await gate.promise;
      await route.continue();
    },
    { times: 1 },
  );
  return { requested: requested.promise, release: gate.resolve };
}

async function saveAndReopen(page: Page, editor: SavedEditor) {
  const navigated = page.waitForEvent('framenavigated', (frame) => frame === page.mainFrame());
  await editor.save.click();
  await navigated;
  await expect(editor.open).toHaveAttribute('data-editor-dialog-trigger-ready', '');
  await editor.open.click();
  await expect(editor.form).toHaveAttribute('data-editor-ready', 'true');
}

test('Markdown source survives rich view, reopening and summary-only saves', async ({ page }) => {
  const editor = await openSavedEditor(page, 'Markdown');
  const sourceTab = editor.form.getByRole('tab', { name: 'Markdown source' });
  const richTab = editor.form.getByRole('tab', { name: 'Rich editor' });
  const draft = [
    'New *report* with [notes][main]',
    '',
    '~~~text',
    'first',
    '',
    '',
    'fourth',
    '~~~',
    '',
    '[main]: /docs/notes',
    '[future]: /docs/next',
  ].join('\n');

  // A fresh source edit must supersede even a previously edited rich view.
  await editor.surface.fill('Interim rich draft');
  await sourceTab.click();
  const code = editor.form.locator('.cm-content');
  await code.click();
  await page.keyboard.press('ControlOrMeta+a');
  await page.keyboard.insertText(draft);
  await expect(editor.source).toHaveValue(draft);
  await richTab.click();
  await expect(editor.surface.locator('em')).toHaveText('report');
  await saveAndReopen(page, editor);
  await expect(editor.source).toHaveValue(draft);

  await editor.form.locator('[name=change_summary]').fill('Summary only');
  await saveAndReopen(page, editor);
  await sourceTab.click();
  await expect(editor.source).toHaveValue(draft);
  await richTab.click();
  await editor.surface.locator('p').first().click();
  await page.keyboard.press('Home');
  await page.keyboard.type('Edited ');
  await expect(editor.source).toHaveValue(/^Edited New /u);
  await saveAndReopen(page, editor);
  await expect(editor.source).toHaveValue(/^Edited New /u);
  await expect(editor.source).toHaveValue(/first\n\n\nfourth/u);
});

test('Markdown remains editable during a slow save and keeps the newer draft', async ({ page }) => {
  const editor = await openSavedEditor(page, 'Markdown');
  const posted = Promise.withResolvers<void>();
  const gate = Promise.withResolvers<void>();
  await page.route(
    '**/versions',
    async (route) => {
      const response = await route.fetch();
      posted.resolve();
      await gate.promise;
      await route.fulfill({ response });
    },
    { times: 1 },
  );
  try {
    await editor.surface.fill('First revision');
    await editor.save.click();
    await posted.promise;
    await editor.surface.fill('Later revision');
  } finally {
    gate.resolve();
  }
  await expect(editor.form.locator('[data-editor-status]')).toContainText('Unsaved changes remain');
  await saveAndReopen(page, editor);
  await expect(editor.source).toHaveValue('Later revision');
});

for (const format of ['HTML', 'Markdown'] as const) {
  test(format + ' locks a confirmed version until the reload finishes', async ({ page }) => {
    const editor = await openSavedEditor(page, format);
    const draft = format === 'HTML' ? '<p>New report</p>' : 'New report';
    await editor.surface.fill(draft);
    await expect(editor.source).toHaveValue(draft);
    const gate = Promise.withResolvers<void>();
    const pending = Promise.withResolvers<void>();
    await page.route(
      page.url(),
      async (route) => {
        pending.resolve();
        await gate.promise;
        await route.continue();
      },
      { times: 1 },
    );

    // Playwright may queue keyboard input behind the very navigation we hold.
    // Try to refocus the actual editing surface from the old document instead.
    type LockState = { inert: boolean; acceptsFocus: boolean };
    let lock: LockState | undefined;
    await page.exposeFunction('reportVersionLock', (value: LockState) => {
      lock = value;
    });
    await editor.surface.evaluate((surface: HTMLElement) => {
      const form = surface.closest('form')!;
      form.addEventListener(
        'artifactflow:editor-saved',
        () => {
          setTimeout(() => {
            surface.focus();
            const observer = window as Window & { reportVersionLock(value: LockState): void };
            observer.reportVersionLock({
              inert: form.inert,
              acceptsFocus: form.contains(document.activeElement),
            });
          }, 0);
        },
        { once: true },
      );
    });
    await editor.surface.click();
    await expect(editor.surface).toBeFocused();
    await page.keyboard.press('End');
    const navigated = page.waitForEvent('framenavigated', (frame) => frame === page.mainFrame());
    try {
      await page.keyboard.press('ControlOrMeta+s');
      await pending.promise;
      await expect.poll(() => lock).toEqual({ inert: true, acceptsFocus: false });
    } finally {
      gate.resolve();
    }
    await navigated;
    await expect(editor.open).toHaveAttribute('data-editor-dialog-trigger-ready', '');
    await editor.open.click();
    await expect(editor.source).toHaveValue(draft);
  });

  test(format + ' keeps the focused selection while the editor loads', async ({ page }) => {
    const editor = await openSavedEditor(page, format);
    const bundle = await holdEditorBundle(page);
    const html = format === 'HTML';
    try {
      await page.reload({ waitUntil: 'domcontentloaded' });
      await bundle.requested;
      await expect(editor.open).toHaveAttribute('data-editor-dialog-trigger-ready', '');
      await editor.open.click();
      await editor.source.fill(html ? '<p>Early report</p>' : 'Early report');
      await editor.source.evaluate(
        (area: HTMLTextAreaElement, offset) => {
          area.setSelectionRange(offset, offset + 5, 'backward');
        },
        html ? 3 : 0,
      );
      await expect(editor.source).toBeFocused();
    } finally {
      bundle.release();
    }
    await expect(editor.form).toHaveAttribute('data-editor-ready', 'true');
    await page.keyboard.type('Final');
    const expected = html ? '<p>Final report</p>' : 'Final report';
    await expect(editor.source).toHaveValue(expected);
    await saveAndReopen(page, editor);
    await expect(editor.source).toHaveValue(expected);
  });
}

test('Markdown keeps a caret inside formatting delimiters in source view during startup', async ({
  page,
}) => {
  const editor = await openSavedEditor(page, 'Markdown');
  const bundle = await holdEditorBundle(page);
  try {
    await page.reload({ waitUntil: 'domcontentloaded' });
    await bundle.requested;
    await expect(editor.open).toHaveAttribute('data-editor-dialog-trigger-ready', '');
    await editor.open.click();
    await editor.source.fill('A **bold** word');
    await editor.source.evaluate((area: HTMLTextAreaElement) => area.setSelectionRange(4, 4));
  } finally {
    bundle.release();
  }
  await expect(editor.form.locator('.cm-content')).toBeFocused();
  await page.keyboard.type('very ');
  await expect(editor.source).toHaveValue('A **very bold** word');
  await saveAndReopen(page, editor);
  await expect(editor.source).toHaveValue('A **very bold** word');
});

for (const { draft, save } of [
  { draft: 'New report', save: 'button' },
  { draft: 'New *report*', save: 'shortcut' },
]) {
  test(`early Markdown edits survive rich editor startup, save by ${save} and reopen`, async ({
    page,
  }) => {
    await openCreationForm(page, 'Markdown');
    await page.getByRole('textbox', { name: 'Page content' }).fill('Old report');
    const bundle = await holdEditorBundle(page);
    const open = page.getByRole('button', { name: 'Edit Markdown', exact: true });
    const dialog = page.getByRole('dialog', { name: 'Edit Markdown', exact: true });
    const source = dialog.locator('[data-editor-textarea]');
    const rich = dialog.locator('[data-rich-markdown-editor]');
    try {
      await page.getByRole('button', { name: 'Save page' }).click({ noWaitAfter: true });
      await bundle.requested;
      await expect(open).toHaveAttribute('data-editor-dialog-trigger-ready', '');
      await open.click();
      await expect(source).toBeVisible();
      await expect(source).toHaveValue('Old report');
      await source.fill(draft);
    } finally {
      bundle.release();
    }

    await expect(rich).toBeVisible();
    await expect(rich).toHaveText('New report');
    if (save === 'shortcut') {
      await expect(rich.locator('em')).toHaveText('report');
      await rich.click();
      await page.keyboard.press('ControlOrMeta+s');
    } else {
      await dialog.getByRole('button', { name: 'Save new version' }).click();
    }
    await expect(page.locator('.af-document-canvas')).toContainText('New report');
    await expect(open).toHaveAttribute('data-editor-dialog-trigger-ready', '');
    await open.click();
    await expect(source).toHaveValue(draft);
  });
}

for (const format of ['HTML', 'Markdown'] as const) {
  test(`${format} edit dialog keeps its save actions visible on desktop and mobile`, async ({
    page,
  }) => {
    const createEditor = await openCreationForm(page, format);
    if (format === 'HTML') {
      await page.locator('select[name="type"]').selectOption('html_artifact');
      await page.locator('select[name="mode"]').selectOption('html_paste');
      await expect(createEditor).toHaveAttribute('data-editor-language', 'html');
      await expect(createEditor).toHaveAttribute('data-editor-ready', 'true');
      await createEditor.locator('.cm-content').fill('<p>Editor dialog test</p>\n'.repeat(250));
    } else {
      await page
        .getByRole('textbox', { name: 'Page content' })
        .fill('Editor dialog test\n\n'.repeat(250));
    }
    await page.getByRole('button', { name: 'Save page' }).click();
    await expect(page).toHaveURL(/\/pages\/[0-9a-hjkmnp-tv-z]{26}$/u);

    const dialogName = format === 'HTML' ? 'Edit HTML source' : 'Edit Markdown';
    const openEditor = page.getByRole('button', { name: dialogName, exact: true });
    const dialog = page.getByRole('dialog', { name: dialogName, exact: true });

    for (const viewport of [
      { width: 1440, height: 900 },
      { width: 2464, height: 1497 },
      { width: 390, height: 844 },
    ]) {
      await test.step(`${viewport.width}×${viewport.height}`, async () => {
        await page.setViewportSize(viewport);
        await expect(openEditor).toHaveAttribute('data-editor-dialog-trigger-ready', '');
        await openEditor.click();
        await expect(dialog.locator('[data-content-editor]')).toHaveAttribute(
          'data-editor-ready',
          'true',
        );

        await expect(dialog.getByRole('button', { name: 'Save new version' })).toBeInViewport({
          ratio: 1,
        });
        await expect(dialog.getByRole('button', { name: 'Copy draft' })).toBeInViewport({
          ratio: 1,
        });
        await expect(dialog.getByRole('link', { name: 'Open current version' })).toBeInViewport({
          ratio: 1,
        });

        if (format === 'HTML') {
          await expect(dialog.getByLabel('Replace from HTML file')).toBeInViewport({ ratio: 1 });
          await expect(dialog.getByRole('button', { name: 'Upload replacement' })).toBeInViewport({
            ratio: 1,
          });
        } else {
          await expect(dialog.getByLabel('Replace from HTML file')).toHaveCount(0);
        }

        await dialog.getByRole('button', { name: 'Close content editor' }).click();
        await expect(dialog).toBeHidden();
      });
    }
  });
}
