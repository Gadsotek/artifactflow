import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
// Keep setup diagnostics in the existing pre-browser tooling gate.
import './e2e-app-command.test.mjs';

test('Playwright pin provides the WebKit navigation fix', () => {
  const { devDependencies } = JSON.parse(readFileSync(new URL('../package.json', import.meta.url)));
  const version = devDependencies['@playwright/test'];

  if (version === '1.66.0-alpha-2026-12-06') return;

  const stable = /^(\d+)\.(\d+)\.\d+$/u.exec(version);
  assert.ok(stable, `Playwright ${version} is an unreviewed pin. See tests/e2e/README.md.`);

  const [major, minor] = stable.slice(1).map(Number);
  assert.ok(
    major > 1 || (major === 1 && minor >= 66),
    `Playwright ${version} predates the WebKit navigation fix. See tests/e2e/README.md.`,
  );
});

test('CI browser dependency setup preserves signed sources and bounds installation', () => {
  execFileSync(
    'python3',
    [fileURLToPath(new URL('./playwright-os-dependencies.test.py', import.meta.url))],
    { encoding: 'utf8' },
  );
});

for (const ci of [false, true]) {
  test(`HTML reports allow the runner to exit and clean up (${ci ? 'CI' : 'local'})`, async () => {
    const previousCi = process.env.CI;

    try {
      if (ci) process.env.CI = 'true';
      else delete process.env.CI;

      const { default: config } = await import(
        new URL(`../playwright.config.ts?ci=${ci}`, import.meta.url)
      );
      const htmlReporter = config.reporter.find(([name]) => name === 'html');

      assert.ok(htmlReporter, 'Keep the HTML report available for manual inspection.');
      assert.equal(
        htmlReporter[1]?.open,
        'never',
        'Report serving must not hold test cleanup open.',
      );
    } finally {
      if (previousCi === undefined) delete process.env.CI;
      else process.env.CI = previousCi;
    }
  });
}
