import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { runAppCommand } from './helpers/app-command';

for (const format of ['HTML', 'Markdown'] as const) {
  test(`${format} edit dialog keeps its save actions visible on desktop and mobile`, async ({
    page,
  }) => {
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
