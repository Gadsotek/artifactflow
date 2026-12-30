import { createHash } from 'node:crypto';
import { readFileSync, realpathSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { createInterface } from 'node:readline/promises';
import { fileURLToPath } from 'node:url';
import { isDeepStrictEqual, parseArgs } from 'node:util';
import { planPins, writePins } from './update-mcp-remote-pins.mjs';

const script = fileURLToPath(import.meta.url);
const sha256 = (bytes) => createHash('sha256').update(bytes).digest('hex');
const tarball = (version) => `https://registry.npmjs.org/mcp-remote/-/mcp-remote-${version}.tgz`;

async function publishedIntegrity(version, download) {
  const response = await download(tarball(version), {
    redirect: 'error',
    signal: AbortSignal.timeout(30_000),
  });
  if (response.status !== 200 || !response.body) {
    throw new Error(`Could not fetch the npm tarball (HTTP ${response.status}).`);
  }
  let bytes = 0;
  const digest = createHash('sha512');
  for await (const chunk of response.body) {
    bytes += chunk.length;
    if (bytes > 16 * 1024 * 1024) throw new Error('Tarball exceeds the 16 MiB review limit.');
    digest.update(chunk);
  }
  if (!bytes) throw new Error('Empty npm tarball.');
  return 'sha512-' + digest.digest('base64');
}

function planDesktop(read, changes) {
  const manifest = 'scripts/mcp-desktop/manifest.json';
  const previous = JSON.parse(read(manifest)).version;
  if (typeof previous !== 'string' || !/^\d+\.\d+\.\d+$/u.test(previous)) {
    throw new Error('Unexpected Desktop version.');
  }
  const desktop = previous.replace(/\d+$/u, (patch) => String(Number(patch) + 1));
  function replace(path, from, to, count) {
    const before = read(path);
    if (before.split(from).length !== count + 1) throw new Error(`Unexpected layout in ${path}.`);
    changes.push({ path, before, after: before.replaceAll(from, to) });
  }
  replace(manifest, `"version": "${previous}"`, `"version": "${desktop}"`, 1);
  replace(
    'docs/operations/mcp-desktop.md',
    `artifactflow-${previous}.mcpb`,
    `artifactflow-${desktop}.mcpb`,
    2,
  );
  return desktop;
}

function planNotes(read, { oldVersion, version, compare, desktop, hash, integrity }) {
  const path = 'docs/operations/mcp-bridge.md';
  const before = read(path);
  const start = before.indexOf('## Reviewed version ');
  const intro = before.slice(0, start);
  const previous = `mcp-remote@${oldVersion}`;
  if (
    start < 0 ||
    !before.startsWith(`## Reviewed version ${oldVersion}\n`, start) ||
    intro.split(previous).length !== 2
  ) {
    throw new Error(`Unexpected review history in ${path}.`);
  }
  const record = [
    `## Reviewed version ${version}`,
    '',
    `[Upstream changes](${compare})`,
    '',
    'Only the bridge requirement, version, tarball URL and integrity changed in',
    `the lock. The Desktop extension advances to ${desktop}.`,
    '',
    'The independently checked tarball integrity is',
    `\`${integrity}\`.`,
    'The reviewed lock SHA-256 is',
    `\`${hash}\`.`,
    '',
    '',
  ].join('\n');
  const after = intro.replace(previous, `mcp-remote@${version}`) + record + before.slice(start);
  return { path, before, after };
}

export async function reviewBridge(root, { download = fetch, confirm, expectedLock }) {
  const read = (path) => readFileSync(resolve(root, path), 'utf8');
  const lockPath = 'scripts/mcp-remote-bridge/package-lock.json';
  const manifestPath = 'scripts/mcp-remote-bridge/package.json';
  const manifest = read(manifestPath);
  const bytes = readFileSync(resolve(root, lockPath));
  const hash = sha256(bytes);
  if (expectedLock !== undefined && expectedLock !== hash) {
    throw new Error('The CI preview describes a different lock. Review the latest PR update.');
  }
  const lock = JSON.parse(bytes);
  const { version, integrity } = lock.packages?.['node_modules/mcp-remote'] ?? {};
  const { changes, oldVersion, oldHash, oldIntegrity } = planPins(root, {
    version,
    hash,
    integrity,
  });
  const {
    $schema,
    description,
    private: isPrivate,
    overrides,
    ...rootPackage
  } = JSON.parse(manifest);
  if (
    isPrivate !== true ||
    typeof description !== 'string' ||
    typeof $schema !== 'string' ||
    !isDeepStrictEqual(Object.keys(overrides), ['undici']) ||
    !isDeepStrictEqual(rootPackage, lock.packages[''])
  ) {
    throw new Error('Unexpected bridge manifest fields need separate review.');
  }
  if (hash === oldHash) return 'current';
  const previous = oldVersion.split('.').map(Number);
  const next = version.split('.').map(Number);
  const changed = next.findIndex((part, index) => part !== previous[index]);
  if (!next.every(Number.isSafeInteger) || changed < 0 || next[changed] < previous[changed]) {
    throw new Error('Automatic review requires a version upgrade.');
  }

  // Undo exactly the four npm edits in memory. Matching the previous reviewed
  // fingerprint proves the complete remaining dependency graph is unchanged.
  const canonical = () => JSON.stringify(lock, null, 2) + '\n';
  const original = canonical();
  lock.packages[''].dependencies['mcp-remote'] = oldVersion;
  Object.assign(lock.packages['node_modules/mcp-remote'], {
    version: oldVersion,
    resolved: tarball(oldVersion),
    integrity: oldIntegrity,
  });
  if (sha256(original) !== hash || sha256(canonical()) !== oldHash) {
    throw new Error('Changes beyond a direct mcp-remote version bump need separate review.');
  }

  const desktop = planDesktop(read, changes);
  const compare = `https://github.com/punkpeye/mcp-remote/compare/v${oldVersion}...v${version}`;
  const candidate = { version, oldVersion, hash, integrity, desktop, compare };
  changes.push(planNotes(read, candidate));
  if ((await publishedIntegrity(version, download)) !== integrity) {
    throw new Error('The published npm tarball does not match the candidate integrity.');
  }
  const approved = await confirm({
    ...candidate,
    paths: changes.map(({ path }) => path),
  });
  if (approved !== true) return 'unchanged';

  if (read(manifestPath) !== manifest || sha256(readFileSync(resolve(root, lockPath))) !== hash) {
    throw new Error('The bridge manifest or lock changed during review. Start again.');
  }
  writePins(root, changes);
  return 'applied';
}

async function main() {
  const { values } = parseArgs({
    options: { check: { type: 'boolean' }, 'expect-lock': { type: 'string' } },
  });
  const result = await reviewBridge(resolve(dirname(script), '..'), {
    expectedLock: values['expect-lock'],
    async confirm({ version, oldVersion, hash, integrity, desktop, compare, paths }) {
      console.log(
        [
          `### mcp-remote ${oldVersion} → ${version} · Desktop ${desktop}`,
          '',
          `Review upstream changes at ${compare}`,
          '',
          'Only the root requirement, bridge version, URL and integrity changed in the lock.',
          '',
          `- Lock SHA-256 \`${hash}\``,
          `- Verified npm tarball \`${integrity}\``,
          '',
          'Proposed updates',
          ...paths.map((path) => '- ' + path),
          '',
          'To review and apply this exact candidate, run the following on the PR branch.',
          '',
          '```sh',
          `node scripts/review-mcp-remote.mjs --expect-lock ${hash}`,
          '```',
          '',
        ].join('\n'),
      );
      if (values.check || !process.stdin.isTTY || !process.stdout.isTTY) return false;
      const prompt = createInterface({ input: process.stdin, output: process.stdout });
      try {
        const answer = await prompt.question(
          `After reviewing the upstream changes, type "approve ${version}" to apply or Enter to cancel. `,
        );
        return answer === `approve ${version}`;
      } finally {
        prompt.close();
      }
    },
  });
  if (result === 'current') console.log('The reviewed bridge pins are already current.');
  if (result === 'unchanged') console.log('No files written.');
  if (result === 'applied') {
    await import('./verify-mcp-remote.mjs');
    console.log(
      'Pins updated. Add any upstream review notes to docs/operations/mcp-bridge.md and run the bridge checks.',
    );
  }
}

if (process.argv[1] && realpathSync(process.argv[1]) === script) {
  main().catch((error) => {
    console.error(error.message);
    process.exitCode = 1;
  });
}
