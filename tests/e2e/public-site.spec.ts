import { expect, test, type Locator } from '@playwright/test';
import path from 'node:path';

test.beforeEach(async ({ page }) => {
  // Serve the actual public files in-browser without a deployment or app database.
  await page.route('http://public-site.test/**', async (route) => {
    const pathname = new URL(route.request().url()).pathname;
    const files: Record<string, string> = {
      '/': 'site/index.html',
      '/security/': 'site/security/index.html',
      '/workflow/': 'site/workflow/index.html',
      '/guides/ai-artifact-storage/': 'site/guides/ai-artifact-storage/index.html',
      '/assets/site.css': 'site/assets/site.css',
      '/assets/home.css': 'site/assets/home.css',
      '/assets/workflow.css': 'site/assets/workflow.css',
      '/assets/theme.js': 'site/assets/theme.js',
      '/assets/site.js': 'site/assets/site.js',
    };
    const file = /^\/assets\/[a-z0-9-]+\.(?:jpg|avif|svg)$/u.test(pathname)
      ? `site${pathname}`
      : files[pathname];

    if (file) {
      await route.fulfill({ path: path.resolve(file) });
    } else {
      await route.fulfill({ status: 204, body: '' });
    }
  });
});

async function expectCenteredThumb(toggle: Locator, dark: boolean): Promise<void> {
  const offset = await toggle.evaluate((button, isDark) => {
    const thumb = getComputedStyle(button, '::after');
    const buttonStyle = getComputedStyle(button);
    const bounds = button.getBoundingClientRect();
    const icon = button.querySelectorAll('svg')[isDark ? 1 : 0].getBoundingClientRect();
    const transform = new DOMMatrixReadOnly(thumb.transform);
    const centerX =
      bounds.left +
      parseFloat(buttonStyle.borderLeftWidth) +
      parseFloat(thumb.left) +
      parseFloat(thumb.width) / 2 +
      transform.m41;
    const centerY =
      bounds.top +
      parseFloat(buttonStyle.borderTopWidth) +
      parseFloat(thumb.top) +
      parseFloat(thumb.height) / 2 +
      transform.m42;

    return {
      x: Math.abs(centerX - icon.left - icon.width / 2),
      y: Math.abs(centerY - icon.top - icon.height / 2),
      edge: isDark
        ? bounds.right - centerX - parseFloat(thumb.width) / 2
        : centerX - parseFloat(thumb.width) / 2 - bounds.left,
      top: centerY - parseFloat(thumb.height) / 2 - bounds.top,
      bottom: bounds.bottom - centerY - parseFloat(thumb.height) / 2,
    };
  }, dark);

  expect(offset.x, 'The selected icon and thumb should share a horizontal center').toBeLessThan(
    0.75,
  );
  expect(offset.y, 'The selected icon and thumb should share a vertical center').toBeLessThan(0.75);
  expect(
    offset.edge,
    'The thumb needs breathing room at the end of the pill',
  ).toBeGreaterThanOrEqual(5);
  expect(Math.abs(offset.edge - offset.top), 'End and top insets should match').toBeLessThan(0.75);
  expect(Math.abs(offset.edge - offset.bottom), 'End and bottom insets should match').toBeLessThan(
    0.75,
  );
}

for (const width of [1280, 390]) {
  for (const colorScheme of ['light', 'dark'] as const) {
    test.describe(`public website at ${width}px with system ${colorScheme}`, () => {
      test.use({
        viewport: { width, height: 844 },
        colorScheme,
        contextOptions: { reducedMotion: 'reduce' },
      });

      test('theme switch stays centered when toggled and reloaded', async ({ page }) => {
        await page.goto('http://public-site.test/');
        expect(
          await page.evaluate(() => window.matchMedia('(prefers-reduced-motion: reduce)').matches),
          'Geometry checks require reduced motion to be active in the browser context',
        ).toBe(true);
        const toggle = page.getByRole('button', { name: /Switch to .* theme/ });
        expect(
          await toggle.evaluate((button) => getComputedStyle(button, '::after').transitionDuration),
          'The thumb should move immediately when reduced motion is requested',
        ).toBe('0s');
        const initiallyDark = colorScheme === 'dark';
        await expect(toggle).toHaveAttribute('aria-pressed', String(initiallyDark));
        await expectCenteredThumb(toggle, initiallyDark);

        await toggle.focus();
        await page.keyboard.press('Space');
        await expect(toggle).toBeFocused();
        await expect(toggle).toHaveAttribute('aria-pressed', String(!initiallyDark));
        await expectCenteredThumb(toggle, !initiallyDark);
        await expect(page.locator('[style]')).toHaveCount(0);

        await page.reload();
        await expect(toggle).toHaveAttribute('aria-pressed', String(!initiallyDark));
        await expectCenteredThumb(toggle, !initiallyDark);
      });

      test('article card groups leave room for the following content', async ({ page }) => {
        for (const pathname of ['/security/', '/guides/ai-artifact-storage/']) {
          await page.goto(`http://public-site.test${pathname}`);
          const groups = page.locator('.split-cards:has(+ p), .detail-list:has(+ .page-links)');
          expect(await groups.count()).toBeGreaterThan(0);

          for (const group of await groups.all()) {
            const gap = await group.evaluate((element) => {
              const next = element.nextElementSibling!;
              return next.getBoundingClientRect().top - element.getBoundingClientRect().bottom;
            });
            expect(
              gap,
              `${pathname} should separate card groups from the next block`,
            ).toBeGreaterThanOrEqual(24);
          }
        }
      });

      test('planner compares two revisions locally and opens the real screenshot', async ({ page }) => {
        const external: string[] = [];
        page.on('request', (request) => {
          if (new URL(request.url()).origin !== 'http://public-site.test') {
            external.push(request.url());
          }
        });
        await page.goto('http://public-site.test/');
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(
          'A home for everything you build with AI.',
        );
        if (process.env.E2E_MARKETING_CAPTURE === 'automatic') {
          await page.screenshot({
            path: `storage/framework/testing/marketing-capture/home-${width}-${colorScheme}.png`,
            caret: 'initial',
          });
        }
        const result = page.locator('#capacity');
        const teamLink = page.locator('.planner-head code');
        await expect(teamLink).toBeVisible();
        const originalUrl = await teamLink.innerText();
        const leave = page.getByRole('slider', { name: /Planned leave/ });
        const preview = page.locator('.preview-trigger[href="/assets/app-artifact-live.jpg"]');
        const thumbnail = preview.getByRole('img');
        await expect(thumbnail).toHaveJSProperty('complete', true);
        await expect(thumbnail).not.toHaveJSProperty('naturalWidth', 0);
        await expect(result).toHaveText('39');
        await expect(leave).toHaveValue('4');
        await leave.press('ArrowRight');
        await expect(leave).toHaveValue('5');
        await leave.press('End');
        await expect(result).toHaveText('32');
        await page.getByRole('radio', { name: /Claude/ }).check();
        await expect(teamLink).toHaveText(originalUrl);
        await expect(leave).toBeDisabled();
        await expect(result).toHaveText('42');
        await page.getByRole('radio', { name: /Claude/ }).press('ArrowRight');
        await expect(teamLink).toHaveText(originalUrl);
        await expect(leave).toBeEnabled();
        await expect(leave).toHaveValue('15');
        await expect(result).toHaveText('32');
        await page.getByRole('slider', { name: /Engineers/ }).press('Home');
        await page.getByRole('slider', { name: /Focus time/ }).press('Home');
        await expect(result).toHaveText('2');
        await preview.click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toBeVisible();
        await expect(dialog.getByRole('img')).toHaveJSProperty('naturalWidth', 1600);
        await page.keyboard.press('Escape');
        await expect(dialog).toBeHidden();
        await page.getByText('Can I share outside my team?').click();
        await expect(page.getByText(/exactly one successful redemption/)).toBeVisible();
        expect(external).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await expect(page.locator('[style]')).toHaveCount(0);
      });

      test('search choices stay in one row and switching results keeps the layout steady', async ({ page }) => {
        await page.goto('http://public-site.test/#search');
        const demo = page.getByRole('group', { name: 'Example searches' });
        const labels = demo.getByRole('radiogroup').locator('label');
        await expect(labels).toHaveCount(3);
        const bounds = await labels.evaluateAll((items) =>
          items.map((item) => {
            const { top, height } = item.getBoundingClientRect();
            return { top, height };
          }),
        );
        const height = await demo.evaluate((element) => element.offsetHeight);
        for (const [index, label] of (await labels.all()).entries()) {
          expect(bounds[index].top).toBe(bounds[0].top);
          expect(bounds[index].height).toBeGreaterThanOrEqual(44);
          await label.click();
          await expect(label.getByRole('radio')).toBeChecked();
          await expect(demo.locator('mark:visible')).toHaveText(await label.innerText());
          expect(await demo.evaluate((element) => element.offsetHeight)).toBe(height);
          if (process.env.E2E_MARKETING_CAPTURE === 'automatic') {
            await demo.screenshot({
              path: `storage/framework/testing/marketing-capture/search-${index}-${width}-${colorScheme}.png`,
            });
          }
        }
      });

      test('setup options stack on mobile and align on desktop', async ({ page }) => {
        await page.goto('http://public-site.test/#self-host');
        const options = page.locator('#self-host article');
        await expect(options).toHaveCount(2);
        const [local, team] = await options.evaluateAll((cards) =>
          cards.map((card) => {
            const { top, bottom, left, right } = card.getBoundingClientRect();
            return { top, bottom, left, right };
          }),
        );
        if (width === 390) {
          expect(team.top).toBeGreaterThan(local.bottom);
        } else {
          expect(team.left).toBeGreaterThan(local.right);
          expect(team.top).toBe(local.top);
        }
      });

      test('agent discovery opens the workflow example without horizontal overflow', async ({ page }) => {
        await page.goto('http://public-site.test/');
        await page.locator('#features a[href="/workflow/#discovery"]').click();
        await expect(page).toHaveURL('http://public-site.test/workflow/#discovery');
        const example = page.locator('#discovery');
        await expect(example).toBeInViewport();
        await expect(example.getByRole('listitem')).toHaveCount(2);
        await expect(page.locator('.journey-steps > li')).toHaveCount(6);
        await expect(
          page.getByRole('heading', { name: 'Sprint capacity planner', exact: true }),
        ).toBeVisible();
        const dimensions = await page.evaluate(() => ({
          content: document.documentElement.scrollWidth,
          viewport: document.documentElement.clientWidth,
        }));
        expect(dimensions.content).toBeLessThanOrEqual(dimensions.viewport);
        await expect(page.locator('[style]')).toHaveCount(0);
      });
    });
  }
}

test.describe('public website without JavaScript', () => {
  test.use({ javaScriptEnabled: false });

  test('example searches reveal a match inside each page by keyboard', async ({ page }) => {
    await page.goto('http://public-site.test/');
    const example = page.getByRole('group', { name: 'Example searches' });
    const query = example.getByRole('radio', { name: 'pilot stores' });
    await expect(query).toBeChecked();
    await query.focus();
    for (const [phrase, title, target] of [
      ['pilot stores', 'Launch brief', '/roadmap/#sharing'],
      ['annual discount', 'Pricing calculator', '/mcp/#example'],
      ['planned leave', 'Sprint capacity planner', '#planner'],
    ]) {
      const selected = example.getByRole('radio', { name: phrase });
      await expect(selected).toBeChecked();
      await expect(example.getByRole('heading', { level: 3 })).toHaveText(title);
      await expect(example.locator('mark:visible')).toHaveText(phrase);
      await expect(example.getByRole('link')).toHaveAttribute('href', target);
      await selected.press('ArrowRight');
    }
    await expect(query).toBeChecked();
  });

  test('the sample and screenshot are still readable', async ({ page }) => {
    await page.goto('http://public-site.test/');
    await expect(page.locator('#capacity')).toHaveText('39');
    await expect(page.getByRole('slider', { name: /Engineers/ })).toBeDisabled();
    const start = page.locator('#top').getByRole('link', { name: 'Self-host ArtifactFlow' });
    await expect(start).toHaveAttribute('href', '/self-hosting/#local');
    await page.locator('.preview-trigger[href="/assets/app-artifact-live.jpg"]').click();
    await expect(page).toHaveURL('http://public-site.test/assets/app-artifact-live.jpg');
  });
});
