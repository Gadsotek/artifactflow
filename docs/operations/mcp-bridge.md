# MCP bridge maintenance

[MCP setup](mcp.md)

Claude's supported Desktop JSON path cannot supply ArtifactFlow's static
bearer token directly. The connector therefore uses `mcp-remote@0.21.1` for
all supported local clients, including Codex releases that need the stdio bridge.

The [Claude Desktop extension](mcp-desktop.md) packages the same reviewed lock
for use with Claude Desktop's built-in Node.js. Its end users do not install
Node.js or npm. The shell connector below remains a separate compatibility path.

The bridge is an experimental third-party process that receives the token.
Reproducible installation does not make it trusted first-party software. Use
narrow, short-lived tokens and review every bridge upgrade.

## Installation contract

- Require Node.js 20.18.1 or newer and npm.
- Verify the committed lock's reviewed SHA-256 fingerprint.
- Install the complete integrity lock with `npm ci --engine-strict --ignore-scripts`.
- Use a separate user-data directory per fingerprint, so a failed upgrade
  cannot destroy the version referenced by existing client configs.
- Run the installed entrypoint through an absolute Node.js path. Neither
  client-specific working-directory support nor `npx` resolution is required.
- A missing local package must fail closed, without searching project packages,
  mutable latest versions, or an independently cached dependency graph.
- Store configs only in selected user-level targets, back them up before
  merging, and use mode `0600`. Never write tokens to repository configs.

`MCP_BRIDGE_HOME` overrides the versioned user-data root when needed.
The connector respects `CLAUDE_CONFIG_DIR`, `CODEX_HOME`, conventional sibling
configs/homes, and existing Codex profile overlays. Targets are never selected
silently.

## Upgrade and verification

Dependabot updates the package and lock but cannot approve the new executable
that receives bearer tokens. Its PR will intentionally fail the integrity gate
until the upstream delta and published tarball have been reviewed. Do not
remove the fingerprint check or automatically approve whatever the lock contains.

When Dependabot opens or updates a bridge PR, the CI workflow runs a read-only
preview. Open its Actions summary for the upstream comparison, verified hashes,
proposed Desktop version, and files to update. The independent fingerprint gate
stays red until a maintainer reviews and applies the change.

On the PR branch, run the command from the summary. Its `--expect-lock`
argument binds it to the exact lockfile GitHub checked. A newer Dependabot
update invalidates the old command. Review the upstream changes before
confirming the displayed version once. To start a fresh review locally, run
the command without a fingerprint.

```sh
node scripts/review-mcp-remote.mjs
```

The command downloads the exact HTTPS npm tarball without installing it and
checks its SHA-512. It reverses the four expected lock changes in memory and
requires the previous reviewed SHA-256 to match. It also checks the manifest,
connector, verifier, smoke and test fixtures. Enter `approve VERSION` at the
prompt to update them, bump the Desktop patch version, update the documentation
and record the fingerprints. Enter alone cancels. The command checks for edits
before writing and runs the independent verifier after applying the update.
Use `--check` for preview only. Noninteractive runs cannot apply changes.
Neither CI nor the command commits or pushes.

When other dependencies or the lock format change, review the entire delta
separately. After independently verifying the tarball and lock, pass the exact
values to the offline helper and update the Desktop version and docs manually.

```sh
node scripts/update-mcp-remote-pins.mjs \
  --reviewed-version VERSION \
  --reviewed-lock-sha256 LOCK_SHA256 \
  --reviewed-integrity TARBALL_SHA512_INTEGRITY
```

The helper checks the explicit values against the exact candidate bytes and
validates every target before writing. It refuses unexpected source drift,
changes to the Node.js floor or Undici override, reintroduced Express, qs, or
proxy-addr packages, and non-registry or unhashed packages.
For both paths, document the upstream behavior changes here, run the checks
below and verify the Desktop bundle. Run the full required gates before committing.

```sh
node --test scripts/update-mcp-remote-pins.test.mjs
node scripts/verify-mcp-remote.mjs
make test TEST_FILTER=ConnectMcp
npm ci --engine-strict --ignore-scripts --prefix scripts/mcp-remote-bridge
node scripts/verify-mcp-remote.mjs --installed
npm audit --package-lock-only --prefix scripts/mcp-remote-bridge --audit-level=moderate
MCP_BRIDGE_SMOKE_CWD="$(mktemp -d)" node scripts/smoke-mcp-remote.mjs
```

Every registry package requires SHA-512 integrity. Nightly checks also make a
real authenticated loopback initialize/tools-list exchange and prove the
missing-package failure. Preserve all these checks. Keep dependency PRs current
with main so they include shared test fixes; retrying an old failed run still
checks its old commit.

Remove the bridge when the supported client path can provide authorization
natively or the project adopts a compatible first-party authorization flow.

## Desktop bundle verification

```sh
node scripts/build-mcp-desktop.mjs --output /tmp/artifactflow-desktop-review.mcpb
```

The builder runs launcher regressions and this document's independent bridge
fingerprint verifier before installing the lock in fresh staging. Lifecycle
scripts and binary links are disabled. It preserves dependency licenses,
records the lock and launcher hashes in `BUILD.json`, and uses a fixed file
timestamp plus sorted ZIP entries. Existing packages are never overwritten.
No new dependency graph or automatically accepted integrity pin is introduced.

The extracted-archive smoke exercises authenticated initialization, tool
listing and reading, 401/403 failures, and diagnostic privacy from a different
working directory with no external runtimes on `PATH`. To repeat it separately:

```sh
node scripts/smoke-mcp-desktop.mjs /tmp/artifactflow-desktop-review.mcpb
```

Repeat the macOS and Windows Claude Desktop installation/connection checks
when releasing the extension, including its sensitive token setting and the
built-in runtime. Update the extension version when its distributed contents
change, including a reviewed bridge upgrade. The bundle does not install
updates itself. Preserve the original bridge smoke and all existing gates.

## Reviewed version 0.21.1

The [upstream changes](https://github.com/punkpeye/mcp-remote/compare/v0.20.0...v0.21.1)
through commit `ac06b8a44cefc114f98fc3ebd0ca8be77947cb81` let the bridge retry
concurrent requests refused during session replacement while respecting
cancellations. It closes the old event stream and restores accepted resource
subscriptions and the log level on the replacement legacy session.

On modern Streamable HTTP connections, the bridge can copy tool arguments
marked with `x-mcp-header` into `Mcp-Param-*` headers. ArtifactFlow does not
mark any arguments this way. Its static bearer header remains unchanged.

The published JavaScript matches the reviewed changes. Only the bridge
requirement, version, tarball URL and integrity changed in the lock. The
Node.js floor and Undici override are unchanged. The Desktop extension
advances to 1.0.20.

The independently checked tarball integrity is
`sha512-WkWAR9NRRcm/sw7iQTKRhVCiftAkaCqEiP34rnLh9nMoC2tNtI+qzetHBGwiHOsJiRwimUA/bv3aRSMx8khPAw==`.
The reviewed lock SHA-256 is
`c8fe14fc1b57e8fc1d5d97451fb1c73f0bdf33c7a4dce5b98fa726c516ee4e6a`.

## Reviewed version 0.20.0

The [upstream changes](https://github.com/punkpeye/mcp-remote/compare/v0.19.1...v0.20.0)
through commit `501775bcbdd2db8747d4ba492fcd3c0681079003` close the initial
HTTP probe and end Streamable HTTP sessions on shutdown. The bridge reopens
dropped notification streams with bounded backoff. Kerberos authentication
requires the new `--negotiate` option. ArtifactFlow keeps its existing static
bearer header and leaves that option off.

The published JavaScript matches those changes. Only the bridge requirement,
version, tarball URL and integrity changed in the lock. The Node.js floor and
Undici override are unchanged. The Desktop extension advances to 1.0.19.

The independently checked tarball integrity is
`sha512-miV5+8XUte3MF3Bv0NOxJiz3wdmvlbY49P4sU0qp6D5v//+vh39+1/+UoNla79bmkW7XCqch8a8/Zd1j6CEoAw==`.
The reviewed lock SHA-256 is
`bddd690a9935d9cd8bd5c5bac3153983df339d1a709fedc4446387f5d78ab643`.

## Reviewed version 0.19.1

The [upstream changes](https://github.com/punkpeye/mcp-remote/compare/v0.19.0...v0.19.1)
through commit `b6479fda24ab5b365bc7b1d98896d4caff00dbf0` tighten validation of
OAuth client metadata URLs and stop logging rejected values. The bridge now
writes a refresh lease before publishing it on filesystems that support hard
links. It also checks the lease identifier before clearing a stale lease.
ArtifactFlow continues to use its static bearer header.

The published JavaScript matches these changes, the version update and the
generated chunk references. The lock changes only the bridge requirement,
version, tarball URL and integrity. The Node.js floor and Undici override
are unchanged. The Desktop extension advances to 1.0.18.

The independently checked tarball integrity is
`sha512-RLeaQ84XIgeZV9x1GLKNyA+tmFEDE4bnoROkYDlwyfvsQxb3pTN7GJOnpmzki0C5hGWTTAVVPGSayFLjxaRCjA==`.
The reviewed lock SHA-256 is
`0fd7839af6bdafa71d16f59cfee3c1dd667324f8434e1987b20baf706e620a89`.

## Reviewed version 0.19.0

The review covers upstream commit `a59993b3012a0972a9c9a3d2ae9588e26834ebcb`.
The bridge serves its OAuth callback with Node's HTTP server. The new
lock removes Express, qs, proxy-addr, and their transitive dependencies.
The verifier and pin updater reject their reintroduction. Undici stays at
7.30.1 and the Node.js floor stays at 20.18.1.
[Upstream diff](https://github.com/punkpeye/mcp-remote/compare/v0.18.3...v0.19.0)

The change also adds an opt-in instructions file, accepts UTF-8 byte order
marks in JSON arguments, and returns an unknown-tool error for ignored tools.
ArtifactFlow continues to use the static bearer header and the authenticated
loopback smoke covers that path. The Desktop extension advances to 1.0.17.

The independently checked tarball integrity is
`sha512-AUXj8NK0hNhpJRICZaWaHl6O7pbg7TnwMJi3viQuZAlKdmXfsfCgtJWhO+uHzmFcydOTBX8ltkI0G2VfulOZaw==`.
The reviewed lock SHA-256 is
`375db44a3f26083d88d6c622aa5870370e18670abbd3f0648ebdddc432d22406`.

## Reviewed version 0.18.3

The review covers upstream commit `fba89ef0d73f752017abbe1c089633386ad85d61`.
The proxy watches piped standard input during startup and exits when the MCP
host disconnects. It passes any buffered input to the stdio transport once
the connection starts. The published executable delta matches this change,
the version string, and the generated chunk references.
[Upstream diff](https://github.com/punkpeye/mcp-remote/compare/v0.18.1...v0.18.3)

The lock updates Express to 4.22.3 and refreshes `accepts`, `encodeurl`,
`negotiator`, `object-inspect`, and `on-finished`. The `proxy-addr` entry
changes only its funding metadata. All affected tarballs match the integrity
values in the lock. The package set, `qs` and Undici overrides, and Node.js
floor stay the same. The Desktop extension advances to 1.0.16 for the
updated bundle.

The published bridge tarball's independently checked SHA-512 is
`sha512-N1aGFmztrNtPHbjXvfSSYk5yZjwkNYX2fedKw+4mVIXkSb+Nz1flzxf2zzDQWu0cCjN4xX8/UrZFcpM/cADXRQ==`.
The reviewed lock SHA-256 is
`8a26db39f71c6b1baa48f0ac36cf16cfb8a78864dd1e37830c723a85fca4572f`.

## Reviewed version 0.18.1

The review covers upstream commit `794ad8c2c40d924bc03660e7ef09d0995a946e14`.
Within each origin, the bridge now stores cookies by both name and path.
When multiple paths match, the narrower cookie is sent first. Expiring a
cookie removes only its matching name and path.
[Upstream diff](https://github.com/punkpeye/mcp-remote/compare/v0.18.0...v0.18.1)

The published JavaScript delta matches the cookie handling change, the version
string, and the generated chunk name. The lock changes only the root bridge
requirement and the package's version, tarball URL, and integrity. The
dependency graph, overrides, and Node.js floor remain the same. The Desktop
extension advances to version 1.0.15 for the updated bundle.

The published tarball's independently checked SHA-512 is
`sha512-HCVRy2i4Ax1RSZ7osTWmsyjAkFDndU5tlrRMAhKbJInR/NmRkI9Ccv8c1XbhNSCxx32gnPGILUaMWmxVWp4g8w==`.
The reviewed lock SHA-256 is
`73f864e652e650b1d9800b12ffe09cab309bf475566a43541b4fc8939965fe47`.

## Reviewed version: 0.18.0

The 0.18.0 review covers upstream commit
`64a55e93928ac67575d718949512f439ef9ff293`. The update improves cancellation
for modern Streamable HTTP requests, recovers from more refused OAuth refresh
requests, and recognizes IPv6 loopback as local HTTP. The new
`--header-command` and `--no-oauth` flags are optional. ArtifactFlow keeps its
existing static bearer header, transport settings, and loopback restrictions.
[Upstream diff](https://github.com/punkpeye/mcp-remote/compare/v0.17.2...v0.18.0)

The published executable changes match the reviewed source changes. The lock
changes only the root bridge requirement and the package's version, tarball
URL, and integrity. The dependency graph, overrides, and Node.js floor remain
the same. Existing shell configurations still point to their versioned
installations. The updated Desktop bundle uses extension version 1.0.14.

The published tarball's independently checked SHA-512 is
`sha512-wb3/052DM/ANwsIIvEvAg5SFSm62WA0LxOcSeVAc1nIRT1WCPEdE9dq70Lku4uJ92prTjdMajiSJwVLErWaVZg==`.
The current lock SHA-256 is
`419042f329ff0d01752ef71b9fea9525e1a7e02e8ead95371fe8f18c9c0565f6`.

## Reviewed version: 0.17.2

The 0.17.2 review covers upstream commit
`edf15ef30b86492b598a437ed9967abb3ca58e80`. If a request's HTTP event stream
ends before the server answers, the bridge now returns an error to the client.
Pending requests are tracked by identity so an older stream cannot fail a
later request that reuses its ID. Cancellation clears the pending request,
and the same stream handling applies after session reinitialization.
[Upstream diff](https://github.com/punkpeye/mcp-remote/compare/v0.17.1...v0.17.2)

The published JavaScript changes match the upstream diff after accounting for
the version string and generated chunk name. The lock changes only the root
bridge requirement and the package's version, tarball URL, and integrity. The
Desktop extension advances to 1.0.13 for the updated bundle.

The published tarball's independently checked SHA-512 is
`sha512-lpzdeJYWyKIMTnoe5UgV5CDzIMH+JK9UKMO0ied6bh8Lb/bVrQ7QM9uKhSsgnQvmnkrh3k7gGhEhCjziHlMV4Q==`.
The current lock SHA-256 is
`39cf771adeb2a0578529b1581f6e94d81e086dad11d9e555f15e70bd13df1431`.

## Reviewed version: 0.17.1

The 0.17.1 review covers upstream commit
`c1d76e4293b538697a15ce79497038ec91099847` and the
[0.16.7 to 0.17.1 delta](https://github.com/punkpeye/mcp-remote/compare/v0.16.7...v0.17.1).
The update improves OAuth callback startup and cleanup, refresh scope
handling, and retry limits when a live session needs sign-in again. It adds
optional authorization-server overrides. ArtifactFlow continues to pass its
static bearer header and leaves the new options disabled.

The CLI entrypoints, Node.js floor, and runtime dependency declarations
are unchanged. Only the root bridge requirement and `mcp-remote` package
entry change in ArtifactFlow's lock. The reviewed `qs` and `undici` overrides
remain in place. The Desktop extension advances to 1.0.12 for the updated bundle.

The published tarball's independently checked SHA-512 is
`sha512-rCd7XQDT3srplmeWA5GpEdS7UT63yQrCLuPS8im7D3V6M7+4EyYfEqfH0F2N4cnTC8/Q1FqkpheZpZ1fTU49LA==`.
The current lock SHA-256 is
`5d9d1456377be1b298178ae9a030cc7f3b74c97e52451dbd262d4b97a47b986c`.

## Reviewed version: 0.16.7

The 0.16.7 review covers upstream commit
`aa0c219b19e9f299fba599fe14df88b14d1e21a8` and the
[0.16.6 to 0.16.7 delta](https://github.com/punkpeye/mcp-remote/compare/v0.16.6...v0.16.7).
Custom-header environment variables are expanded before calculating the
credential-cache key. Different bearer tokens supplied through the same
`AUTH_HEADER` placeholder now select distinct caches. Cached OAuth registrations
may retain a portless loopback redirect URI when the host and path match;
explicit ports and non-loopback callback hosts retain their exact-match rules.

The published JavaScript delta matches those source changes after accounting
for version strings and generated chunk names. Runtime dependency declarations,
bundled dependency versions, CLI entrypoints, and the Node.js floor are unchanged.
Only the root bridge requirement and `mcp-remote` package entry change in
ArtifactFlow's lock; the other 80 registry packages and reviewed `qs` and
`undici` overrides remain unchanged. The Desktop extension advances to 1.0.11
for the changed bundled bytes.

The installed smoke checks that different expanded bearer tokens use different
credential-cache keys, while an equivalent literal header selects the same key.
This regression fails against 0.16.6. The existing authenticated MCP exchange,
redirect containment, and dependency security regressions remain required.

The published tarball's independently checked SHA-512 is
`sha512-mKYcD/mkD5yGlyc2fwU7zFkgGRxzEzBplPcLhoykgaqnQxW/IVC4ol6VHEqIhJkKDdmSNToI9MXiOXCsrsTjxA==`.
The current lock SHA-256 is
`26bee2131f6b53606280ec86f10447fa26c1bc3006fac082ed3853aa0fa878b9`.

## Previous review: 0.16.6

The 0.16.6 review covers upstream commit
`e4dc3713b0d6a727cbeb21f38324d20a6692dc5f` and the
[0.16.5 to 0.16.6 delta](https://github.com/punkpeye/mcp-remote/compare/v0.16.5...v0.16.6).
Device authorization and token endpoints now require HTTPS, with an HTTP
loopback exception. Client-credentials requests use the same endpoint policy.
Credential-bearing grant requests and authentication probes follow redirects
only within the selected origin, with a same-host HTTP-to-HTTPS exception on
default ports. Redirects are bounded to five hops; POSTs follow only 307/308
responses, preserving their method and body.

The published JavaScript delta matches those source changes after accounting
for version strings and generated chunk names. Runtime dependency declarations,
CLI entrypoints, bundled SDK code, and the Node.js floor are unchanged.
Only the root bridge requirement and `mcp-remote` package entry change in
ArtifactFlow's lock; the other 80 registry packages and reviewed `qs` and
`undici` overrides remain unchanged. The Desktop extension advances to 1.0.10
for the changed bundled bytes.

The installed smoke follows a same-origin authentication-probe redirect with
its configured headers intact, rejects a subsequent cross-origin redirect,
and completes the authenticated MCP exchange. This regression fails against
0.16.5, whose probes reach the other origin. ArtifactFlow continues to supply
its static bearer header without enabling OAuth grant options.

The published tarball's independently checked SHA-512 is
`sha512-QqlBqut/oeDUFwrB/Igs5vGikWSn6h5iM+7TCmiTGJAIuS3OJjzThWGjKLLtAz+NnLozvs2c2wGDkAXpzHepqw==`.
The lock SHA-256 at that review was
`3f0e690cd3f0323c048cc6f9bc227002c3c92908cedfdca56c46c9e35d54fc53`.

## Previous review: 0.16.5

The 0.16.5 review covers upstream commit
`533159a925e964055b4b0cb3877285e33041a566` and the
[0.16.0 to 0.16.5 delta](https://github.com/punkpeye/mcp-remote/compare/v0.16.0...v0.16.5).
It preserves loopback binding for an empty `--bind-host`, aligns IPv6 callback
URLs with the listener, and loads cached client registration before comparing
requested OAuth scopes. Refresh-token requests after a 401 now share a host
lease, and credential invalidation checks the refused token before deleting
stored credentials. ArtifactFlow continues to supply its static bearer header
without enabling those OAuth options.

The published JavaScript bundle contains MCP SDK client/core/server 2.4.0 and
Zod 4.6.7. Runtime dependency declarations and CLI entrypoints are unchanged.
Only the root bridge requirement and `mcp-remote` package entry change in
ArtifactFlow's lock; the other 80 registry packages, reviewed `qs` and `undici`
overrides, and Node.js floor are unchanged. The Desktop extension advances to
1.0.9 for the changed bundled bytes.

The published tarball's independently checked SHA-512 is
`sha512-HOvAySIYs9hojTHDWUJtKpx1RFi9OHLdJewdkwtOPuybq0uNmYrfeWGBH4mZ1rrIxwkFLJ+7823/96+KbC/4Og==`.
The lock SHA-256 at that review was
`db086bbd97b2a7612a69689ce176bae487aba6c8d386255c145ba28e024c789e`.

## Previous review: 0.16.0

The 0.16.0 review covers upstream commit
`11984b0e78e74f655ed493dc382b33897180cf9d` and the
[0.15.2 to 0.16.0 delta](https://github.com/punkpeye/mcp-remote/compare/v0.15.2...v0.16.0).
It adds an optional `--bind-host` for the OAuth callback listener, separate
from the advertised redirect hostname. Its default remains `127.0.0.1`.
ArtifactFlow's connector does not pass `--bind-host`; its static bearer header,
transport settings, and loopback callback binding are unchanged. The upstream
runtime dependencies and CLI entrypoints are unchanged.

The published tarball's independently checked SHA-512 is
`sha512-LvEbfF8fEjDKPoD+9ELThgaBPAThiq/pEBUfUXmlAZ1oxRiduP+dJ3NQvsaiFbWSoNqfKFoan49i3x9HYvD27g==`.
The lock SHA-256 at that review was
`20cd6748657f35f7d2007c3f1652addb8b34b44fef09f5fd9221c3fa3b7cc506`.

## Previous review: 0.15.2

The 0.15.2 review covers upstream commit
`373f7320f6afd1fdb00e0168826a3cea99102241` and the
[0.15.1 to 0.15.2 delta](https://github.com/punkpeye/mcp-remote/compare/v0.15.1...v0.15.2).
It clears the pending OAuth flow when a stale client registration is invalidated,
so a fresh registration can open its authorization browser. Flow files remain
available to the SDK's retry path. Other upstream changes adjust Windows tests;
runtime dependency declarations and CLI entrypoints are unchanged.
Comparison of both published JavaScript distributions, after accounting for
version strings and generated chunk names, shows only the pending-flow reset.
ArtifactFlow's static bearer header and transport settings remain unchanged.
The independently hashed published tarball SHA-512 is
`sha512-3PrXMgjJew6xbZH21D7AbtOoHwhvjWt1IY6wepHjKTZLPSkTPifdMVBFuoxsuF6WK6nUlZIgpSj5o5NscJ+XXw==`.

The lock updates `body-parser` from 1.20.6 to 1.20.9 for
[GHSA-27r3-jxmh-p828](https://github.com/expressjs/body-parser/security/advisories/GHSA-27r3-jxmh-p828).
The reviewed patch detaches and destroys the completed decompression stream,
handles late decoder errors, and validates unsupported charsets before creating
a stream. Its `qs` declaration is ~6.16.0; the reviewed override below
selects 6.16.1. No additional runtime package is introduced.
Its independently hashed tarball SHA-512 is
`sha512-FISIQxV5u91Y9gvuFq3q/tA/qTqLJn3AhRcEvyozyhJTh5OBFFtv827AdHU7Rbyct4r+Ba1/99oFa1Y3yuFsdw==`.

The bridge overrides `undici` to 7.30.1 for the
[EventSource memory bound](https://github.com/nodejs/undici/security/advisories/GHSA-4qv8-2p9j-2685),
[case-insensitive subresource-integrity check](https://github.com/nodejs/undici/security/advisories/GHSA-f72v-6w45-q472),
and [excessive content-encoding handling](https://github.com/nodejs/undici/security/advisories/GHSA-xjj6-f33q-929c)
security fixes. The [7.30.0 to 7.30.1 delta](https://github.com/nodejs/undici/compare/v7.30.0...v7.30.1)
also includes TLS session/error handling, connection-option preservation,
redirect-cache isolation, decompression error handling, bounded WebSocket pong
writes, and cookie-parser fixes. It adds no runtime dependencies and retains
Node.js >=20.18.1. Its independently hashed tarball SHA-512 is
`sha512-03KrMbjIFDWQR5RNPrSw3bd1r12JpyFQl9/yxjUbJtqkjmllqC5lFjZh6ujeuJCKr8EOQvRW872Oy/az+nLYxg==`.

The bridge overrides `qs` to 6.16.1 for
[GHSA-6pq8-jhm2-2vcw](https://github.com/advisories/GHSA-6pq8-jhm2-2vcw).
The [reviewed fix](https://github.com/ljharb/qs/commit/a952e75) prevents comma
serialization from throwing on JSON or parsed array elements with no callable
`toString`, including null-prototype objects and nested arrays. Callable custom
coercion and its deliberate exceptions retain their behavior. The installed
bridge smoke covers both encoding modes, hostile elements, ordinary values,
and normal query parsing. This dependency regression does not establish a
remotely reachable serialization path in ArtifactFlow.

The [6.16.1 changelog](https://github.com/ljharb/qs/blob/v6.16.1/CHANGELOG.md)
also covers parsing without mutating object input, dot/bracket handling,
bounded array merging, inherited array-format names, and encoder argument and
encoding corrections. The published package retains the same runtime dependency
declarations, Node.js engine range and BSD-3-Clause license. Its independently
hashed tarball SHA-512 is
`sha512-5Px6J7rfHBAGUhNQ3es4YzcOdBBw0SDcVtThJml4RdnKw4tKs2epA0kPZ+K8X+WiHktT93RHVcQ/3ym5aTCgtg==`.

At that `qs` update, only the `qs` entry changed in the dependency lock. The
bridge remained 0.15.2, Undici remained 7.30.1, and the Node.js floor and
`proxy-addr` 2.0.8 lock were unchanged. The Desktop extension advanced to 1.0.8
for the changed bundled bytes. The lock SHA-256 for that state was
`03751610ffd11515126d8787d751a220f14e7921fc983432f696c59c1b509ed0`.

## Previous review: 0.15.1

The 0.15.1 review covers upstream commit
`b529ea1356aa348b250e77f626ca3347ebae3de5` and the
[0.14.3 to 0.15.1 delta](https://github.com/punkpeye/mcp-remote/compare/v0.14.3...v0.15.1).
The update serves OAuth callback errors as plain text, preserves discovery and
issuer information within an authorization flow, releases completed callback
listeners, and stops retries when another instance's sign-in times out. An
optional completion redirect forwards no callback parameters. Static OAuth
client secrets are no longer cached; clients using that option must supply
their credentials on each invocation.

ArtifactFlow supplies a static bearer header and does not enable those OAuth
options. Default legacy protocol mode, environment-backed headers, CLI
entrypoints, bundled SDK code, and runtime dependency declarations are
unchanged. The shell connector retains the default HTTP-first transport;
Desktop and the direct smoke explicitly use HTTP-only transport and silent
logging. Protocol auto-discovery remains disabled.

The [published tarball](https://registry.npmjs.org/mcp-remote/-/mcp-remote-0.15.1.tgz)
was independently hashed; its SHA-512 integrity matches the lock:
`sha512-znJhxnoQZTDx9AieHZrRYs8YqWKpyH1SKyFEFnMTMDUPpx6r9dSc/L4lKf18DdWMQqKpbwWbfIZfyiVg2RSXzg==`.
Comparison of the published JavaScript confirms the reviewed source changes,
version, and generated chunk references account for the executable delta. The
[undici WebSocket decompression advisory](https://github.com/nodejs/undici/security/advisories/GHSA-3wwx-pv8p-q78v)
affects the previously locked 7.29.0 release. The bridge overrides this
transitive dependency to 7.30.0, which includes the 7.29.1 security fixes.
The [7.30.0 release](https://github.com/nodejs/undici/releases/tag/v7.30.0)
adds focused diagnostics, decompression, and HTTP/2 WebSocket fixes. Its
reviewed tarball SHA-512 is
`sha512-dkrQXeHSaoamnItlYbmzG0wFYrM0ZwDxCIg0A7aKjTyyhh9svRzCNFEzV+Vm05/yehjCzjDZ31KXfGEjYSztDQ==`.
The new lock SHA-256 is
`a37cbf102f51e41c6248efe7c9bd1b2c452f0a38e670b44d7cfa2a057106ba2b`.
The bridge also locks `proxy-addr` 2.0.8 for
[GHSA-jqcg-44mw-7w3h](https://github.com/advisories/GHSA-jqcg-44mw-7w3h).
The reviewed patch rejects cross-family trust matches for native IPv6 and
short-prefix IPv4-mapped subnets while retaining valid mapped subnet handling.
Its runtime dependencies, Node.js floor, and MIT license are unchanged.
The smoke exercises both single- and multiple-subnet trust paths with forged
forwarded headers and valid-address controls before the authenticated MCP exchange.
The Node.js floor is unchanged. The Desktop extension advances to 1.0.6 for
the changed bundled dependencies. The installed smoke verifies the bridge
version observed by the server, authenticated legacy initialize/tools-list
traffic without auto-discovery, and absence of the token from stdout/stderr.
