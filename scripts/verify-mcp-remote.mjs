import { readFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const EXPECTED_VERSION = '0.20.0';
const EXPECTED_NODE_RANGE = '>=20.18.1';
const EXPECTED_LOCK_SHA256 = 'bddd690a9935d9cd8bd5c5bac3153983df339d1a709fedc4446387f5d78ab643';
const EXPECTED_UNDICI_VERSION = '7.30.1';
const MINIMUM_NODE_VERSION = [20, 18, 1];
const EXPECTED_INTEGRITY =
  'sha512-miV5+8XUte3MF3Bv0NOxJiz3wdmvlbY49P4sU0qp6D5v//+vh39+1/+UoNla79bmkW7XCqch8a8/Zd1j6CEoAw==';
const EXPECTED_UNDICI_INTEGRITY =
  'sha512-03KrMbjIFDWQR5RNPrSw3bd1r12JpyFQl9/yxjUbJtqkjmllqC5lFjZh6ujeuJCKr8EOQvRW872Oy/az+nLYxg==';
const repositoryRoot = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const bridgeDirectory = resolve(repositoryRoot, 'scripts/mcp-remote-bridge');
const lockPath = resolve(bridgeDirectory, 'package-lock.json');

function readJson(path) {
  try {
    return JSON.parse(readFileSync(path, 'utf8'));
  } catch (error) {
    console.error(`Could not read valid JSON from ${path}: ${error.message}`);
    process.exit(1);
  }
}

function requireCondition(condition, message) {
  if (!condition) {
    console.error(message);
    process.exit(1);
  }
}

const manifest = readJson(resolve(bridgeDirectory, 'package.json'));
const lockBytes = readFileSync(lockPath);
const lock = readJson(lockPath);
const connectorSource = readFileSync(resolve(repositoryRoot, 'scripts/connect-mcp.sh'), 'utf8');
const lockedRoot = lock.packages?.[''];
const lockedBridge = lock.packages?.['node_modules/mcp-remote'];
const lockedUndici = lock.packages?.['node_modules/undici'];

const nodeVersion = process.versions.node.split('.').map((part) => Number.parseInt(part, 10));
let nodeIsSupported = true;
for (const [index, minimumPart] of MINIMUM_NODE_VERSION.entries()) {
  if (nodeVersion[index] > minimumPart) {
    break;
  }

  if (nodeVersion[index] < minimumPart) {
    nodeIsSupported = false;
    break;
  }
}

requireCondition(
  manifest.engines?.node === EXPECTED_NODE_RANGE,
  `The bridge manifest must require Node.js ${EXPECTED_NODE_RANGE}.`,
);
requireCondition(
  nodeIsSupported,
  `Node.js ${EXPECTED_NODE_RANGE} is required to verify and run the locked bridge (found ${process.versions.node}).`,
);
requireCondition(
  createHash('sha256').update(lockBytes).digest('hex') === EXPECTED_LOCK_SHA256,
  'The bridge package-lock fingerprint changed. Run node scripts/review-mcp-remote.mjs to review the candidate.',
);
requireCondition(
  connectorSource.includes(`MCP_REMOTE_LOCK_SHA256="${EXPECTED_LOCK_SHA256}"`),
  'connect-mcp.sh must version installs by the reviewed package-lock fingerprint.',
);
requireCondition(
  connectorSource.includes(`MCP_REMOTE_VERSION="${EXPECTED_VERSION}"`),
  'connect-mcp.sh must validate installs against the reviewed mcp-remote version.',
);
requireCondition(
  connectorSource.includes(`MCP_REMOTE_MIN_NODE_VERSION="${EXPECTED_NODE_RANGE.slice(2)}"`),
  'connect-mcp.sh must enforce the reviewed Node.js engine floor.',
);

requireCondition(
  manifest.dependencies?.['mcp-remote'] === EXPECTED_VERSION,
  `mcp-remote must remain exactly pinned to ${EXPECTED_VERSION} in package.json.`,
);
requireCondition(
  manifest.overrides?.undici === EXPECTED_UNDICI_VERSION,
  `undici must remain overridden to the reviewed ${EXPECTED_UNDICI_VERSION} security release.`,
);
requireCondition(
  lock.lockfileVersion === 3,
  'The mcp-remote bridge requires npm lockfileVersion 3.',
);
requireCondition(
  lockedRoot?.dependencies?.['mcp-remote'] === EXPECTED_VERSION,
  `The package-lock root must require exactly mcp-remote@${EXPECTED_VERSION}.`,
);
requireCondition(
  lockedBridge?.version === EXPECTED_VERSION,
  `The lock resolved mcp-remote to ${lockedBridge?.version ?? 'nothing'}, expected ${EXPECTED_VERSION}.`,
);
requireCondition(
  lockedBridge?.integrity === EXPECTED_INTEGRITY,
  'The reviewed mcp-remote tarball integrity changed; re-review it before updating the pin.',
);

requireCondition(
  lockedUndici?.version === EXPECTED_UNDICI_VERSION,
  `The lock resolved undici to ${lockedUndici?.version ?? 'nothing'}, expected ${EXPECTED_UNDICI_VERSION}.`,
);
requireCondition(
  lockedUndici?.integrity === EXPECTED_UNDICI_INTEGRITY,
  'The reviewed undici tarball integrity changed; re-review it before updating the override.',
);

let registryPackages = 0;
for (const [name, entry] of Object.entries(lock.packages ?? {})) {
  if (name === '') {
    continue;
  }

  requireCondition(
    !/(?:^|\/)node_modules\/(?:express|qs|proxy-addr)$/u.test(name),
    `The lock reintroduces retired Express dependencies at ${name}.`,
  );
  registryPackages += 1;
  requireCondition(
    entry.resolved?.startsWith('https://registry.npmjs.org/'),
    `Locked package ${name} does not resolve from the HTTPS npm registry: ${entry.resolved}`,
  );
  requireCondition(
    typeof entry.integrity === 'string' && entry.integrity.startsWith('sha512-'),
    `Locked package ${name} is missing a sha512 integrity value.`,
  );
}

if (process.argv.includes('--installed')) {
  const installed = readJson(resolve(bridgeDirectory, 'node_modules/mcp-remote/package.json'));
  requireCondition(
    installed.version === EXPECTED_VERSION,
    `Installed mcp-remote is ${installed.version ?? 'unknown'}, expected ${EXPECTED_VERSION}.`,
  );
}

console.log(
  `mcp-remote@${EXPECTED_VERSION} and ${registryPackages} integrity-locked registry packages verified.`,
);
