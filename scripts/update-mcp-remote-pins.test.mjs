import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { spawnSync } from 'node:child_process';
import {
  copyFileSync,
  existsSync,
  mkdirSync,
  mkdtempSync,
  readFileSync,
  writeFileSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test } from 'node:test';

const root = fileURLToPath(new URL('../', import.meta.url));
const targets = [
  'scripts/connect-mcp.sh',
  'scripts/verify-mcp-remote.mjs',
  'scripts/smoke-mcp-remote.mjs',
  'tests/Feature/Console/ConnectMcpNodeRuntimeGuardTest.php',
  'tests/Feature/Console/ConnectMcpLoopbackGuardTest.php',
];

function fixture() {
  const directory = mkdtempSync(join(tmpdir(), 'artifactflow-reviewed-pins-'));
  const files = [
    ...targets,
    'scripts/mcp-remote-bridge/package.json',
    'scripts/mcp-remote-bridge/package-lock.json',
  ];
  for (const file of files) {
    mkdirSync(dirname(join(directory, file)), { recursive: true });
    copyFileSync(join(root, file), join(directory, file));
  }
  if (existsSync(join(root, 'scripts/update-mcp-remote-pins.mjs'))) {
    copyFileSync(
      join(root, 'scripts/update-mcp-remote-pins.mjs'),
      join(directory, 'scripts/update-mcp-remote-pins.mjs'),
    );
  }
  const manifestPath = join(directory, 'scripts/mcp-remote-bridge/package.json');
  const lockPath = join(directory, 'scripts/mcp-remote-bridge/package-lock.json');
  const manifest = JSON.parse(readFileSync(manifestPath));
  const lock = JSON.parse(readFileSync(lockPath));
  const version = '9.8.6';
  const integrity = `sha512-${createHash('sha512').update('published tarball').digest('base64')}`;
  manifest.dependencies['mcp-remote'] = version;
  lock.packages[''].dependencies['mcp-remote'] = version;
  Object.assign(lock.packages['node_modules/mcp-remote'], {
    version,
    integrity,
    resolved: `https://registry.npmjs.org/mcp-remote/-/mcp-remote-${version}.tgz`,
  });
  writeFileSync(manifestPath, `${JSON.stringify(manifest, null, 2)}\n`);
  writeFileSync(lockPath, `${JSON.stringify(lock, null, 2)}\n`);
  const hash = createHash('sha256').update(readFileSync(lockPath)).digest('hex');
  const args = [
    '--reviewed-version',
    version,
    '--reviewed-lock-sha256',
    hash,
    '--reviewed-integrity',
    integrity,
  ];
  const run = (options = args) =>
    spawnSync(
      process.execPath,
      [join(directory, 'scripts/update-mcp-remote-pins.mjs'), ...options],
      { encoding: 'utf8' },
    );
  const snapshot = () => targets.map((file) => readFileSync(join(directory, file), 'utf8'));
  return { directory, run, args, snapshot, lockPath, hash };
}

function reviewFixture() {
  const candidate = fixture();
  const { directory } = candidate;
  const read = (file) => readFileSync(join(directory, file), 'utf8');
  const files = [
    'scripts/mcp-desktop/manifest.json',
    'docs/operations/mcp-desktop.md',
    'docs/operations/mcp-bridge.md',
  ];
  for (const file of files) {
    mkdirSync(dirname(join(directory, file)), { recursive: true });
    copyFileSync(join(root, file), join(directory, file));
  }
  const snapshot = () => [...candidate.snapshot(), ...files.map(read)];
  const review = async (confirm, download = async () => new Response('published tarball')) => {
    const { reviewBridge } = await import('./review-mcp-remote.mjs');
    return reviewBridge(directory, { download, confirm });
  };
  return { ...candidate, review, snapshot, read };
}

test('one confirmation binds the independently checked tarball, lock and Desktop changes', async () => {
  const { review, snapshot, hash, directory, read } = reviewFixture();
  const before = snapshot();
  const desktop = 'scripts/mcp-desktop/manifest.json';
  const previous = JSON.parse(read(desktop)).version;
  const next = previous.replace(/\d+$/u, (patch) => String(Number(patch) + 1));
  let confirmations = 0;
  await review(
    async (plan) => {
      confirmations++;
      assert.deepEqual(snapshot(), before);
      assert.equal(plan.hash, hash);
      assert.equal(plan.version, '9.8.6');
      assert.equal(plan.desktop, next);
      assert.match(plan.compare, /\.\.\.v9\.8\.6$/u);
      return true;
    },
    async (url, options) => {
      assert.equal(url, 'https://registry.npmjs.org/mcp-remote/-/mcp-remote-9.8.6.tgz');
      assert.equal(options.redirect, 'error');
      return new Response('published tarball');
    },
  );
  assert.equal(confirmations, 1);
  assert.equal(JSON.parse(read(desktop)).version, next);
  assert.ok(read('docs/operations/mcp-desktop.md').includes(`artifactflow-${next}.mcpb`));
  const notes = read('docs/operations/mcp-bridge.md');
  assert.ok(notes.includes('mcp-remote@9.8.6'));
  assert.ok(notes.includes('## Reviewed version 9.8.6'));
  assert.ok(notes.includes(hash));
  assert.ok(notes.endsWith(before.at(-1).slice(before.at(-1).indexOf('## Reviewed version'))));
  const verified = spawnSync(process.execPath, [join(directory, 'scripts/verify-mcp-remote.mjs')]);
  assert.equal(verified.status, 0, verified.stderr.toString());
  const after = snapshot();
  await review(() => assert.fail('already current'));
  assert.deepEqual(snapshot(), after);
});

test('preview, cancellation and a mismatched tarball leave all files alone', async () => {
  const { review, snapshot } = reviewFixture();
  const before = snapshot();
  await review(() => false);
  await review(() => undefined);
  await assert.rejects(
    review(
      () => assert.fail('must not prompt'),
      async () => new Response('different'),
    ),
    /tarball/i,
  );
  await assert.rejects(
    review(
      () => assert.fail('must not prompt'),
      async () => new Response('', { status: 503 }),
    ),
    /503/,
  );
  assert.deepEqual(snapshot(), before);
});

test('a change during review invalidates confirmation before writing anything', async () => {
  const { review, snapshot, lockPath } = reviewFixture();
  const before = snapshot();
  await assert.rejects(
    review(() => {
      writeFileSync(lockPath, readFileSync(lockPath, 'utf8') + '\n');
      return true;
    }),
    /changed during review/i,
  );
  assert.deepEqual(snapshot(), before);
});

test('automatic review stops before downloading on unrelated lock changes', async () => {
  const { review, snapshot, lockPath } = reviewFixture();
  const before = snapshot();
  const lock = JSON.parse(readFileSync(lockPath));
  lock.packages['node_modules/open'].version = '9.9.9';
  writeFileSync(lockPath, `${JSON.stringify(lock, null, 2)}\n`);
  await assert.rejects(
    review(
      () => assert.fail('must not prompt'),
      () => assert.fail('must not fetch'),
    ),
    /separate review/i,
  );
  assert.deepEqual(snapshot(), before);
});

test('automatic review rejects extra manifest instructions before downloading', async () => {
  const { review, snapshot, directory, read } = reviewFixture();
  const path = 'scripts/mcp-remote-bridge/package.json';
  const manifest = JSON.parse(read(path));
  manifest.scripts = { prepare: 'unexpected' };
  writeFileSync(join(directory, path), JSON.stringify(manifest, null, 2) + '\n');
  const before = snapshot();
  await assert.rejects(
    review(
      () => assert.fail('must not prompt'),
      () => assert.fail('must not fetch'),
    ),
    /manifest/i,
  );
  assert.deepEqual(snapshot(), before);
});

test('review does not overwrite a target edited at the prompt', async () => {
  const { review, directory, snapshot } = reviewFixture();
  const expected = snapshot();
  expected[expected.length - 1] += '\nLocal changes\n';
  await assert.rejects(
    review(() => {
      writeFileSync(join(directory, 'docs/operations/mcp-bridge.md'), expected.at(-1));
      return true;
    }),
    /changed during review/i,
  );
  assert.deepEqual(snapshot(), expected);
});

test('Dependabot preview reports the reviewed inputs without applying or accepting piped approval', () => {
  const { directory, snapshot, hash } = reviewFixture();
  const before = snapshot();
  const script = 'scripts/review-mcp-remote.mjs';
  copyFileSync(join(root, script), join(directory, script));
  const stub = join(directory, 'registry.mjs');
  writeFileSync(stub, "globalThis.fetch = async () => new Response('published tarball');\n");
  for (const flags of [['--check'], [], ['--expect-lock', hash]]) {
    const result = spawnSync(
      process.execPath,
      ['--import', stub, join(directory, script), ...flags],
      {
        input: 'approve 9.8.6\n',
        encoding: 'utf8',
      },
    );
    assert.equal(result.status, 0, result.stderr);
    assert.ok(result.stdout.includes(hash));
    assert.ok(result.stdout.includes(`node scripts/review-mcp-remote.mjs --expect-lock ${hash}`));
    assert.match(result.stdout, /No files written/);
    assert.deepEqual(snapshot(), before);
  }
  const stale = spawnSync(
    process.execPath,
    [join(directory, script), '--expect-lock', 'f'.repeat(64)],
    {
      encoding: 'utf8',
    },
  );
  assert.notEqual(stale.status, 0);
  assert.match(stale.stderr, /different lock/i);
  assert.deepEqual(snapshot(), before);
});

test('a downgrade cannot be treated as a routine Dependabot upgrade', async () => {
  const { directory, review, snapshot } = reviewFixture();
  for (const file of ['package.json', 'package-lock.json']) {
    const path = join(directory, 'scripts/mcp-remote-bridge', file);
    writeFileSync(path, readFileSync(path, 'utf8').replaceAll('9.8.6', '0.0.1'));
  }
  const before = snapshot();
  await assert.rejects(
    review(
      () => assert.fail('must not prompt'),
      () => assert.fail('must not fetch'),
    ),
    /upgrade/i,
  );
  assert.deepEqual(snapshot(), before);
});

test('Dependabot bridge PRs get a read-only preview before the independent CI verifier', () => {
  const workflow = readFileSync(join(root, '.github/workflows/ci.yml'), 'utf8');
  const step = workflow
    .split('      - name: ')
    .find((part) => part.includes('review-mcp-remote.mjs'));
  assert.ok(step);
  assert.ok(step.includes("github.event_name == 'pull_request'"));
  assert.ok(step.includes("github.event.pull_request.user.login == 'dependabot[bot]'"));
  assert.ok(
    step.includes(
      "startsWith(github.head_ref, 'dependabot/npm_and_yarn/scripts/mcp-remote-bridge/')",
    ),
  );
  assert.ok(step.includes('node scripts/review-mcp-remote.mjs --check >> "$GITHUB_STEP_SUMMARY"'));
  assert.ok(workflow.indexOf(step) < workflow.indexOf('node scripts/verify-mcp-remote.mjs'));
});

test('an explicitly reviewed update synchronizes every pin and passes the independent verifier', () => {
  const { directory, run, hash } = fixture();
  const result = run();
  assert.equal(result.status, 0, result.stderr);
  for (const file of targets)
    assert.ok(readFileSync(join(directory, file), 'utf8').includes('9.8.6'), file);
  assert.ok(readFileSync(join(directory, targets[0]), 'utf8').includes(hash));
  const verified = spawnSync(process.execPath, [join(directory, 'scripts/verify-mcp-remote.mjs')], {
    encoding: 'utf8',
  });
  assert.equal(verified.status, 0, verified.stderr);
  assert.equal(run().status, 0, 'Repeating the same reviewed update is harmless.');
});

test('preserves a Node.js fixture version that ends with the old bridge version', () => {
  const { directory, run } = fixture();
  const connector = readFileSync(join(directory, 'scripts/connect-mcp.sh'), 'utf8');
  const [, previousVersion] = connector.match(/^MCP_REMOTE_VERSION="([^"]+)"$/mu);
  const path = join(directory, 'tests/Feature/Console/ConnectMcpNodeRuntimeGuardTest.php');
  const nodeVersion = `nodeVersion: '2${previousVersion}'`;
  const source = readFileSync(path, 'utf8');
  writeFileSync(path, source.replace(/nodeVersion: '[^']+'/, nodeVersion));
  assert.ok(readFileSync(path, 'utf8').includes(nodeVersion));

  const result = run();
  assert.equal(result.status, 0, result.stderr);
  assert.ok(readFileSync(path, 'utf8').includes(nodeVersion));
});

for (const [field, wrongValue] of [
  ['--reviewed-version', '9.8.7'],
  ['--reviewed-lock-sha256', '0'.repeat(64)],
  ['--reviewed-integrity', `sha512-${Buffer.alloc(64, 43).toString('base64')}`],
]) {
  test(`rejects a mismatched ${field} before changing any pin`, () => {
    const { run, args, snapshot } = fixture();
    const before = snapshot();
    args[args.indexOf(field) + 1] = wrongValue;
    const result = run(args);
    assert.notEqual(result.status, 0);
    assert.match(result.stderr, /reviewed/i);
    assert.deepEqual(snapshot(), before);
  });
}

test('requires explicit review values and never accepts changed bytes using stale approval', () => {
  const { run, snapshot, lockPath } = fixture();
  const before = snapshot();
  assert.notEqual(run([]).status, 0);
  writeFileSync(lockPath, `${readFileSync(lockPath, 'utf8')}\n`);
  assert.notEqual(run().status, 0);
  assert.deepEqual(snapshot(), before);
});

test('unexpected source drift fails before changing any other pin', () => {
  const { directory, run, snapshot } = fixture();
  const path = join(directory, 'scripts/smoke-mcp-remote.mjs');
  writeFileSync(
    path,
    readFileSync(path, 'utf8').replace('const BRIDGE_VERSION', 'const RENAMED_VERSION'),
  );
  const before = snapshot();
  const result = run();
  assert.notEqual(result.status, 0);
  assert.match(result.stderr, /BRIDGE_VERSION/);
  assert.deepEqual(snapshot(), before);
});

for (const [label, change, message] of [
  [
    'a non-registry dependency',
    (lock) => {
      lock.packages['node_modules/open'].resolved = 'https://example.invalid/open.tgz';
    },
    /registry/,
  ],
  [
    'a dependency without integrity',
    (lock) => {
      delete lock.packages['node_modules/open'].integrity;
    },
    /integrity/,
  ],
  ...['express', 'qs', 'proxy-addr'].map((name) => [
    `a reintroduced ${name} dependency`,
    (lock) => {
      lock.packages[`node_modules/mcp-remote/node_modules/${name}`] = {
        version: '1.0.0',
        resolved: `https://registry.npmjs.org/${name}/-/${name}-1.0.0.tgz`,
        integrity: lock.packages['node_modules/open'].integrity,
      };
    },
    /retired Express dependencies/i,
  ]),
  [
    'a changed undici lock',
    (lock) => {
      lock.packages['node_modules/undici'].version = '7.29.0';
    },
    /undici override/,
  ],
  [
    'a changed Node floor',
    (lock) => {
      lock.packages[''].engines.node = '>=99.0.0';
    },
    /Node floor/,
  ],
]) {
  test(`refuses ${label} even with an explicit lock fingerprint`, () => {
    const { run, args, snapshot, lockPath } = fixture();
    const before = snapshot();
    const lock = JSON.parse(readFileSync(lockPath));
    change(lock);
    writeFileSync(lockPath, `${JSON.stringify(lock, null, 2)}\n`);
    args[args.indexOf('--reviewed-lock-sha256') + 1] = createHash('sha256')
      .update(readFileSync(lockPath))
      .digest('hex');
    const result = run(args);
    assert.notEqual(result.status, 0);
    assert.match(result.stderr, message);
    assert.deepEqual(snapshot(), before);
  });
}

test('refuses a changed undici override even with an explicit lock fingerprint', () => {
  const { directory, run, snapshot } = fixture();
  const path = join(directory, 'scripts/mcp-remote-bridge/package.json');
  const manifest = JSON.parse(readFileSync(path));
  manifest.overrides.undici = '7.29.0';
  writeFileSync(path, `${JSON.stringify(manifest, null, 2)}\n`);
  const before = snapshot();
  const result = run();
  assert.notEqual(result.status, 0);
  assert.match(result.stderr, /undici override/);
  assert.deepEqual(snapshot(), before);
});
