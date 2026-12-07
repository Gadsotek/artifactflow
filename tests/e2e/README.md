# Browser test matrix

Run browser tests only through `make e2e`; the wrapper supplies an isolated database, application
stack, and artifact origin.

Playwright is temporarily pinned to a daily build with the
[WebKit provisional navigation fix](https://github.com/microsoft/playwright/pull/44400).
Playwright 1.65.2 aborts when clicking the artifact preview notice's recovery link even though
the application page loads. Return to a stable Playwright release once it includes the fix.

Set `PLAYWRIGHT_OUTPUT_DIR` and `PLAYWRIGHT_HTML_OUTPUT_DIR` to fresh temporary directories when
you need to preserve an earlier run's traces and report.

HTML reports are saved without automatically opening a server, including after failures, so the
wrapper can stop its dedicated services and drop its temporary database. After the wrapper exits,
inspect a report with `npx playwright show-report` (or pass your custom HTML report directory).

The artifact egress matrix reports safe process diagnostics if its setup command fails:
Make/child exit codes, a termination signal or spawn code, SQLSTATE, and recognized runtime
failure labels. It suppresses raw output and command arguments because account setup includes
passwords. A failed schema preflight is not evidence of missing migrations; use the reported
diagnostics before choosing a repair. Rerun this probe across all three engines with
`E2E_GREP='sandboxed HTML artifact blocks guarded outbound APIs' make e2e`.

- A second Laravel server inside the e2e app container uses Cloudflare's published always-pass
  credentials. The browser loads the real login and password-recovery pages and verifies their
  emitted CSP, nonce, action, challenge frame, and generated token. The normal e2e server receives
  blank Turnstile credentials. The runner therefore needs outbound HTTPS access to
  `https://challenges.cloudflare.com`. Server-side action and hostname validation stay in
  deterministic feature tests because Cloudflare's dummy Siteverify response hardcodes
  `action: test`; production rejects every published test credential. The auxiliary server defaults
  to host port `18182`; `E2E_TURNSTILE_APP_PORT` overrides the Compose mapping, Laravel `APP_URL`,
  and Playwright target together. Its container healthcheck requires both app servers to answer
  `/up` before the suite starts.
- Every Playwright test runs on Chromium.
- A test whose title includes `@artifact-security` also runs on Firefox and WebKit.
- Playwright WebKit is not released Safari or iOS. Keep the
  [manual Safari/iOS pass](../../docs/operations/browser-checks.md).

Add `@artifact-security` when the result depends on browser enforcement or engine-specific behavior
at the artifact boundary, including:

- CSP or iframe sandbox restrictions;
- application/artifact origin separation and cookie isolation;
- `__Host-` credential-cookie acceptance, rejection of sibling-domain injection,
  and request isolation under controlled HTTPS responses in all three engines;
- nested browsing contexts, document parsing, or browser networking APIs;
- Mermaid sanitization on the trusted application origin.

Ordinary editor, layout, and application-flow tests remain Chromium-only unless the feature has a
specific cross-engine compatibility requirement. Use explicit DOM or application readiness
assertions; do not use `networkidle`, which is unreliable in WebKit.

The host-cookie test uses a loopback HTTPS server and a CONNECT proxy that accepts only its three
synthetic sibling hosts. Cookie assertions read the receiving server's headers; mocked WebKit
responses can omit browser-managed Cookie headers from Playwright's request observation. The
fixture requires `openssl` on the runner, generates its test key and certificate in memory, and
ignores certificate trust only in that test context. It needs no DNS or machine trust-store changes.
The key is generated in Node and passed through a fixed `cat | openssl` pipeline so OpenSSL
receives a real stdin pipe instead of Node's Linux socket-backed stdio. Only the certificate
reaches stdout. Tooling regressions check that fixture startup creates no files, completes a
TLS handshake, records request headers, and omits captured output from setup errors.
PHP feature tests separately verify application cookie issuance and authentication; the browser
fixture does not validate production TLS or reverse-proxy configuration.

Public-site geometry tests set `contextOptions.reducedMotion` and verify the browser media query
and disabled thumb transition before measuring the theme switch. `reducedMotion` is not a
top-level Playwright Test option; putting it there leaves the animation enabled.

The artifact parser differential fuzzer is part of the tagged security corpus. Its PHP generator
feeds seeded tokenizer/tree-builder mutations through the exact server-side response rewriter, and
Playwright parses both the raw and rewritten bytes without the runtime JavaScript guard. Every
rewritten document must report `window.frames.length === 0` in Chromium, Firefox, and WebKit.
Inputs that deliberately exhaust the bounded rewrite budget are reported as rejected rather than
returned as partially hardened HTML; the PHP responder suite separately verifies that production
turns those rejections into a fixed, non-reflective 422 response.
CI derives the seed from `GITHUB_SHA`; local runs use a stable fallback. A failure prints a complete
reproducer. Run a focused or expanded corpus with:

```sh
E2E_GREP='artifact parser differential fuzz corpus' make e2e
ARTIFACT_PARSER_FUZZ_SEED=123 ARTIFACT_PARSER_FUZZ_CASES=512 \
  E2E_GREP='artifact parser differential fuzz corpus' make e2e
```
