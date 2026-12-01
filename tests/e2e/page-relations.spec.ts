import { expect, test, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';

async function savePage(page: Page, title: string): Promise<string> {
  await page.goto('/pages/create');
  await expect(page.locator('[data-content-editor]')).toHaveAttribute('data-editor-ready', 'true');
  await page.locator('input[name="title"]').fill(title);
  await page.getByRole('textbox', { name: 'Page content' }).fill(`# ${title}`);
  await page.getByRole('button', { name: 'Save page' }).click();
  await expect(page).toHaveURL(/\/pages\/[0-9a-hjkmnp-tv-z]{26}$/u);

  return page.url();
}

test('authors relationships and reviews replacement proposals from the navigation', async ({ page }, testInfo) => {
  if (process.env.E2E_APP_COMMAND_TARGET !== 'run-e2e-app-cmd') {
    throw new Error('This test requires the isolated make e2e environment.');
  }
  const suffix = randomUUID().replaceAll('-', '');
  const email = `relations-${suffix}@example.test`;
  const password = `Af${suffix}`;
  execFileSync('make', [
    'run-e2e-app-cmd',
    `APP_CMD=php artisan artifactflow:create-user --name=RelationsE2E --email=${email} --password=${password}`,
  ], { stdio: 'ignore' });
  await page.goto('/login');
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page).toHaveURL(/\/dashboard$/u);

  const original = 'Current accounting rules';
  const replacement = 'Revised accounting rules';
  const originalUrl = await savePage(page, original);
  const replacementUrl = await savePage(page, replacement);
  await page.getByRole('link', { name: 'Add relationship' }).click();
  await expect(page.getByRole('group', { name: 'First page' })).toContainText(replacement);
  await expect(page.getByRole('searchbox', { name: 'Find a related page' })).toBeVisible();

  await page.goto('/dashboard');
  const queueLink = page.getByRole('navigation', { name: 'Primary navigation' }).getByRole('link', { name: 'Review queue' });
  await queueLink.click();
  await expect(page.getByRole('heading', { name: 'Review queue' })).toBeVisible();
  await page.getByRole('link', { name: 'Add relationship' }).click();
  await expect(page.locator('[data-relation-form]')).toHaveAttribute('data-relation-picker-ready', '');
  const source = page.getByRole('searchbox', { name: 'Find the first page' });
  await source.fill(replacement);
  await expect(page.getByRole('button', { name: new RegExp(replacement, 'u') })).toBeVisible();
  await source.press('ArrowDown');
  await page.keyboard.press('Enter');
  await expect(page.getByRole('group', { name: 'First page' })).toContainText(replacement);
  await page.getByRole('searchbox', { name: 'Find a related page' }).fill(original);
  await page.getByRole('button', { name: new RegExp(original, 'u') }).click();
  await page.getByLabel('Relationship', { exact: true }).selectOption('supersedes');
  await page.getByLabel('Note').fill('Replaces the previous approval rules.');
  await page.getByRole('button', { name: 'Save relationship' }).click();
  await expect(page.getByText('Replacement proposed.', { exact: true })).toBeVisible();

  const proposal = page.getByRole('article', { name: 'Replacement proposal' });
  await expect(proposal.getByRole('link', { name: original, exact: true })).toHaveAttribute('href', originalUrl);
  await expect(proposal.getByRole('link', { name: replacement, exact: true })).toHaveAttribute('href', replacementUrl);
  await expect(proposal.getByText('Awaiting review')).toBeVisible();
  if (process.env.E2E_RELATION_SCREENSHOTS === '1') {
    await page.screenshot({ path: testInfo.outputPath('review-queue-desktop.png') });
  }

  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/dashboard');
  await page.getByRole('button', { name: 'Open navigation' }).click();
  await queueLink.click();
  await expect(proposal.getByText('Replaces the previous approval rules.')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Accept replacement' })).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
  if (process.env.E2E_RELATION_SCREENSHOTS === '1') {
    await page.screenshot({ path: testInfo.outputPath('review-queue-mobile.png') });
  }
  await proposal.getByRole('button', { name: 'Accept replacement' }).click();
  await expect(page.getByText('Review saved.', { exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'No proposals to review.' })).toBeVisible();
  await page.goto(originalUrl);
  await expect(page.getByText('This page is deprecated.', { exact: true })).toBeVisible();
  await expect(page.getByRole('link', { name: replacement, exact: true })).toBeVisible();
});
