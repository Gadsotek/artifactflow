import { expect, test, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { fileURLToPath } from 'node:url';

const baseUrl = (process.env.PLAYWRIGHT_BASE_URL ?? 'http://localhost:18180').replace(/\/$/u, '');
const repoRoot = fileURLToPath(new URL('../..', import.meta.url));
const appCommandTarget = process.env.E2E_APP_COMMAND_TARGET ?? 'run-e2e-app-cmd';

test.use({ screenshot: 'off', trace: 'off', video: 'off' });

function runAppCommand(appCommand: string): void {
  if (!['run-e2e-app-cmd', 'run-app-cmd'].includes(appCommandTarget)) {
    throw new Error('Unsupported e2e app command target.');
  }

  execFileSync('make', [appCommandTarget, `APP_CMD=${appCommand}`], {
    cwd: repoRoot,
    stdio: 'ignore',
  });
}

async function login(page: Page, email: string, password: string): Promise<void> {
  await page.goto(`${baseUrl}/login`, { waitUntil: 'domcontentloaded' });
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password').fill(password);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page).toHaveURL(/\/dashboard$/u);
}

async function createMarkdownPage(
  page: Page,
  title: string,
  parentTitle: string | null = null,
): Promise<string> {
  if (parentTitle === null) {
    await page.goto(`${baseUrl}/pages/create`, { waitUntil: 'domcontentloaded' });
  } else {
    await expect(page.getByRole('link', { name: 'New page', exact: true })).not.toHaveAttribute(
      'href',
      /parent_page_uid=[0-9a-hjkmnp-tv-z]{26}/u,
    );
    await page.getByLabel('More actions', { exact: true }).click();
    await page.getByRole('link', { name: 'Add child page', exact: true }).click();
    await expect(page.locator('select[name="parent_page_uid"] option:checked')).toHaveText(
      parentTitle,
    );
  }

  const editorForm = page.locator('[data-content-editor]');
  await expect(editorForm).toHaveAttribute('data-editor-ready', 'true');

  const workspaceUid = await page.locator('select[name="workspace_uid"]').inputValue();
  await page.locator('input[name="title"]').fill(title);

  if (parentTitle !== null) {
    await page.locator('select[name="parent_page_uid"]').selectOption({ label: parentTitle });
  }

  const editor = page.getByRole('textbox', { name: 'Page content' });
  await editor.fill(`# ${title}`);
  await expect(page.locator('[data-editor-textarea]')).toHaveValue(`# ${title}`);
  await page.getByRole('button', { name: 'Save page' }).click();
  await expect(page).toHaveURL(/\/pages\/[0-9a-hjkmnp-tv-z]{26}$/u);

  return workspaceUid;
}

test('artifact detail actions and grouped disclosure work with keyboard and touch layouts', async ({
  page,
}, testInfo) => {
  const suffix = randomUUID().replaceAll('-', '').slice(0, 10);
  const email = `detail-${suffix}@example.test`;
  const password = `af${randomUUID().replaceAll('-', '')}`;
  runAppCommand(
    `php artisan artifactflow:create-user --name=Documentation --email=${email} --password=${password}`,
  );
  await login(page, email, password);
  await page.goto('/pages/create');
  const form = page.locator('[data-content-editor]');
  await expect(form).toHaveAttribute('data-editor-ready', 'true');
  await page.locator('select[name="type"]').selectOption('html_artifact');
  await page.locator('select[name="mode"]').selectOption('html_paste');
  await expect(form).toHaveAttribute('data-editor-language', 'html');
  await page.locator('input[name="title"]').fill('Integration testing guide');
  await page.locator('textarea[name="description"]').fill(
    'QA reference for the connection wizard, background sync, and invoice export.',
  );
  await page.locator('[data-source-editor-mount] .cm-content').fill(
    '<!doctype html><html lang="en"><title>Release checks</title><body><h1>Release checks</h1>' +
    '<p>Verify the connection wizard before running the first sync.</p></body></html>',
  );
  await page.getByRole('button', { name: 'Save page' }).click();
  await expect(page).toHaveURL(/\/pages\/[0-9a-hjkmnp-tv-z]{26}$/u);
  await page.reload();

  const actions = page.getByRole('group', { name: 'Page actions', exact: true });
  const more = page.getByLabel('More actions', { exact: true });
  const details = page.getByRole('group', { name: 'Page details' });
  const metadata = details.getByRole('button', { name: 'Metadata' });
  await expect(actions.getByRole('button', { name: 'Edit HTML source' })).toBeVisible();
  await expect(actions.getByRole('button', { name: 'Share page' })).toBeVisible();
  await expect(actions.getByRole('button', { name: 'Copy page link' })).toBeVisible();
  await expect(details).toBeHidden();
  await more.focus();
  await page.keyboard.press('Enter');
  await page.keyboard.press('Tab');
  await expect(metadata).toBeFocused();
  await expect(metadata).toHaveAttribute('data-editor-dialog-trigger-ready', '');
  await page.keyboard.press('Enter');
  const dialog = page.getByRole('dialog', { name: 'Metadata' });
  await expect(dialog).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(details).toBeHidden();
  await expect(more).toBeFocused();
  await more.press('Space');
  await metadata.press('Escape');
  await expect(more).toBeFocused();
  await expect(details).toBeHidden();

  for (const [width, height, theme] of [
    [1440, 900, 'dark'],
    [390, 844, 'light'],
    [320, 568, 'dark'],
  ] as const) {
    await page.setViewportSize({ width, height });
    await page.emulateMedia({ colorScheme: theme });
    await more.click();
    const organize = page.getByRole('group', { name: 'Organize' });
    await expect(organize.getByRole('link', { name: 'Add child page' })).toBeVisible();
    const panel = page.locator('.af-more-tools[open] > div');
    await expect(panel).toBeInViewport({ ratio: 1 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    if (process.env.E2E_DETAIL_SCREENSHOTS === '1') {
      await page.screenshot({ path: testInfo.outputPath(`detail-${width}-menu.png`), animations: 'disabled' });
    }
    await page.getByRole('heading', { name: 'Integration testing guide', exact: true }).first().click();
    await expect(details).toBeHidden();
    if (process.env.E2E_DETAIL_SCREENSHOTS === '1') {
      await page.screenshot({ path: testInfo.outputPath(`detail-${width}.png`), animations: 'disabled' });
    }
  }
});

test('Library and Overview visually nest a child page beneath its visible parent', async ({
  page,
}) => {
  const suffix = randomUUID().replaceAll('-', '').slice(0, 10);
  const email = `library-hierarchy-${suffix}@example.test`;
  const password = `af${randomUUID().replaceAll('-', '')}`;
  const parentTitle = `Parent ${suffix}`;
  const childTitle = `Child ${suffix}`;

  runAppCommand(
    `php artisan artifactflow:create-user --name=LibraryHierarchyE2E --email=${email} --password=${password}`,
  );

  await login(page, email, password);
  const workspaceUid = await createMarkdownPage(page, parentTitle);
  const childWorkspaceUid = await createMarkdownPage(page, childTitle, parentTitle);
  expect(childWorkspaceUid).toBe(workspaceUid);
  await page.goto(`${baseUrl}/pages?workspace_uid=${workspaceUid}&sort=title`, {
    waitUntil: 'domcontentloaded',
  });

  const parentHeading = page.getByRole('heading', { name: parentTitle, exact: true });
  const childHeading = page.getByRole('heading', { name: childTitle, exact: true });
  const parentRow = page.locator('a[data-page-hierarchy-depth]').filter({ has: parentHeading });
  const childRow = page.locator('a[data-page-hierarchy-depth]').filter({ has: childHeading });

  await expect(parentRow).toHaveAttribute('data-page-hierarchy-depth', '0');
  await expect(childRow).toHaveAttribute('data-page-hierarchy-depth', '1');
  await expect(childRow.getByText(`Under ${parentTitle}`, { exact: true })).toBeVisible();

  const parentX = await parentHeading.evaluate((element) => element.getBoundingClientRect().x);
  const childX = await childHeading.evaluate((element) => element.getBoundingClientRect().x);

  expect(childX - parentX).toBeGreaterThan(20);

  const filteredLibrary = page.url();
  await childRow.click();
  const back = page.getByRole('link', { name: 'Back to results' });
  await expect(back).toHaveAttribute('href', filteredLibrary);
  await back.click();
  await expect(page).toHaveURL(filteredLibrary);

  await page.goto(`${baseUrl}/dashboard`, { waitUntil: 'domcontentloaded' });
  const overviewParentHeading = page.getByRole('heading', { name: parentTitle, exact: true });
  const overviewChildHeading = page.getByRole('heading', { name: childTitle, exact: true });
  const overviewParentRow = page
    .locator('a[data-page-hierarchy-depth]')
    .filter({ has: overviewParentHeading });
  const overviewChildRow = page
    .locator('a[data-page-hierarchy-depth]')
    .filter({ has: overviewChildHeading });

  await expect(overviewParentRow).toHaveAttribute('data-page-hierarchy-depth', '0');
  await expect(overviewChildRow).toHaveAttribute('data-page-hierarchy-depth', '1');
  await expect(overviewChildRow.getByText(`Under ${parentTitle}`, { exact: true })).toBeVisible();

  const overviewParentX = await overviewParentHeading.evaluate(
    (element) => element.getBoundingClientRect().x,
  );
  const overviewChildX = await overviewChildHeading.evaluate(
    (element) => element.getBoundingClientRect().x,
  );

  expect(overviewChildX - overviewParentX).toBeGreaterThan(20);
});
