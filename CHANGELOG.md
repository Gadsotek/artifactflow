# Changelog

All notable changes to ArtifactFlow will be documented here.

Review each release's upgrade notes before updating an installation.

## v1.1.7 — 2026-12-31

This security update patches the SQLite library bundled in the runtime
images. Upgrading from v1.1.6 requires no database migration or configuration
changes.

### Security

- Require Alpine `sqlite-libs` 3.54.1-r2 or later in the app, image parser
  and document processors to address CVE-2026-154739 and CVE-2026-154740.
  [#358](https://github.com/Gadsotek/artifactflow/issues/358) ·
  [#359](https://github.com/Gadsotek/artifactflow/pull/359)

### Upgrade from v1.1.6

1. Back up the database and private artifact storage. For published images,
   [verify the digests and attestations](docs/operations/verification.md#verifying-release-images).
   Rebuild any images you maintain from source.
2. If you use the [image parser](docs/operations/processors.md#images),
   rebuild it from v1.1.7 with `make build-prod` and replace its running
   replicas. The release workflow publishes only the app and document
   processor images.
3. Replace every app, artifact host, worker, scheduler and enabled document
   processor replica. Run `php artisan artifactflow:doctor` on the app role.
   [Production upgrade guide](docs/operations/production.md#first-boot-and-upgrades)

## v1.1.6 — 2026-12-30

This release lets operators raise the HTML report size limit, keeps drafts
open after a failed save, and makes current external access easier to find.
**Apply the database migration before serving the new version**, even if you
keep the default limits.

### Security

- Update `league/commonmark` to 2.12.0 and `egulias/email-validator` to 4.0.7
  to resolve the Composer audit findings.
  [#352](https://github.com/Gadsotek/artifactflow/issues/352) ·
  [#353](https://github.com/Gadsotek/artifactflow/pull/353)
- Update the development dependency `minimatch` to 11.0.31 for both ESLint
  consumers to resolve the nightly npm audit finding.
  [#356](https://github.com/Gadsotek/artifactflow/issues/356)

### Changed

- Operators can raise the HTML limit from the 5 MiB default to as much as
  64 MiB. Startup, Doctor and Administration check that the configured
  request limits can accommodate these reports.
  [#351](https://github.com/Gadsotek/artifactflow/issues/351)
- When external sharing is enabled, **Current access** lists active links and
  lets you revoke an open viewing session after someone redeems a one-time
  link. Browse older entries separately under **Past links**.
  [#345](https://github.com/Gadsotek/artifactflow/pull/345)
- Update the reviewed MCP bridge to `mcp-remote` 0.20.0 and the Claude Desktop
  extension to 1.0.19. The bridge reconnects dropped notification streams
  and closes sessions on shutdown. Dependabot PRs now preview verified pin
  updates for a maintainer to review and apply with one confirmation.
  [Bridge review](docs/operations/mcp-bridge.md#upgrade-and-verification) ·
  [#348](https://github.com/Gadsotek/artifactflow/pull/348) ·
  [#354](https://github.com/Gadsotek/artifactflow/pull/354)

### Fixed

- Preview and save the same bytes for pasted HTML. A failed save keeps the
  draft in the open editor. HTML and Markdown editors preserve the selection
  during startup and prevent edits while a successful save reloads the page.
  Switching views or saving only a change summary preserves the original
  Markdown source.
  [#353](https://github.com/Gadsotek/artifactflow/pull/353)
- Preserve saved installation limits when an operator turns off mandatory
  two-factor authentication during account recovery.
  [#353](https://github.com/Gadsotek/artifactflow/pull/353)

### Maintenance

- Update Guzzle to 8.9.1, Guzzle Promises to 3.3.0, Laravel Echo to 2.6.5,
  Vite to 8.4.6 and the pinned Trivy scanner to 0.77.0.
  [#346](https://github.com/Gadsotek/artifactflow/pull/346) ·
  [#347](https://github.com/Gadsotek/artifactflow/pull/347) ·
  [#350](https://github.com/Gadsotek/artifactflow/pull/350) ·
  [#355](https://github.com/Gadsotek/artifactflow/pull/355)

### Upgrade from v1.1.5

1. Back up the database and private artifact storage. Verify the release image
   digests and attestations. For source deployments, rebuild the runtime images
   and frontend assets.
2. Check that `ARTIFACT_MAX_BYTES` is at most 64 MiB before startup. For HTML
   above 5 MiB, [configure the read, upload and request limits together](docs/operations/configuration.md#larger-html-reports).
   Check upstream proxies too. Markdown and image uploads retain their 5 MiB
   ceilings.
3. Apply the migration for the HTML write limit and refresh the artifact-host
   database grants before serving traffic. Update every app, artifact host,
   worker, scheduler and enabled processor replica. If you raised the HTML
   limit, check any saved **Storage and limits** settings. Run
   `php artisan artifactflow:doctor` on the app role.
   [Production upgrade guide](docs/operations/production.md#first-boot-and-upgrades)
4. If you use the shell connector, rerun `./scripts/connect-mcp.sh` to select
   the updated bridge. If you distribute the Claude Desktop extension,
   [build and distribute version 1.0.19](docs/operations/mcp-desktop.md) separately.

## v1.1.5 — 2026-12-26

This security update fixes two CPU exhaustion issues in Carbon. It also lets
you pin external links to a specific version in the browser and makes HTML
file replacement easier to find.

### Security

- Update `nesbot/carbon` from 3.16.1 to 3.17.0. Carbon could use excessive
  CPU when parsing long localized dates and durations or reading intervals
  with a supplied format.
  [GHSA-5cvh-686p-h46c](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-5cvh-686p-h46c) ·
  [GHSA-3hfg-7jjg-93f8](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-3hfg-7jjg-93f8)

### Changed

- When external sharing is enabled, use **Shared version** in the browser
  to pin a new link to a retained version. Pinned links exclude later edits
  and stop working if the selected version is removed. New links still
  follow the latest version by default.
  [#342](https://github.com/Gadsotek/artifactflow/pull/342)

### Fixed

- Show **Replace from HTML file** above the source editor so you can upload
  a new version without scrolling through the entire document.
  [#343](https://github.com/Gadsotek/artifactflow/pull/343)

### Maintenance

- Update League CommonMark to 2.11.5, Guzzle Promises to 3.2.1, Guzzle PSR-7
  to 3.8.0, the Resend PHP client to 1.23.0, and Easy Coding Standard to 13.3.28.
  [#339](https://github.com/Gadsotek/artifactflow/pull/339)
- Update Laravel Echo to 2.6.4 and the Laravel Vite plugin to 3.2.2.
  [#340](https://github.com/Gadsotek/artifactflow/pull/340)

### Upgrade from v1.1.4

- Back up the database and private artifact storage. Update the application,
  artifact host, worker, scheduler, and each enabled processor using the
  verified release digests. Source-based deployments should rebuild the runtime
  images and frontend assets. No database migrations or environment changes
  are required when upgrading from v1.1.4.
  [Production operations guide](docs/operations/production.md)

## v1.1.4 — 2026-12-25

This patch release fixes editor and workbook link dialogs and updates dependencies.

### Fixed

- Keep Save new version, Copy draft, and Open current version visible in the
  HTML and Markdown edit dialogs. The HTML editor now scrolls all the way to
  Upload replacement. Line numbers use the dark palette in dark mode.
  [#336](https://github.com/Gadsotek/artifactflow/pull/336)
- Let users scroll through long Excel link destinations and reach both actions
  in the confirmation dialog on narrow screens.
  [#337](https://github.com/Gadsotek/artifactflow/pull/337)

### Maintenance

- Update League CommonMark to 2.11.4 and the Resend PHP client to 1.22.0.
  [#333](https://github.com/Gadsotek/artifactflow/pull/333)
- Update the development-only globals package to 17.15.1.
  [#334](https://github.com/Gadsotek/artifactflow/pull/334)

### Upgrade from v1.1.3

- Back up the database and private artifact storage. Update the application,
  artifact host, worker, scheduler, and each enabled processor using the
  verified release digests. Source-based deployments should rebuild the runtime
  images and frontend assets. The v1.1.3 database schema and environment
  settings are compatible with this release.
  [Production operations guide](docs/operations/production.md)

## v1.1.3 — 2026-12-24

This security maintenance release updates Markdown and Mermaid rendering, the
reviewed MCP bridge, and the public documentation.

### Security and maintenance

- Update League CommonMark to 2.11.2, including the fix flagged by the nightly
  dependency audit, and Laravel to 13.49.0.
  [CommonMark audit fix](https://github.com/Gadsotek/artifactflow/commit/6952502e516c5a2dd65610953bc15c900c5890ec) ·
  [#327](https://github.com/Gadsotek/artifactflow/pull/327)
- Upgrade to Mermaid 13.0.0 with its stricter security mode. ArtifactFlow keeps
  HTML and image labels disabled and sanitizes rendered SVG with DOMPurify 3.5.2.
  [#324](https://github.com/Gadsotek/artifactflow/pull/324) ·
  [#331](https://github.com/Gadsotek/artifactflow/pull/331)

### Changed

- Update the reviewed bridge to `mcp-remote` 0.19.0 and the separately
  distributed Claude Desktop extension to 1.0.17. The bridge now uses Node's
  HTTP server for its OAuth callback and drops Express, qs, and proxy-addr.
  [Bridge review](docs/operations/mcp-bridge.md#reviewed-version-0190) ·
  [#326](https://github.com/Gadsotek/artifactflow/pull/326)
- Refresh the website and README to show how full-text search and related
  pages help people and MCP clients find and reuse saved artifacts.
  [#330](https://github.com/Gadsotek/artifactflow/pull/330)
- Update Vite to 8.4.5 and Playwright to 1.66.1. Improve Firefox browser
  coverage of keyboard input in the saved artifact editor.
  [#325](https://github.com/Gadsotek/artifactflow/pull/325) ·
  [#331](https://github.com/Gadsotek/artifactflow/pull/331)

### Upgrade from v1.1.2

- Back up the database and private artifact storage. Update the application,
  artifact host, worker, scheduler, and each enabled processor together using
  the verified release digests. Source-based deployments should rebuild the
  runtime images and frontend assets. The v1.1.2 database schema and environment
  settings are compatible with this release.
  [Production operations guide](docs/operations/production.md)
- Re-run `./scripts/connect-mcp.sh` to select the updated bridge. If you
  distribute the Claude Desktop extension, build version 1.0.17 for users to
  install separately. [Claude Desktop setup](docs/operations/mcp-desktop.md)

## v1.1.2 — 2026-12-18

This security maintenance release refreshes the container runtimes and locked
dependencies, and updates the reviewed MCP bridge.

### Security and maintenance

- Upgrade the application, image parser, PDF processor, and DOCX processor to
  PHP 8.6.1. The application and DOCX images use digest-pinned FrankenPHP 1.14.2
  and verify its Go dependencies and loopback TLS during the build. Refresh
  Alpine packages across the affected images, including BusyBox and SQLite.
  [#320](https://github.com/Gadsotek/artifactflow/pull/320)
- Update Guzzle to 8.8.1 and refresh the Symfony dependencies flagged by the
  dependency audit.
  [Guzzle advisory](https://github.com/guzzle/guzzle/security/advisories/GHSA-jxpx-53gf-mvvw) ·
  [#318](https://github.com/Gadsotek/artifactflow/pull/318) ·
  [#315](https://github.com/Gadsotek/artifactflow/pull/315)

### Changed

- Update the reviewed bridge to `mcp-remote` 0.18.3 and the separately
  distributed Claude Desktop extension to 1.0.16. The bridge handles cookies
  by name and path and exits when the host disconnects during startup.
  [Bridge review](docs/operations/mcp-bridge.md#reviewed-version-0183)
- Update Laravel MCP to 1.4.0, Laravel Reverb to 1.15.0, and the Resend PHP
  client to 1.21.0. Refresh the PHP test tools and frontend build dependencies.
  [#310](https://github.com/Gadsotek/artifactflow/pull/310) ·
  [#307](https://github.com/Gadsotek/artifactflow/pull/307) ·
  [#316](https://github.com/Gadsotek/artifactflow/pull/316)
- Refresh the project website, README, and GitHub wiki content.
  [#311](https://github.com/Gadsotek/artifactflow/pull/311) ·
  [#312](https://github.com/Gadsotek/artifactflow/pull/312)

### Upgrade from v1.1.1

- Back up the database and private artifact storage. Update the application,
  artifact host, worker, scheduler, and each enabled processor together using
  the verified release digests. Source-based deployments should rebuild the
  runtime images and frontend assets, including the dedicated image parser
  wherever it is used. This release adds no migrations or configuration changes.
  [Production operations guide](docs/operations/production.md)
- Re-run `./scripts/connect-mcp.sh` to select the updated bridge. If you
  distribute the Claude Desktop extension, build version 1.0.16 for users to
  install separately. [Claude Desktop setup](docs/operations/mcp-desktop.md)

## v1.1.1 — 2026-12-11

This security maintenance release updates Laravel from 13.45.0 to 13.46.0,
addressing all six advisories reported by the Composer audit.
[Laravel 13.46.0](https://github.com/laravel/framework/releases/tag/v13.46.0) ·
[#305](https://github.com/Gadsotek/artifactflow/pull/305)

- Use stable Playwright 1.66.0 for the WebKit preview recovery test and wait for
  the Metadata dialog handler before testing keyboard activation.
  [#305](https://github.com/Gadsotek/artifactflow/pull/305)
- Update the development-only Rector dependency to 2.9.4.
  [#303](https://github.com/Gadsotek/artifactflow/pull/303)

### Upgrade from v1.1.0

- Back up the database and private artifact storage, then update the app,
  artifact host, worker, scheduler, and each enabled processor using the
  v1.1.1 release digests. [Production operations guide](docs/operations/production.md)

## v1.1.0 — 2026-12-09

This release expands MCP search and page organization, adds version-pinned
external links, and reorganizes the artifact detail page.

### Added

- System Admins can enable MCP passage retrieval in Installation settings. It is
  off by default. `search_passages` requires both `mcp:search` and `mcp:read`
  and returns excerpts with citations to the exact retained revision. It
  indexes current Markdown, static HTML, and stored text from enabled PDF and
  DOCX artifacts. [#267](https://github.com/Gadsotek/artifactflow/pull/267) ·
  [MCP guide](docs/operations/mcp.md#passage-retrieval)
- MCP clients can use ranked search, paginated results, text-only reads, and
  workspace trees. Artifact pages can record the original document date,
  related pages, and grounding sources. Workspace and category hubs give
  readers a place to start. Proposed replacements can be reviewed in the app,
  and permanent deletion through MCP requires browser approval from a workspace
  administrator. [#275](https://github.com/Gadsotek/artifactflow/pull/275)
- Authorized MCP clients can list and revoke external shares and pin a new link
  to a retained revision. Links created without a pin continue to follow the
  current revision. [#275](https://github.com/Gadsotek/artifactflow/pull/275) ·
  [External sharing](docs/architecture/external-sharing.md)

### Changed

- Workspace navigation and Library results make the hierarchy easier to follow.
  The artifact detail page brings edit and replace actions next to the title,
  groups sharing controls, and supports keyboard navigation in its action menus.
  [#275](https://github.com/Gadsotek/artifactflow/pull/275) ·
  [#283](https://github.com/Gadsotek/artifactflow/pull/283)
- Update the reviewed MCP bridge to `mcp-remote` 0.18.0 and the separately
  distributed Claude Desktop extension to 1.0.14. Refresh the locked PHP and
  JavaScript dependencies.
  [#292](https://github.com/Gadsotek/artifactflow/pull/292) ·
  [#293](https://github.com/Gadsotek/artifactflow/pull/293)
- Update GitHub Actions' `actions/setup-node` to 7.2.0. Keep the December 6
  Playwright build with the WebKit navigation fix and review further 1.66.0
  prereleases manually. [#296](https://github.com/Gadsotek/artifactflow/pull/296) ·
  [#298](https://github.com/Gadsotek/artifactflow/pull/298)

### Security and maintenance

- Update Mermaid's DOMPurify dependency to 3.5.1. Raise the production Alpine
  minimums for OpenSSL, BusyBox, and libxml2 where installed, and refresh the
  PDF processor's build and runtime libseccomp pins to `2.6.2-r0`.
  [#282](https://github.com/Gadsotek/artifactflow/pull/282) ·
  [#285](https://github.com/Gadsotek/artifactflow/pull/285) ·
  [#293](https://github.com/Gadsotek/artifactflow/pull/293)
- Require Alpine SQLite `3.54.1-r0` or newer in the application and processor
  runtimes to address the SQLite advisories flagged by the production scan.
  [#295](https://github.com/Gadsotek/artifactflow/pull/295) ·
  [Alpine security data](https://secdb.alpinelinux.org/v3.24/main.json)

### Upgrade from v1.0.2

- Back up the database and private artifact storage. Apply the database
  migrations with `make migrate` or your deployment's equivalent before serving
  the new image. Update the app, artifact host, worker, scheduler, and each
  enabled processor together using the verified release digests.
  [Production operations guide](docs/operations/production.md)
- Run `make reindex-search` after migrating to populate the new stemmed search
  index and refresh the extracted text of existing HTML pages. If enabling MCP
  passage retrieval, keep the worker running for the background backfill.
  [Search maintenance](docs/operations/maintenance.md#search-maintenance)
- Re-run `./scripts/connect-mcp.sh` to select the updated bridge. Administrators
  distributing the Claude Desktop extension can build version 1.0.14 for users
  to install separately. [Claude Desktop setup](docs/operations/mcp-desktop.md)
- External sharing and the PDF, XLSX, and DOCX processors are off by default.
  Follow their production-enablement checks, including the PDF prerequisite
  for DOCX. [Release checklist](RELEASE-CHECKLIST.md)

## v1.0.2 — 2026-11-26

Security and maintenance update for the application, document processors, and
MCP bridge.

### Security

- Update Symfony HTTP Foundation, HTTP Kernel, Mailer, and Routing to 8.1.12.
  This addresses CVE-2026-133743, CVE-2026-133746, CVE-2026-133751,
  CVE-2026-133754, and CVE-2026-133755.
  [Symfony 8.1.12](https://github.com/symfony/symfony/releases/tag/v8.1.12) ·
  [#269](https://github.com/Gadsotek/artifactflow/pull/269)
- Require libxml2 2.13.9-r3 or newer for CVE-2026-86144 in the application, the
  image parser build, and the PDF and DOCX processor images.
  [#263](https://github.com/Gadsotek/artifactflow/pull/263)

### Changed

- Update the reviewed MCP bridge to `mcp-remote` 0.16.7 and the Claude Desktop
  extension to 1.0.11. The bridge expands custom header variables before
  computing its credential cache key, so different bearer tokens select
  different caches.
  [MCP bridge review](docs/operations/mcp-bridge.md#reviewed-version-0167)
- Update Laravel MCP to 1.2.1, Guzzle to 8.6.0, and the Resend PHP client to
  1.19.0. Refresh the PHP type-coverage plugin and Easy Coding Standard.
  [#264](https://github.com/Gadsotek/artifactflow/pull/264) ·
  [#266](https://github.com/Gadsotek/artifactflow/pull/266)
- Use the same digest-pinned Trivy 0.76.2 image for vulnerability scanning and
  release SBOM generation.
  [#263](https://github.com/Gadsotek/artifactflow/pull/263)

### Upgrade from v1.0.1

- Back up the installation and update the application, artifact host, worker,
  scheduler, and each enabled document processor together. Pin the image
  digests from the release and verify their provenance and SBOMs.
  [Production operations guide](docs/operations/production.md)
- For source-based deployments, rebuild the runtime images and frontend assets
  from this release. Rebuild the dedicated image parser wherever it is used.
- This release requires no new database migrations or configuration changes.

## v1.0.1 — 2026-11-20

Security and maintenance update for the application runtimes, document processors,
development stack, and PHP dependencies. Includes the merged repairs from
[#257](https://github.com/Gadsotek/artifactflow/pull/257) and
[#259](https://github.com/Gadsotek/artifactflow/pull/259).

### Security

- Rebuild the application and DOCX processor's FrankenPHP binaries with Go
  1.27.4, including the HTTP/1 request-body/header concurrency fix for
  [CVE-2026-97054](https://pkg.go.dev/vuln/GO-2026-6859).
- Select `golang.org/x/crypto` 0.59.0 in both binaries and reject the removed,
  unmaintained OpenPGP import path in the compiled dependency graph
  ([GO-2026-5932](https://pkg.go.dev/vuln/GO-2026-5932)). Preserve the reviewed
  JOSE migration, source and patch hashes, licenses, and compatibility tests.
- Require zlib 1.4-r0 or newer in the PDF runtime, incorporating upstream
  [zlib security fixes](https://zlib.net/ChangeLog.txt), including CVE-2026-4738.
- Update the development-only minimatch override to 11.0.9 for
  [GHSA-cf2h-pxjq-68xw](https://github.com/isaacs/minimatch/security/advisories/GHSA-cf2h-pxjq-68xw).
  Regression tests cover bounded compilation, complete expansion, and ordinary
  file selection through both ESLint consumers.
- Refresh the shared Node 26 image digest for frontend builds and the XLSX
  processor. Require patched apt, Brotli, and Linux-header packages in the
  Debian development image; container headers do not update the host kernel.

### Fixed

- Restore PDF image builds after Alpine replaced the previous exact OpenJDK
  package revision. Pin both the build JDK and runtime JRE to
  `21.0.13.1_p2-r0`, retaining PDFBox validation and processor containment.
- Give the Smallstep SSH test fixtures explicit principals for x/crypto 0.59.0
  compatibility. Keep upstream rejection of missing or empty principals and run
  the SSH regression suite during both FrankenPHP builds.

### Changed

- Refresh the local Compose stack to digest-pinned PostgreSQL 17.12, Caddy
  2.11.9, Adminer 6.3.0, and Mailpit 1.34.0 images. Compose remains local-only.
- Update Laravel to 13.43.0, Reverb to 1.14.0, Guzzle to 8.5.2, and Monolog to
  3.13.0, with the related locked PHP dependencies. Refresh Tinker to 3.2.0,
  PHPStan to 2.3.7, and Rector to 2.8.5.

### Dependency status

- Picomatch's [GHSA-fc5q-39xc-vjpf](https://github.com/advisories/GHSA-fc5q-39xc-vjpf)
  was withdrawn on November 18; no new picomatch patch or temporary audit
  exception is included. The normal dependency-audit gates remain enabled.
- Remaining upstream findings in supporting and development images are not
  suppressed. Scan those images independently; the application and processor
  release gates do not establish that every dependency is free of advisories.

### Upgrade from v1.0.0

- Back up the installation and update every application, artifact-host, worker,
  and scheduler role, together with each enabled PDF, XLSX, and DOCX processor.
  Pin release image digests and verify their SBOMs and provenance using the
  [production operations guide](docs/operations/production.md).
- Source-based deployments must rebuild their runtime images and frontend
  assets from the same release. Rebuild the dedicated `image-parser` target
  wherever used; the release does not publish a standalone image-parser image.
- Review the local PostgreSQL 17.12 maintenance update and back up its data
  before recreating development services. The database major version stays 17.
- This release adds no database migrations or configuration requirements.
  External sharing and PDF/XLSX/DOCX remain default-off, with all existing
  isolation and production-enablement requirements unchanged.

## v1.0.0 — 2026-11-17

The first stable release of ArtifactFlow's existing artifact workflow: save,
find, use, version, and share useful AI-generated work in a shared workspace.
People can use the application without Git or development tooling; authorized
MCP clients can retrieve and continue work across AI tools.

### Changed

- Remove current alpha status from the README, website, roadmap, security
  policy, and wiki source. Keep the existing product positioning, visual design,
  isolation boundaries, operator responsibilities, and independent-audit
  disclosure. This milestone does not enable additional features by default.
- Update the reviewed MCP bridge to `mcp-remote` 0.16.6 and the independently
  versioned Claude Desktop extension to 1.0.10. Keep the integrity-locked
  installation and Node.js 20.18.1 minimum for the bridge.
- Refresh application dependencies and development tooling through the merged
  Composer and npm maintenance updates since v0.3.9, including Playwright
  1.65.1 and ESLint 10.15.0 from [#254](https://github.com/Gadsotek/artifactflow/pull/254).

### Security and release verification

- Cover the MCP bridge's bounded same-origin authentication redirects and
  rejection of cross-origin redirects with an authenticated transport smoke
  test. Review the 0.16.6 HTTPS/loopback restrictions for device and client
  credential endpoints without changing ArtifactFlow's static-token setup.
- Reject ambiguous DOCX field alternate content and detect fields in UTF-16
  XML before conversion, preserving the reviewed passive field profile.
- Check CLA coverage for the PR opener and credited authors/coauthors against
  trusted GitHub identities; retain the separate protected `cla` check.
- Select each published container digest from its intended registry repository.
  Verify both release-workflow provenance and CycloneDX SBOM attestations for
  all four published images. Keep every existing release gate.

### Fixed

- Accept ordinary DOCX cross-reference names and cached hyperlink fields,
  equivalent internal Office relationships, and XLSX workbooks with hidden
  sheets or unused hidden rows/columns beyond the visible preview area.
  Omit merges spanning hidden content without exposing hidden cells. Apply
  the database migration and rebuild viewer assets when upgrading; downgrade
  refuses to invalidate retained versions that need the expanded hidden limits.
- Admit highly compressible XLSX/DOCX content within the existing absolute
  expansion and execution limits. Permit validated, user-selected PDF local
  navigation and HTTP/HTTPS/email links while rejecting automatic actions,
  action chains, unsafe schemes, and remote-file actions. Rebuild the PDF,
  XLSX, and DOCX processor images to apply these compatibility changes.
- Accept passive PDF initial-page and zoom destinations instead of rejecting
  every `OpenAction` entry as active content. Validate the destination's page,
  view mode, and parameters while continuing to reject executable opening
  actions. Rebuild and redeploy the PDF processor to apply this compatibility fix.
- Avoid hydrating and authorizing every preceding page for out-of-range Library
  pagination requests while preserving exact page authorization.

The PDF/Office compatibility entries above were previously placed under v0.3.9
on `main` after that release. They are first included in the 1.0.0 release;
the v0.3.9 tag does not contain them or the XLSX migration.

### Upgrade from v0.3.9

- Back up and verify restoration before upgrading. Deploy the verified release
  application image to the app, artifact-host, worker, and scheduler roles,
  together with each enabled PDF, XLSX, and DOCX processor image. Verify each
  image's own SBOM and provenance through the
  [production operations guide](docs/operations/production.md).
- Run `make migrate` through the configured deployment workflow before serving
  the new image. This release adds
  `2026_11_04_000001_separate_xlsx_hidden_content_limits.php`. It expands hidden
  content accounting without increasing the visible workbook limits. A
  downgrade refuses to narrow the constraint while retained versions exceed
  the old profile.
- Rebuild viewer assets when building a custom application image; deploy the
  application, viewer, and enabled processors from the same release.
- Re-run `./scripts/connect-mcp.sh` to select the reviewed bridge. Administrators
  distributing the Desktop extension must build and install 1.0.10 separately;
  existing bundles do not update themselves. Existing personal MCP tokens
  remain valid.
- External sharing, PDF, XLSX, and DOCX remain default-off. Preserve all
  production-enablement checks, including the PDF prerequisite for DOCX and
  the manual released-Safari/iOS checks. One-time sharing still means one
  successful redemption without time-based expiry; it cannot be combined
  with the expiring mode.

## v0.3.9 — 2026-11-08

Security and maintenance update for credential cookies, production runtimes,
and MCP clients, with refreshed application dependencies and build tooling.

### Security

- Bind secure session and trusted-device credentials to the application
  hostname using `__Host-` cookies. Production now requires `Path=/` and
  no `Domain` attribute, preventing sibling hosts from injecting these
  cookie names through a shared parent domain. Upgrading requires clearing
  explicit `SESSION_DOMAIN` settings, refreshing cached configuration,
  and signing in and enrolling trusted devices again.
- Pin Mermaid's DOMPurify dependency to 3.4.17 for the upstream sanitization
  fixes, keeping the override, lockfile, verifier, and security contract aligned.
- Require patched Brotli 1.2.1-r0 or newer in the application, image-parser,
  PDF, and DOCX runtime images for CVE-2026-111497. Rebuild these images to
  replace the vulnerable library inherited from their pinned base images.
- Require curl and libcurl 8.23.0-r0 or newer in those runtime images for
  [CVE-2026-92392](https://curl.se/docs/CVE-2026-92392.html), fixing the
  HTTP/2 upload use-after-free inherited from the pinned base images.
- Require musl and musl-utils 1.2.6-r3 or newer in the application,
  image-parser, PDF, and DOCX runtime images, and update the PDF processor's
  OpenJDK runtime to 21.0.13.0.3_p1-r0.
- Rebuild application and DOCX FrankenPHP binaries with go-jose 4.1.6 and
  x/net 0.62.0. The reviewed Smallstep source migration removes go-jose v3
  from the compiled dependency graph while preserving upstream identities,
  licenses, source hashes, and compatibility regressions.
- Update the locked MCP bridge dependencies to body-parser 1.20.9,
  undici 7.30.1, and qs 6.16.1; refresh the reviewed lock fingerprints.
- Update Symfony Mime to 8.1.10 and HTTP Foundation to 8.1.11, with
  regressions rejecting invalid MIME parameter names while preserving
  valid filename encoding. Pin the frontend minimatch override to 11.0.1.

### Changed

- Update the reviewed MCP bridge to `mcp-remote` 0.16.0 and the Claude
  Desktop extension to 1.0.8. The Node.js 20.18.1 minimum and static
  bearer-token connection remain supported.
- Update Laravel to 13.40.0, Laravel MCP to 1.1.2, Mermaid to 12.3.0,
  Tabulator to 6.7.1, and supporting PHP, frontend, and development tools.
- Clarify the artifact workflow, controlled sharing, and operator
  responsibilities across the README, public site, and operations guides.

### Fixed

- Keep the host-cookie HTTPS test fixture memory-only while making its
  OpenSSL input portable to Linux CI.
- Leave `SESSION_DOMAIN` empty in the production environment example,
  matching the host-only cookie contract and its regression test.
- Resolve Rector Laravel from its scoped upstream repository and update it
  to 2.7.3. Remove the redundant abandoned standalone contracts dependency
  through a normal Composer update, keeping the dependency audit and Laravel
  rules active.
- Cover Laravel MCP 1.1's supported legacy protocol versions, including
  `2025-03-26`, through initialization and session-free tool requests.
- Preserve safe process diagnostics for artifact-egress browser setup failures
  instead of reporting every command failure as a missing database schema.
- Bound browser CI setup and install its required operating-system libraries
  without relying on the slow Azure archive mirror.

### Upgrade from v0.3.8

- Update the application image for every application, artifact-host, worker,
  and scheduler role, plus each enabled PDF, XLSX, and DOCX processor. Pin
  release image digests and verify SBOMs and provenance using the
  [production operations guide](docs/operations/production.md).
- Rebuild and redeploy the dedicated `image-parser` target from the `v0.3.9`
  source wherever it is used. The release workflow does not publish a
  standalone image-parser image.
- Keep `SESSION_SECURE_COOKIE=true`, set `SESSION_PATH=/`, and clear any
  explicit `SESSION_DOMAIN`, including an app-only domain. Rebuild cached
  configuration through the normal deployment process. Users must sign in
  again and re-establish trusted devices; existing external viewing sessions
  are unaffected.
- Re-run `./scripts/connect-mcp.sh` to select the updated integrity-locked
  bridge. Administrators distributing the Desktop extension should build and
  install version 1.0.8; existing bundles do not update themselves. Existing
  personal MCP tokens remain valid.
- This release has no database schema changes. PDF, XLSX, and DOCX remain
  default-off with their existing production-enablement requirements.

## v0.3.8 — 2026-10-22

Security update for PHP and FrankenPHP across the application and document
processors.

### Security

- Update PHP to 8.5.12 across development, application, image-parser, PDF,
  and DOCX images for CVE-2026-109618 and CVE-2026-109619. Pin matching
  FrankenPHP 1.13.2 builder and runtime images by immutable digest.
- Rebuild application and DOCX FrankenPHP binaries with Go 1.27.3, required
  by the new upstream Go 1.27 baseline and fixing CVE-2026-111943. Preserve
  upstream's newer security dependencies instead of downgrading them, with
  compiled-version checks for x/net 0.61.0, x/crypto 0.58.0, gRPC 1.84.0,
  and kin-openapi 0.151.0.
- Refresh the PDF and DOCX Alpine certificate-bundle pin to 20261020-r0
  after the previously pinned package was removed from Alpine 3.24.

### Upgrade from v0.3.7

- Update the application image for every application, artifact-host, worker,
  and scheduler role, plus each enabled PDF, XLSX, and DOCX processor. Pin
  the release image digests and verify SBOMs and provenance using the
  [production operations guide](docs/operations/production.md).
- Rebuild and redeploy the dedicated `image-parser` target from the `v0.3.8`
  source wherever it is used. The release workflow does not publish a
  standalone image-parser image.
- This release has no database schema changes.

## v0.3.7 — 2026-10-20

Security and maintenance update for HTML previews, production images, and MCP
clients, with refreshed dependencies and developer tooling.

### Security

- Hardened HTML preview rewriting for ambiguous `select`/`noframes`/`plaintext`
  markup that could leave a nested iframe active. The exact failing input is
  now covered by permanent Chromium, Firefox, and WebKit regressions.
  ([#198](https://github.com/Gadsotek/artifactflow/pull/198))
- Updated the application and DOCX processor FrankenPHP builds to
  kin-openapi 0.149.0, fixing the dependency findings that blocked Nightly
  image scans. Both builds verify the compiled module version.
  ([#196](https://github.com/Gadsotek/artifactflow/pull/196))

### Fixed

- Reject malformed workspace and scope option values when minting MCP tokens.
  Expanded protocol regressions cover the Laravel MCP 1.0.2 update.
  ([#192](https://github.com/Gadsotek/artifactflow/pull/192))

### Changed

- Updated the reviewed local MCP bridge to `mcp-remote` 0.15.1 and the Claude
  Desktop extension to 1.0.6, synchronizing integrity pins and verification
  fixtures. The static bearer-token path and Node.js 20.18.1 minimum remain.
  ([#195](https://github.com/Gadsotek/artifactflow/pull/195))
- Updated Laravel to 13.37.0, Mermaid to 12.2.0, and supporting PHP, frontend,
  browser-test, and CI dependencies.
- Added native filesystem containment and conformance tooling for supported
  Codex and Claude Code development sessions. See the
  [agent containment guide](scripts/agent-containment/README.md) for supported
  clients, required launch configuration, and explicit access grants.
  ([#196](https://github.com/Gadsotek/artifactflow/pull/196))

### Upgrade from v0.3.6

- Deploy the new application image to all application, artifact-host, worker,
  and scheduler roles. Update the DOCX processor image where DOCX is enabled.
  Pin image digests and verify SBOMs and provenance using the
  [production operations guide](docs/operations/production.md).
- Re-run `./scripts/connect-mcp.sh` to select the updated integrity-locked
  bridge. Administrators distributing the Desktop extension should build and
  install version 1.0.6; existing bundles do not update themselves. Existing
  personal MCP tokens remain valid.
- No database migrations or required server configuration changes. PDF, XLSX,
  and DOCX remain default-off with their existing containment requirements.

## v0.3.6 — 2026-10-13

Security and maintenance update for the application and DOCX processor,
with refreshed frontend dependencies and PHP development tools.

### Security

- Rebuild the application and DOCX processor FrankenPHP binaries with pinned
  Go 1.26.9 and golang.org/x/net 0.60.0 for the HTTP Range and HTTP/2 SETTINGS
  CPU-exhaustion and TLS ECH memory-exhaustion fixes (CVE-2026-78667,
  CVE-2026-78669, and CVE-2026-97031). Both builds verify the compiled
  toolchain and module versions, update the required x/crypto dependency to
  0.57.0, and retain the reviewed gRPC and kin-openapi patches.
  ([#184](https://github.com/Gadsotek/artifactflow/pull/184))

### Changed

- Updated CodeMirror language support to 6.13.1 and Laravel Echo to 2.6.1,
  with Vite 8.3.4, Playwright 1.64.0, and concurrently 10.0.6 for frontend
  builds and browser testing.
  ([#183](https://github.com/Gadsotek/artifactflow/pull/183))
- Updated the PHP development tools to Larastan 3.13.0, PHPStan 2.3.1,
  Rector 2.7.0, and Easy Coding Standard 13.3.3.
  ([#181](https://github.com/Gadsotek/artifactflow/pull/181))

### Fixed

- Synchronized the cookie-isolation browser test with the HTML editor's
  asynchronous language switch before filling the title, preventing a focus
  race that could leave the title empty. All cookie-isolation assertions
  remain in place across Chromium, Firefox, and WebKit.
  ([#183](https://github.com/Gadsotek/artifactflow/pull/183))

### Upgrade from v0.3.5

- Deploy the new application image to every application, artifact-host,
  worker, and scheduler role. Update the dedicated DOCX processor image on
  installations where DOCX is enabled so both FrankenPHP binaries receive
  the security fixes. Pin image digests and verify their SBOMs and provenance
  using the [production operations guide](docs/operations/production.md).
- No database migrations, required configuration changes, or MCP bridge and
  Desktop extension updates.

## v0.3.5 — 2026-10-08

Security and maintenance update for the application, MCP clients, and isolated
document processors.

### Security

- Updated the build-tool `shell-quote` override to 1.11.0 for
  [GHSA-pqg4-j6r4-53mv](https://github.com/advisories/GHSA-pqg4-j6r4-53mv),
  rejecting line terminators in arguments following shell comment tokens.
- Pinned Mermaid's KaTeX dependency to 0.18.2 for
  [GHSA-238p-pmpm-9mq7](https://github.com/advisories/GHSA-238p-pmpm-9mq7),
  preventing inherited prototype properties from enabling trusted rendering
  or altering renderer settings and macro lookup. The separate sanitization
  boundary and strict Mermaid configuration remain unchanged.
- Pinned Mermaid's DOMPurify dependency to 3.4.16 for
  [GHSA-p98j-92pf-mc4p](https://github.com/advisories/GHSA-p98j-92pf-mc4p),
  which fixes event handlers surviving on subtrees detached by sanitization
  hooks in `IN_PLACE` mode. ArtifactFlow's current Mermaid renderer does not
  configure that mode or node-removing hooks.
- Updated the MCP bridge's locked `proxy-addr` to 2.0.8 for the IPv4-mapped
  IPv6 trust-subnet spoofing advisory, with matching integrity pins and
  regression coverage. The Desktop extension advances to 1.0.5.
- Updated the transitive build-tool dependency `source-map-js` to 1.2.2 for
  the indexed source-map section-offset denial-of-service advisory.

### Changed

- Updated Laravel to 13.35.0, Tabulator to 6.6.1, Vite to 8.3.2, and the
  supporting editor and development dependencies.
- Updated Larastan to 3.12.3 and PHPStan to 2.3.0, aligning the regression
  suite with stricter type analysis while preserving its behavioral checks.
- Refreshed the DOCX processor's timezone-data pin to 2026e-r0 after Alpine
  removed the previously pinned 2026d-r0 package.
- Updated Mermaid to 12.1.0 and ESLint to 10.12.0, retaining the strict diagram
  rendering policy and reviewed security dependency overrides.
- Refreshed the PDF processor's build and runtime libseccomp pins to 2.6.1-r0
  after Alpine removed the previously pinned packages.

### Upgrade from v0.3.4

- Re-run `./scripts/connect-mcp.sh` to select the new integrity-locked bridge.
  Administrators distributing the Desktop extension should build and install
  version 1.0.5; existing bundles do not update themselves. Existing personal
  MCP tokens remain valid.
- No database migrations or required server configuration changes.

## v0.3.4 — 2026-09-30

### Security

- The reviewed MCP bridge now pins patched `undici` 7.30.0 for the WebSocket
  decompression denial-of-service advisory. The integrity lock and Desktop
  extension version advance with the dependency.

- Updated the transitive development-tool dependency `brace-expansion` to
  5.0.12 to address three denial-of-service advisories.

### Changed

- Updated the reviewed bridge from `mcp-remote` 0.14.2 to 0.14.3. The upstream
  fix preserves stored OAuth token expiry and issuer when a token is saved
  again. ArtifactFlow's static bearer-token path and Node.js 20.18.1 minimum
  are unchanged. The Claude Desktop extension version is now 1.0.4.

### Upgrade from v0.3.3

- Re-run `./scripts/connect-mcp.sh` on clients using the local bridge to select
  the new integrity-locked installation. Administrators distributing the Claude
  Desktop extension should build and install version 1.0.4; the bundle does not
  update itself. Existing personal MCP tokens remain valid.
- No database migrations or required server configuration changes.

## v0.3.3 — 2026-09-22

### Added

- An administrator-built Claude Desktop `.mcpb` extension that collects the
  ArtifactFlow URL and personal MCP token and runs the reviewed bridge using
  Claude's built-in Node.js. The package includes its locked dependencies,
  validates connection settings, suppresses private bridge diagnostics, and
  ships with launcher regressions and an extracted-archive authentication smoke.
  Includes ArtifactFlow logo variants, publisher/support metadata, a bundled
  privacy notice, and installation instructions.

### Fixed

- The app and artifact-host container health probes now send the configured
  host parsed from `APP_URL` instead of a loopback Host. In production,
  TrustHosts trusts only the `APP_URL` and `ARTIFACT_URL` hosts, so the previous
  `127.0.0.1` probe was rejected as a suspicious operation before `/up` (or the
  artifact-host `/login` check) could respond, leaving both containers
  perpetually unhealthy on an otherwise-working deployment. Local and CI stacks
  are unaffected, since trusted-host enforcement stays off outside production.

## v0.3.2 — 2026-09-22

### Changed

- Updated the reviewed local MCP bridge from mcp-remote 0.13.5 to 0.14.2,
  preserving the static bearer-header path and Node.js 20.18.1 minimum.
  Added an explicit maintenance command to synchronize reviewed integrity
  pins and regression fixtures together after each upstream review.

### Fixed

- Widened the PDF and DOCX processor health-probe timeouts so a cold engine
  fits under the socket read timeout and the outer HEALTHCHECK deadline. The
  DOCX health check now bounds its `soffice --version` operation to an explicit
  12s (matching the PDF engine window), so the stack stays engine 12s, probe
  14s, outer 15s. Constrained single-core hosts no longer report the PDF and
  DOCX processors as perpetually unhealthy.

## v0.3.1 — 2026-09-15

Restores DOCX processor image builds, rejects ambiguous HTML preview markup,
and updates the reviewed local MCP bridge and Resend mail dependency.

### Changed

- Upgraded the reviewed local MCP bridge from mcp-remote 0.9.0 to 0.13.5,
  aligning the connector, integrity verification, authenticated smoke test,
  and regression pins. The bridge keeps the legacy protocol mode and static
  bearer-header path. Node.js 20.18.1 or newer is still required; the
  ArtifactFlow MCP server contract remains 0.9.0.
  ([#144](https://github.com/Gadsotek/artifactflow/pull/144))
- Updated `resend/resend-php` from 1.14.0 to 1.15.0.
  ([#143](https://github.com/Gadsotek/artifactflow/pull/143))

### Fixed

- Fail closed when an HTML preview contains a style element inside a select.
  Browser and server parsing can disagree in this context and leave a nested
  iframe active. Such previews now receive the fixed HTTP 422 unavailable
  response; ordinary styles outside selects remain supported. The exact
  release-gate failure is retained in the permanent browser regression corpus.
- Restored DOCX processor builds with the exact Alpine timezone-data pin
  `2026d-r0`, replacing the unavailable `2026c-r0` package. This resolves the
  build failure in Nightly audit and CI.

### Upgrade from v0.3.0

- Move style elements outside select elements if an HTML artifact receives the
  preview-unavailable response. Stored artifact source remains unchanged.
- No new database migrations or required configuration changes.
- Re-run `./scripts/connect-mcp.sh` for local clients using the bundled bridge
  to select the reviewed 0.13.5 installation. Existing token expiry and scope
  still apply.
- PDF, XLSX, and DOCX remain default-off. Existing approved opt-ins retain
  their documented processor requirements; DOCX requires the independent PDF
  processor. Keep the separate app and artifact origins.
- Pin published image digests and verify their SBOMs and provenance before use.
  See [production operations](docs/operations/production.md)
  and the [release checklist](RELEASE-CHECKLIST.md).

## v0.3.0 — 2026-09-14

Navigation and usability release with all fixes merged since v0.2.1. It adds
private favorites, recently opened pages, keyboard quick navigation, and
configurable MCP token lifetimes; refreshes the application and public website;
and updates the reviewed Mermaid and local MCP bridge dependencies.

### Added

- Private favorites and recently opened pages, with Home sections for returning
  to work and Cmd/Ctrl+K quick navigation. Page access and workspace permissions
  filter results before they are shown or counted. ([#131](https://github.com/Gadsotek/artifactflow/pull/131))
- Administrator-configurable MCP token lifetimes for read-only and write-capable
  connections, from 1 to 365 days, enforced by the shared issuer for web and CLI
  callers. Defaults remain 365/90 days respectively; changing a limit does not
  extend, shorten, or revoke existing tokens. ([#131](https://github.com/Gadsotek/artifactflow/pull/131))

### Changed

- Refreshed workspace navigation, permission-filtered Library pagination,
  clearer page actions and sharing choices, labeled mobile and theme controls,
  content-first creation, editor draft recovery, and simpler history and AI
  connection setup. ([#131](https://github.com/Gadsotek/artifactflow/pull/131))
- Redesigned the public website and simplified the documentation into focused
  workflow, operations, and security guides. Website and README screenshots show
  the new navigation and real sample artifacts in a fictional Northstar Labs
  workspace. ([#126](https://github.com/Gadsotek/artifactflow/pull/126), [#131](https://github.com/Gadsotek/artifactflow/pull/131))
- Upgraded to the full Mermaid 12.0.0 renderer while explicitly retaining the
  Dagre/classic defaults and strict sanitization. Added compatibility coverage
  for seven diagram types in light and dark themes across Chromium, Firefox,
  and WebKit, and bundled the reviewed ELK license and source notices.
  ([#140](https://github.com/Gadsotek/artifactflow/pull/140))
- Upgraded the reviewed local MCP bridge to mcp-remote 0.9.0, aligning the
  connector, integrity checks, authenticated smoke test, and regression pins.
  The bridge still requires Node.js 20.18.1 or newer; the ArtifactFlow MCP server
  contract remains 0.9.0. ([#137](https://github.com/Gadsotek/artifactflow/pull/137), [#141](https://github.com/Gadsotek/artifactflow/pull/141))
- Updated frontend and PHP dependencies, including Laravel 13.31.0, Laravel
  Echo 2.5.0, Vite 8.3.0, Playwright 1.63.0, Larastan 3.12.0, and ECS 13.3.2.

### Security

- Updated gRPC-Go embedded in the application and DOCX processor FrankenPHP
  binaries from 1.83.1 to 1.83.2 for
  [CVE-2026-84445](https://github.com/grpc/grpc-go/security/advisories/GHSA-2v4p-qf9q-27wj).
  Both builds verify the patched version in the compiled binary.
  ([#128](https://github.com/Gadsotek/artifactflow/pull/128))
- Forced Mermaid's nested lodash-es copies to the reviewed 4.18.1 version and
  pinned ELK to 0.12.0 under a package-specific license approval. DOMPurify stays
  pinned to 3.4.13 and the general license allowlist remains unchanged.
  ([#140](https://github.com/Gadsotek/artifactflow/pull/140))

### Fixed

- Preserved readable page paths across paginated Library windows and serialized
  concurrent first visits to personal page state. Browser navigation tests wait
  for handlers and destination pages before interacting.
  ([#131](https://github.com/Gadsotek/artifactflow/pull/131))
- Browser reports no longer start a server that holds failed quality runs open
  and delays cleanup of isolated services and temporary databases.
- Full local quality runs build and scan production/processor images under
  temporary tags with a dedicated Buildx builder, then clean up only those
  resources after success, failure, or handled interruption.
- Fixed the publication guard's false rejection of explicitly unignored public
  documentation on older Git versions.

### Upgrade from v0.2.1

- Apply the two additive migrations with `make migrate`, or the documented
  production migration command, before serving the new application image. They
  create `personal_page_states` and add the two MCP lifetime settings; existing
  pages, versions, and tokens are retained. Review token limits under
  **Administration > Storage and limits > MCP token lifetimes**.
- Re-run `./scripts/connect-mcp.sh` for local clients using the bundled bridge
  to select the reviewed 0.9.0 installation. Existing token expiry and scope
  still apply.
- PDF, XLSX, and DOCX remain default-off. Existing approved opt-ins still require
  their documented processor containment and browser evidence; DOCX requires
  the independent PDF processor. Keep the separate app and artifact origins.
- Pin published image digests and verify their SBOMs and provenance before use.
  See [production operations](docs/operations/production.md) and the
  [release checklist](RELEASE-CHECKLIST.md).

## v0.2.1 — 2026-09-07

Release-pipeline correction and the first complete publication of the v0.2
feature set. The v0.2.0 workflow failed twice. Each attempt pushed only the
application, PDF-processor, and XLSX-processor `v0.2.0` image tags before the
DOCX publication failure; the second attempt moved those three tags to new
digests. Neither attempt produced SBOMs, provenance or SBOM attestations, a
GitHub Release, or any `:latest` update. Do not treat or rerun v0.2.0 as a
complete release; use v0.2.1.

### Fixed

- Separated the DOCX registry destination from Make's local
  `DOCX_PROCESSOR_IMAGE` variable. Tagged release builds now retain
  `artifactflow-docx-processor:production` through build, runtime tests,
  scanning, and SBOM generation, then tag, push, and attest it as
  `ghcr.io/gadsotek/artifactflow-docx-processor`. The release workflow contract
  prevents future workflow-level reuse of the Make variable. ([#122](https://github.com/Gadsotek/artifactflow/pull/122))

## v0.2.0 — 2026-09-07

Feature, security, and deployment release. It adds the completed default-off
XLSX and DOCX artifact slices, publishes their independently deployable
processor images alongside the application and PDF processor, and advances the
MCP server contract to `0.9.0`. The published configuration keeps PDF, XLSX,
and DOCX processing default-off. Operators may retain an already-approved PDF
opt-in; every enabled processor still requires its documented containment and
browser evidence gates.

### Added

- Added default-off Excel `.xlsx` artifacts with exact private originals, a
  strict isolated SheetJS CE projection service, independently validated typed
  manifests, searchable visible-cell text, and an application-owned read-only
  Tabulator viewer on the cookieless artifact origin.
- Added default-off Word `.docx` artifacts with exact private originals and a
  strict isolated LibreOffice conversion service. The exact PDF derivative must
  pass the separate PDFBox DOCX-preview profile and contain selectable,
  searchable text before it can be persisted or delivered.
- Integrated both office formats with create/replace, immutable versions,
  restore and in-place reprocessing, quota/retention/deletion/integrity
  accounting, current/history preview and authenticated original download,
  permission-aware search, external sharing, and dedicated MCP create/replace/
  read/search/revert behavior.
- Advanced the MCP contract to `0.9.0`; XLSX content reads now require an
  explicit visible worksheet plus canonical range of at most 1,000 cells and
  return a response-size-checked selection instead of an unbounded full
  manifest. Metadata-only workbook reads need no selector.

### Changed

- Production boot and `artifactflow:doctor` now require HTTPS for
  `IMAGE_PARSER_URL` whenever no Unix socket is configured. Existing production
  deployments that send parser traffic over network HTTP must configure HTTPS
  or the actual Unix-socket transport before upgrading; the local networkless
  socket topology is unchanged.

### Security

- Kept workbook and Word package bytes out of the browser and Laravel parser
  process; processor requests and responses are bounded, HMAC-authenticated,
  replay-resistant, and constrained to single-worker network-denied services.
- Added page/version/purpose/expiry/access-revision-bound office delivery URLs,
  strict artifact-host response policies, safe spreadsheet hyperlink handling,
  and fail-closed feature revalidation across web, external-share, and MCP
  delivery surfaces. Antivirus is deliberately not claimed; isolation remains
  the security boundary.
- Tightened DOCX admission to an exact PNG/JPEG/bounded-EMF media profile and
  explicit ZIP container, compression, Unix-file-type, content-type, and
  relationship-graph checks. EMF admission requires the registered or legacy
  Office media type plus a structurally bounded contiguous record stream and
  rejects driver/OpenGL escape records before LibreOffice. Added authenticated
  live processor health challenges and composite database ownership/kind
  constraints for both Office derivative types.
- Hardened XLSX and DOCX process supervision so timeouts, output-limit failures,
  and completed leaders terminate the complete detached descendant process
  group and close inherited pipes before another artifact can be admitted.
- Removed the PostgreSQL lock cycle between two-factor disablement and an
  in-flight MCP write. Settings and operator recovery now drain the active MCP
  execution lease, revoke its tokens, and update authentication state in one
  transaction; failures roll the complete change back.

### Operations

- Added installer planning, independent processor secrets, production boot and
  doctor validation, local/e2e Compose services, restricted artifact-host
  database grants, and public operator/architecture/lifecycle documentation for
  both formats. Make, CI, and tagged releases now build and runtime-test both
  Office processors, prove the DOCX-to-PDFBox searchable-preview chain, scan
  every image, and publish independent XLSX/DOCX digests with SBOM and
  provenance attestations. Final-release `:latest` tags move only after all
  immutable images, attestations, SBOMs, and the GitHub Release exist.
  Production remains default-off pending
  deployment-specific containment and cross-browser evidence.
- The interactive installer now asks about Word before standalone PDF. Selecting
  Word enables the required PDF chain and skips the redundant PDF question;
  declining Word leads to the independent PDF choice and then XLSX. It runs the
  doctor in every environment and requires signed live XLSX plus DOCX/PDF checks
  after local services reload. Isolated PHP/browser test wrappers use the committed
  interpolation guard and no longer read or scaffold the developer `.env`.
- Aligned the public roadmap, workflow, security, self-hosting, MCP, artifact-vault
  guide, and synchronized `llms.txt` copies with the implemented default-off
  Office model, including typed XLSX projection and independently validated
  DOCX PDF previews, instead of describing Word as future-only work.

### Fixed

- Kept DOCX conversion and health nonces claimed through the complete signed
  timestamp acceptance window. A request first accepted at the allowed
  future-skew boundary can no longer be replayed after the old receipt-based
  cache interval expires while the signed request remains timestamp-valid.
- Removed direct popup authority from typed XLSX preview frames. External targets
  now require a destination-visible, source/origin/shape-checked confirmation on
  the app origin before a no-opener/no-referrer tab can open. DOCX conversion
  copies now preserve external-link text while removing the relationships and
  wrappers, and the independent PDFBox profile rejects any emitted URI action.
- Rechecked XLSX and DOCX network containment on every authenticated processing
  request, tightened PDF/XLSX/DOCX Unix sockets to processor-group-only access,
  removed XLSX test fixtures from the service image, and replaced the DOCX
  development HTTP server/relay with a rootless, single-thread FrankenPHP
  runtime. Both FrankenPHP binaries now pin the scanner-fixed gRPC 1.83.1.
- Raised the still-bounded XLSX service task budget from 16 to 32 so its Node
  listener, single projection worker, and authenticated Docker health probe can
  overlap without exhausting runtime threads and timing out an upload. The
  production runtime gate now exercises that exact overlap.
- Closed a per-page storage-quota undercount during XLSX and DOCX in-place
  reprocessing. Positive derivative growth is now checked under row locks
  against the complete retained version graph; the retention-aware projection
  remains limited to operations that actually append and prune a version.
- Accepted ordinary XLSX ZIP data descriptors with exact CRC/size/boundary
  validation. After complete package validation, SheetJS receives a parser-only
  descriptor-free ZIP assembled from the exact validated compressed payloads;
  the retained workbook remains byte-exact. Unsupported same-workbook hyperlink
  destinations now omit only the link instead of rejecting an otherwise usable
  workbook. Unsafe external schemes still fail closed. Word package thumbnails
  now include common EMF/WMF
  variants behind the exact root thumbnail relationship and are stripped without
  native parsing before LibreOffice.
- Isolated the browser suite's cache and processor admission locks in its
  temporary database. E2E Office requests can no longer collide with a developer's
  simultaneously running local app through the checkout's shared file cache.
- Replaced narrow Office optional-part allowlists with bounded passive package
  profiles. XLSX now accepts standard tables, drawings, images, comments/VML,
  custom XML, thumbnails, pivots, connections, exact worksheet custom-property
  binaries, and similar internal Open XML parts while omitting them from the
  typed manifest. DOCX now accepts standard
  passive chart, diagram, drawing, modern-comment, and custom-XML parts; its
  conversion copy removes custom XML bindings/data, printer payloads, thumbnails,
  embedded fonts, and a settings-owned external attached-template relationship
  before being revalidated. Macros, ActiveX/OLE, embedded packages, all other
  unsafe external relationships, generic binary parts, attacker-defined
  relationship types, DTDs, and package escapes remain rejected.
- Added privacy-safe XLSX rejection diagnostics to processor logs. Responses
  retain the generic rejection contract, while operators receive only an opaque
  fixed-message hash without workbook names, cells, links, or package paths.
- Made DOCX embedded-file/OLE rejection actionable through one fixed allowlisted
  reason. The UI identifies that unsupported feature without exposing package
  paths, filenames, parser errors, or arbitrary processor-supplied details.
- Accepted Word documents containing bounded OOXML obfuscated embedded fonts
  without exposing LibreOffice to the untrusted font programs. The exact original
  remains private and byte-for-byte retained; the processor verifies the fixed
  font-table relationship and content type, strips all embedded-font parts and
  references from a conversion copy, revalidates it, and renders with fallback
  fonts. Wrong content types, external or misbound font relationships, excessive
  font counts, and direct native-font parsing remain rejected.
- Accepted the bounded EMF vector images emitted by real Word documents. The
  processor now verifies the EMF signature, header, declared byte and record
  counts, aligned record boundaries, object-handle ceiling, terminal EOF, image
  relationship, and exact `image/emf` or `image/x-emf` content type. Mislabeled,
  truncated, count-confused, driver-escape, WMF, and SVG inputs still fail
  closed, and the DOCX-to-PDFBox runtime gate covers an embedded EMF.
- Accepted modern Word's passive `stylesWithEffects` companion under its exact
  Microsoft relationship, target, and content type. The DOCX runtime gate now
  also creates a real LibreOffice `.docx` export and proves that preflight and
  PDF conversion accept it while misbound style relationships still fail.
- Fixed XLSX processor authentication for installer-generated `base64:`
  secrets. Laravel, the deployment doctor, processor startup, and the container
  healthcheck now use the same decoded HMAC key bytes; the production-image
  runtime gate proves a Base64-configured service accepts the decoded
  application-side challenge.
- Prevented the XLSX processor from advertising readiness before its cold
  SheetJS worker path is usable. Startup now runs one bounded child-process
  rejection self-test before binding the service socket, and container health
  start periods cover that fail-closed readiness check.
- Made storage recount and the admin workspace/page usage breakdown include
  XLSX manifest and DOCX PDF-preview derivatives. Recounting can no longer
  remove derivative bytes from the quota counter.
- Aligned historical XLSX preview sandbox permissions with the current and
  external-share viewers so reviewed safe hyperlinks remain usable without an
  opener or referrer, and added both Office ADRs to the public-doc allowlist.
- Fixed the standalone XLSX maximum-row stress fixture and added Office MCP
  regressions proving scope, token-ceiling, concurrency, and Base64 checks run
  before processor dispatch.
- Fixed unknown commit-outcome handling for create, update, restore, and Office
  reprocess operations. Failures after transaction callback completion now
  preserve the complete promoted original/derivative graph because PostgreSQL
  may already have committed it; genuine rollback orphans are removed later by
  the age-gated, reference-aware orphan reaper.
- Completed the XLSX viewer's dark theme across headers, rows, borders, hover
  and selection states, links, empty-sheet messaging, and the formula bar. The
  empty `No formula` state now uses a distinct neutral high-contrast style.

### Dependencies

- Updated Laravel Framework 13.26.1 → 13.30.1 and Resend PHP 1.10.0 →
  1.13.0.
- Updated Larastan 3.10.0 → 3.11.0, Rector 2.6.3 → 2.6.6, and Rector
  Laravel 2.5.0 → 2.6.2.
- Updated Mermaid 11.17.1 → 11.17.2, CodeMirror State 6.7.1 → 6.7.2, and
  Globals 17.11.0 → 17.12.0; added pinned Tabulator 6.5.2 for typed XLSX
  previews.
- Updated the reviewed MCP remote bridge from 0.2.1 → 0.8.3 and pinned its
  transitive `qs` dependency to 6.16.0.
- Rebuilt the application and DOCX FrankenPHP binaries with gRPC 1.83.1 and
  `golang.org/x/crypto` 0.55.0, and pinned the DOCX runtime to patched
  `util-linux` 2.42.3-r1.

## v0.1.0 — 2026-08-28

Feature, security, and deployment release. It makes the completed native-text
PDF slice available as an explicit production opt-in and advances the MCP
server contract to `0.7.0` with a typed application boundary, selective reads,
and a breaking alpha response-shape cleanup. Existing installs keep
`PDF_PROCESSOR_ENABLED=false` by default, and the local networkless Unix-socket
processor topology is unchanged.

### Added

- Added a dedicated non-root private-network PDF processor image for platforms
  that cannot mount the local Unix socket. Its PHP server and every PDFBox child
  inherit a self-installed seccomp filter that denies outbound connects,
  destination-bearing sends, SCTP/packet/netlink sockets, and io_uring; startup
  fails unless TCP, UDP, and SCTP denial self-tests return `EPERM`. Its health
  probe now fails when either the HTTP listener or the PDFBox engine is
  unavailable.
- Added a fail-closed per-engine seccomp boundary to both PDF processor
  topologies. It permits JVM threads while denying child-process creation, with
  a production-image regression proving timed-out native work cannot survive to
  inspect a later request's temporary PDF input.
- Restricted the private-network processor's engine-aware `/health` route to
  direct loopback peers and added a fresh domain-separated HMAC to both service
  health probes. Private-network requests, including traffic forwarded by a
  loopback TLS sidecar, cannot acquire the native engine lease without the
  processor secret.
- Tagged releases now publish, scan, attest, and attach an SBOM for
  `ghcr.io/gadsotek/artifactflow-pdf-processor` independently of the main app
  image so deployments can pin each immutable digest.

### Changed

- Refactored all MCP application tool inputs, success payloads, errors, and
  shared response shapes into immutable named DTOs with one explicit
  whitelist-based wire encoder. Laravel schema/request arrays and final JSON
  projections remain at the adapter edge; tool handlers no longer exchange
  anonymous response arrays or accept the generic argument bag.
- Advanced the MCP server contract from `0.6.0` to `0.7.0`. `read` now accepts
  optional `content` and `provenance` sections, including an empty metadata-only
  selection that skips unrequested storage, image, and provenance work after
  normal authorization. Full reads remain the default.
- **Breaking alpha MCP response change:** full-read provenance now defines each
  assertion once in a `producers` catalog and uses producer UID lists for page
  origin, direct version, and effective content-origin lineage. The legacy
  repeated producer fields are not emitted in parallel. Absent optional
  descriptions, change summaries, producer identities, MCP client fields, and
  external-reference values are now omitted instead of returned as empty
  untrusted-data envelopes; every present untrusted value keeps its full
  field-level envelope.
- Replaced the unconditional production PDF block with strict opt-in
  validation of the processor origin, optional Unix socket, dedicated HMAC
  secret distinct from the image-parser credential, and bounded timeouts.
  Artifact hosts may present enabled PDFs without processor credentials;
  worker and scheduler roles reject PDF enablement.
- Extended `artifactflow:doctor`, production image gates, and operator docs to
  verify both supported processor topologies while preserving the default-off
  backward-compatible behavior.
- Required HTTPS for production PDF processor traffic whenever no Unix socket
  is configured, preventing private PDF bytes and extracted text from crossing
  a network in plaintext.

### Security

- Preserved the same live token/page authorization, hierarchy non-disclosure,
  parser/format gates, optimistic concurrency, scanning, event, and audit
  boundaries across selective reads and typed payload construction.
  `update_description` deliberately retains both concurrency values: one binds
  text to the observed content version and one protects concurrent metadata
  changes.

### Fixed

- Made production boot and `artifactflow:doctor` reject PDF processor URL,
  socket, or credential configuration on every non-app runtime role, while
  removing the unused built-in URL so default-off roles start without an
  explicit empty override.
- Updated the application, isolated image-parser, and PDF processor OpenSSL
  packages to the Alpine revisions that fix CVE-2026-14456 and restored the
  production-image Trivy gate.

### Dependencies

- Updated the pinned `mcp-remote` bridge from 0.1.38 to 0.2.1 and synchronized
  its lockfile, reviewed integrity pin, runtime verification path, and
  connection/runtime guards.
- Updated Mermaid from 11.17.0 to 11.17.1 and synchronized the strict-renderer
  dependency assertion.
- Updated ESLint from 10.8.1 to 10.9.1.
- Updated `symplify/easy-coding-standard` from 13.2.18 to 13.2.19.

## v0.0.11 — 2026-08-25

Feature, security, and dependency maintenance release. It adds the default-off
searchable PDF artifact milestone, completes its isolated local processor and
installer path, and refreshes the PHP and frontend toolchains. PDF support is
still experimental and must remain disabled in production; existing
installations must run the new migrations before serving this release.

### Added

- Added a default-off searchable PDF application boundary: bounded synchronous
  PDFBox validation/text extraction, immutable original storage, permission-aware
  search, current/history native preview and forced download on the artifact
  origin, restore, standalone derived-fact reprocessing, full lifecycle and
  operator coverage, and permission-first MCP create/replace/read/search/revert.
  External PDF sharing is implemented behind the default-off PDF feature gate,
  reusing the existing revocable anonymous session capability and isolated
  native viewer. OCR, raster/HTML preview conversion, raw PDF MCP responses,
  and production enablement remain deliberately closed. (#83)

### Security

- Added purpose- and revision-bound PDF delivery capabilities, exact stored-byte
  hash/size verification, strict response headers, renamed-HTML/active-structure
  hostile fixtures, a fail-closed feature switch across app and artifact
  runtimes, and a cross-process native-engine lease that preserves the
  concurrency-one memory boundary during health probes. MCP checks exact
  authority before Base64 decoding/native work and returns only enveloped text
  plus safe facts; restore/reprocess verify retained original hashes before
  processing, and PDF diagnostics stay out of audit/event metadata. (#83)
- Hardened local image/PDF processor isolation, socket-path validation, health
  checks, bounded response handling, and secret provisioning. Published or
  encoded secrets are rejected instead of reused or overwritten, and runtime
  network-isolation checks pin the processors' no-network boundary. (#87)

### Changed

- Local `make up` starts the isolated PDF processor and Reverb while retaining
  their application-level feature gates. The guided local/test installer now
  offers a default-No experimental PDF choice, with `--pdf` for unattended
  installs; production installation continues to reject PDF enablement until
  its release gate is accepted. (#87)

### Fixed

- PDF validation failures now report a stable, format-specific rejection reason,
  preserve selected mode and metadata across create-form redirects, and clearly
  prompt for the file to be selected again. Reprocessing presents the same safe
  reason without exposing native parser diagnostics. (#92)
- Clarified that page-access autocomplete grants existing registered human
  coworkers access and does not invite or email external recipients. (#93)

### Dependencies

- Updated Laravel Framework 13.25.0 → 13.26.1, Mockery 1.6.13 → 1.6.15,
  and Rector 2.6.2 → 2.6.3. (#85, #88)
- Updated Resend PHP 1.9.0 → 1.10.0 and Easy Coding Standard 13.2.17 →
  13.2.18. (#90)
- Updated Mermaid 11.16.1 → 11.17.0 and Vite 8.2.1 → 8.2.2, and refreshed
  the pinned Mermaid security invariant for the reviewed release. (#91)

### Internal / Tooling

- Added a checked Codex filesystem-permission profile and aligned the AI guard
  harness with it so repository access restrictions are continuously verified.
  (#86)

## v0.0.10 — 2026-08-19

Dependency and CI maintenance release. It refreshes the PHP and frontend
toolchains and makes required CI and nightly audits faster and more observable.
There are no schema changes, product features, or new operator configuration
requirements.

### Dependencies

- Updated Laravel MCP 0.9.2 → 0.9.4, Resend PHP 1.7.0 → 1.9.0, and
  Google2FA 9.0.0 → 9.1.0. (#75, #79, #80, #81)
- Updated Rector 2.6.1 → 2.6.2 and Mockery 1.6.12 → 1.6.13. (#75, #81)
- Updated Globals 17.9.0 → 17.11.0, Laravel Vite Plugin 3.1.3 → 3.2.0,
  and Concurrently 10.0.4 → 10.0.5. (#76, #78, #82)

### Internal / Tooling

- Split browser coverage from PHP quality work so required CI can run those
  independent gates in parallel, while retaining the exact aggregate release
  gate and a single writer for the shared development-image cache. (#74, #77)
- Made nightly audits finish all runnable checks, retain per-task logs, and
  report their aggregate result instead of stopping at the first failure. (#74)
- Scheduled Composer and npm dependency updates ahead of the nightly audit and
  moved pinned Docker image updates to a non-auto-merging Renovate configuration
  that groups repeated Node pins in one pull request. (#74)
- Made line coverage fail explicitly when PCOV is unavailable instead of
  silently producing an invalid coverage run. (#74)

## v0.0.9 — 2026-08-15

Feature and security maintenance release. It adds three-level nested shared
workspaces and clears the nightly production-image audit findings.

### Added

- Added three-level nested shared workspaces with downward membership
  inheritance, opt-out boundaries and per-user exclusions, direct child
  memberships, serialized reparenting, exact-workspace Library/category/storage
  behavior, and exact selected-workspace MCP scopes. Authorization, preview
  revision, realtime revocation, and non-disclosure checks cover descendants and
  hierarchy changes. (#71)

### Security

- Rebuilt FrankenPHP with Go 1.26.6, clearing CVE-2026-39821 and
  CVE-2026-46600 from the production-image Trivy scan.

### Internal / Tooling

- Pinned the verified FrankenPHP builder digest and made the production build
  assert the expected patched Go toolchain before compiling the binary.

## v0.0.8 — 2026-08-13

Dependency maintenance release. It refreshes the production and development
image pins, updates the Laravel and frontend toolchains within their existing
major versions, and advances the release provenance action. There are no schema
changes or new operator configuration requirements.

### Dependencies

- Updated Laravel Framework 13.23.0 → 13.25.0, Laravel MCP 0.9.1 → 0.9.2, Laravel Reverb 1.11.0 → 1.11.1, and Rector 2.5.9 → 2.6.1. (#68)
- Updated CodeMirror HTML 6.4.11 → 6.4.12, CodeMirror Markdown 6.5.1 → 6.5.2, ESLint 10.8.0 → 10.8.1, and Vite 8.2.0 → 8.2.1. (#69)
- Refreshed the pinned PHP 8.5.9, Node 26 Alpine, and FrankenPHP v1 image digests. (#65, #66, #67)
- Updated `actions/attest-build-provenance` 4.1.1 → 4.2.2 for tagged-release provenance generation. (#64)

### Internal / Tooling

- Kept the Dockerfile and Compose Node pins synchronized after the image refresh. (#66)
- Updated the DCO validator to recognize Dependabot's isolated final sign-off after its metadata block, while retaining strict rejection of body-text lookalikes. (#66, #68)
- Removed storage-path type guards made redundant by the updated static-analysis types. (#68)

## v0.0.7 — 2026-08-10

Major alpha feature and security release. It adds normalized image artifacts,
external page sharing, version-level AI provenance, expanded MCP organization
and upload capabilities, richer catalog discovery with gated realtime updates,
and optional Turnstile protection, alongside substantial sandbox, identity,
rate-limiter, and deployment hardening.

### Security

- Closed eight adversarial resource- and boundary-control gaps: exhausted account-wide login budgets now apply before credential validation; anonymous share traffic has a selector-independent source ceiling and indexed, cursor-based database-counter retention; Markdown and artifact-preview parsing have deterministic complexity limits with fixed safe fallbacks; duplicate declarative-shadow attributes rewrite in linear time; one-time MCP tokens and 2FA bootstrap material are explicitly non-cacheable; and artifact-host PostgreSQL grants now isolate its limiter table from application login, 2FA, reset, MCP, and write counters. The production gate requires distinct database limiter table names regardless of connection aliases and fails closed for Redis, Memcached, and DynamoDB limiter aliases whose physical credential/namespace boundary cannot be proven from cache configuration.

### Added

- Added explicit MCP organization and binary-ingestion boundaries: `mcp:organize` powers revision-safe title/hierarchy/category/tag changes and standalone taxonomy creation, while `mcp:upload` combines with create/update for isolated, normalized PNG/JPEG image creation and replacement. MCP page creation now accepts a real parent, and image revert restores retained normalized bytes without re-encoding.
- Added alpha external page sharing through one-time or expiring bearer links, with fragment-only secret bootstrap, explicit one-time redemption, window-bound anonymous viewing, live page/policy revalidation, isolated Markdown/HTML/image presentation, authorized inventory and revocation, and the dedicated MCP `mcp:share` scope for owned editable pages in opted-in workspaces.
- Added optional 255-character change summaries to immutable page versions, shown in browser history and exposed to MCP as untrusted data. MCP create, update, and revert writes require a summary.
- Added version-level AI artifact provenance: immutable observed ingest facts, optional MCP-declared AI/human/software producers with exact or partial provider/model identity, bounded forward-compatible identity extensions, external origin references, restore lineage, authorized web/MCP inspection, write receipts, and provider/model search scopes. Declared claims remain explicitly self-reported and separate from unverified MCP-reported client metadata.
- Added optional, deployment-configured Cloudflare Turnstile on password login and both password-recovery forms. Supplying both keys renders action-bound challenges and enables fail-closed server verification; installations without keys retain the self-contained authentication path.
- Added versioned PNG/JPEG image and screenshot artifacts. Uploads are format/extension checked, bounded by byte/dimension/pixel limits, decoded and re-encoded without metadata or appended payloads, and previewed through a fixed scriptless document on the isolated artifact origin.
- Added MCP image content reads and an Editor-capped `update_description` tool with content-version plus metadata concurrency, scanning, search refresh, throttling, and token/session audit attribution. Image artifacts intentionally have no OCR; full-text discovery uses editable catalog metadata.
- Local stack setup and the guided local/test installer now provision a dedicated image-parser shared secret alongside the application and artifact-signing keys; production continues to require externally managed secrets before install.

### Changed

- Production upgrade: run the new migrations before serving traffic to create the indexed `rate_limit_cache*` and `artifact_rate_limit_cache*` tables; set `CACHE_LIMITER=database_limiter` and `ARTIFACT_CACHE_LIMITER=database_artifact_limiter` on every app, artifact-host, worker, and scheduler runtime; and give artifact-host its own `DB_USERNAME`/`DB_PASSWORD` PostgreSQL role with the reviewed `docs/operations/artifact-host-database-grants.sql` grants applied after migration. Keep the scheduler running so expired database counters are pruned nightly. The table names can be overridden with `DB_RATE_LIMIT_CACHE_TABLE`, `DB_RATE_LIMIT_CACHE_LOCK_TABLE`, `DB_ARTIFACT_RATE_LIMIT_CACHE_TABLE`, and `DB_ARTIFACT_RATE_LIMIT_CACHE_LOCK_TABLE`, but the application and artifact table names must remain distinct. `EXTERNAL_SHARE_PUBLIC_IP_RATE_LIMIT_PER_MINUTE` is also new and defaults to `60`.
- MCP discovery now tells AI clients to generate single-file, self-contained HTML artifacts with inline dependencies and no CDN or network-dependent behavior.
- Simplified the login screen by removing the operator-facing public-registration and rate-limiting note; the authentication controls remain documented and unchanged.

### Fixed

- Preserved every safe supplied MCP provenance field when exact model identity is incomplete, while continuing to reject prompt/reasoning, credential, authorization, URL, and blob/content payload classes. MCP writes now echo the stored provenance precision instead of making the agent infer whether a claim survived validation.
- Fixed local Reverb startup and the production-shaped origin probe after Reverb's restart signal moved to the database cache: normal Reverb now receives the app database credential, while the isolated origin probe uses a connection-free restart cache without weakening its dedicated production limiter configuration.
- Corrected the JPEG threat-model contract to describe the implemented bound: at most 256 pre-frame markers inside the 5 MiB upload envelope, with length-prefixed metadata skipped rather than an independent 1 MiB header cap.
- External-share inventory now coarsely refreshes `last_viewed_at` after successful viewer-content and preview-URL resolution, and redeemed one-time rows explicitly show when their window-lived view session is still open and revocable.
- External-share viewer throttling now preserves the route's uniform HTML unavailable surface and rate-limit headers, including preview-URL renewal. Transient viewer failures retain the per-window proof so a redeemed one-time link can recover on reload. Expiring-share windows now keep independent path-scoped view credentials, while view authorization stays locked through response materialization so concurrent revocation cannot serve stale content. Expiring shares cap retained viewer sessions and evict the oldest at the configured ceiling.
- The AI commit guard now distinguishes real DCO sign-off options from option arguments that merely contain a lowercase `s`.
- Stabilized the external-share authorization concurrency proof by isolating the forked worker on a dedicated database connection and keeping it alive until the parent transaction completes.
- Hardened provenance by blocking obvious credential patterns, keeping user-controlled producer identifiers out of event/audit metadata, bounding the denormalized search projection, resolving restore origins in constant database work, and labelling MCP `clientInfo` as caller-reported rather than observed identity.
- MCP create tools now identify an inaccessible target as `Workspace not found.` while retaining the opaque `not_found` response used to prevent workspace disclosure.
- MCP search retains its tolerant tag-filter contract: blank and duplicate strings are normalized away, arbitrary identifiers remain non-fatal, and no new search-specific item ceiling rejects previously accepted requests. Bounded string-list callers now apply their maximum to the effective normalized list.

### Security

- Administration entry now requires a live TOTP or single-use recovery code instead of the account password, with dedicated per-account minute/hour and per-IP limits. Two-factor enable, disable, recovery-code rotation, and revoking all trusted devices advance the authentication revision, rotate and exactly rebind the acting session, and reject stale requests under the user-row lock so concurrent credential mutation cannot resurrect a session or trusted device. Trusted-device issuance takes the same user-row lock and refuses a proof from an earlier authentication revision, making completed reset, recovery-code rotation, and revoke-all operations final against in-flight issuance. Single-device revocation also locks user then device, preserving the common credential lock order instead of deadlocking with reset or revoke-all.
- Claude and Codex MCP configuration install `mcp-remote@0.1.38` from a reviewed SHA-512 integrity lock into a lock-fingerprinted directory, enforce its Node engine floor, and launch its absolute entrypoint directly with Node.js so client working-directory behavior and `npx` resolution cannot break the connection. The authenticated direct-entrypoint path is verified nightly from an unrelated working directory, and lock upgrades cannot overwrite the last-known-good install before succeeding.
- Every artifact-origin response now receives a bare sandbox CSP at the edge, including static files, synthetic OPTIONS responses, maintenance responses, and Caddy-generated errors. Real 429/runtime-role fallback regressions and a cross-engine top-level-notice test lock the PHP/edge wiring while preserving the server-rendered return link without granting artifact documents top-navigation capability.
- Closed artifact-preview parser differentials for overlapping script comment endings, foreign-content `</p>`/`</br>` breakouts, and foreign elements ignored in `select`/`frameset` insertion modes. The expanded corpus also found and closed a Chromium/WebKit `select`/`noframes` raw-text divergence; all cases are mandatory guard-free regressions in Chromium, Firefox, and WebKit.
- Static refresh metas and resource hints now normalize decimal and hexadecimal numeric character references with the browser's missing-semicolon behavior before classification. This closes a confirmed WebKit TCP preconnect callback and all-engine artifact-frame self-navigation from entity-bypassed tags; the full-stack regression inspects the rewritten response and requires zero live collector hits. Mermaid directives cannot reopen HTML-label configuration, the image responder locally rejects media types other than PNG/JPEG, and the preview guard covers the safe Sanitizer API markup entry points without claiming that legacy-unforgeable `top` or `location` members were replaced.
- Added a bounded, seed-reproducible artifact-parser differential fuzzer to the required
  cross-engine browser corpus. It generates tokenizer/tree-builder mutations, runs the exact
  response rewriter without runtime DOM cleanup, and requires zero nested frames in Chromium,
  Firefox, and WebKit; CI rotates the reproducible corpus from the commit SHA.
- Closed the Firefox tree-builder differential found by that corpus: a `frameset` start ignored
  inside `select` could make the rewriter incorrectly enter `noframes` raw text and leave a later
  nested browsing context live.
- Closed a MathML `annotation-xml` to SVG tree-builder differential that could make the response rewriter treat SVG descendants as HTML integration points and miss a live nested browsing context.
- Provenance URLs and opaque external references are HTTPS/shape bounded, inherit page authorization, render as escaped `noopener noreferrer` links, and are excluded from logs, audit metadata, domain-event payloads, and full-text search.
- Bound Turnstile verification to distinct login, reset-link-request, and password-reset actions plus the configured application hostname; rejected partial/test/role-leaking production configuration; returned clear non-production guidance for partial key pairs and malformed enabled settings; scoped Cloudflare CSP access to those three GET forms; added secret-free bounded Siteverify diagnostics and real-widget browser regressions against all three Laravel auth pages using Cloudflare's public test site key; and kept the existing login and password-reset rate limits as the abuse backstop.
- Prevented workspace Editors who own a page from downgrading an existing page-Admin grant; changing or revoking Admin authority now consistently requires hard-delete authority.
- Closed artifact-preview tree-builder differentials where an ignored raw-text start tag, or a recognized `script`/`noframes` raw-text carrier containing a fake container close, could desynchronize the response rewriter inside an active HTML `select` or `frameset` and leave a later nested browsing context live. The tagged draft-preview regression pins the served inert templates and verifies zero UDP across Chromium, Firefox, and WebKit.
- Closed artifact-preview parser differentials where SVG/MathML `style`, SVG/MathML `plaintext`, SVG `script`, MathML `script`, and scripting-enabled HTML `noscript` content could hide a live nested browsing context from the response rewriter. Static declarative-shadow-root attributes are neutralized before parsing so open or closed shadow trees cannot hide a missed context from the residual DOM sweep. The real draft-preview regression pins the served templates and verifies zero UDP across Chromium, Firefox, and WebKit.
- Closed an artifact-preview script-data tokenizer differential where a `</script>` encountered in the double-escaped state could desynchronize the response rewriter and leave a later nested browsing context live. The scanner now follows data, escaped, double-escaped, and comment-end transitions before accepting the actual closing tag; carrier/depth regressions pin inert output and zero UDP across Chromium, Firefox, and WebKit.
- Closed a Firefox-only foreign-CDATA differential where an integration-point raw-text carrier could make the response rewriter skip a later nested browsing context. CDATA at HTML integration points now follows both Firefox's `]]>` boundary and the maintained Chromium/WebKit bogus-comment interpretation, while ordinary foreign CDATA remains verbatim; cross-engine regressions cover suffix, inline-child, and preservation cases.
- Clarified that the external-share `sessionStorage` proof denies independently opened same-cookie windows but is window-lifecycle friction, not recipient identity or DRM: an authorized recipient can deliberately clone client-held state just as they can copy rendered bytes.
- Closed an artifact-preview tokenizer differential where a slash inside an unquoted SVG/MathML attribute value could be mistaken for the tokenizer's self-closing flag and suppress nested-context neutralization. Resource hints and meta refresh elements are now neutralized synchronously across insertion, markup-parsing, attribute/accessor, attribute-node, and `relList` mutation sinks instead of waiting for the mutation observer; every inspected WebIDL string is coerced once and only that primitive reaches the native sink, preventing stateful-coercion bypasses. Artifact responses additionally opt out of DNS prefetching through a server-delivered header.
- Added a dedicated per-user rate limit for post-authentication 2FA disable and recovery-code regeneration attempts. Production Reverb secrets must now be distinct from application and artifact-signing keys, and every repository-published database credential fixture is rejected consistently by the boot gate and Deployment Doctor.
- Original image upload containers are discarded after normalization. SVG and malformed or mismatched image uploads are rejected, and current/historical raster previews use an empty iframe/CSP sandbox without script capability.
- Moved native PNG/JPEG decoding and EXIF handling out of the production application image into a non-root, read-only, resource-capped parser container on an internal-only network. Requests and normalized responses are nonce-bound and HMAC authenticated; the parser receives no app source, database credentials, artifact storage, public port, or outbound route.
- Bounded application-side JPEG header inspection by marker count and header bytes, rejected restart markers before scan data, and constrained each 512 MiB parser container to one normalization process so hostile marker floods or concurrent maximum-pixel decodes cannot exhaust application/parser CPU and memory.
- Reduced and hard-capped new image uploads at 16 Mi pixels while retaining the 40 Mi-pixel historical read envelope. Added a shared non-blocking parser admission slot, exact-pixel per-user and installation-wide work budgets, retryable 429/503 backpressure, production configuration checks, and a parser startup refusal for prefork worker counts above one.
- Added parser-side PNG chunk, CRC, and bounded-IDAT validation before GD. The zlib stream must terminate at exactly the scanline bytes implied by IHDR, including Adam7 passes, so tiny declared dimensions cannot hide gigabytes of trailing decompression work behind a one-pixel budget charge.
- Strip PNG text/profile metadata (`zTXt`, `iTXt`, and `iCCP`) before native decoding so high-ratio payloads cannot bypass pixel admission or OOM-kill the parser.
- Image page and history rendering now checks binary availability without reading complete raster bodies on the app origin, and authenticated or external scriptless previews no longer enter HTML renewal or re-download paths.
- Made parser-secret isolation fail closed for every non-app production runtime role, removed unused WebP support from the parser image, and changed its health endpoint to exercise a real one-pixel PNG decode/re-encode. Deprecated no-op GD destruction calls were replaced with reference release.

## v0.0.6 — 2026-07-25

Security maintenance release. It clears the nightly dependency and production-image audit findings without adding product features.

### Security

- Updated DOMPurify to 3.4.12 and `brace-expansion` to 5.0.8 to clear the npm audit findings. (#36)
- Rebuilt the production FrankenPHP binary with `kin-openapi` v0.144.0 and pinned an embedded-module verification check, clearing GHSA-r277-6w6q-xmqw from the Trivy image scan. (#36)

### Internal / Tooling

- Made DCO trailer parsing independent of the current checkout layout so Docker-backed validation also works from linked worktrees. (#36)

## v0.0.5 — 2026-07-23

Security and tooling release. It closes a declarative-shadow-DOM sandbox escape in the artifact preview, re-enables cross-engine end-to-end coverage on the artifact-security corpus, and refreshes dependencies.

### Security

- Disabled the declarative-shadow-DOM parser entry points (`Document.parseHTMLUnsafe`, `Element.prototype.setHTMLUnsafe`, `ShadowRoot.prototype.setHTMLUnsafe`) in the artifact-preview guard instead of sanitizing their input. Input sanitization could not reach a nested browsing context hidden inside a declarative shadow root, which the parser materialized into a live, script-executing frame — a bypass of the nested-context defense confirmed by an empirical Chromium harness and now covered by draft-preview and saved-artifact end-to-end tests. (#23)

### Internal / Tooling

- Re-enabled cross-engine end-to-end coverage: the full Playwright suite runs on Chromium and the `@artifact-security` corpus additionally on Firefox and WebKit, guarded by an atomic run lock over the shared services and a configuration check that pins the cross-engine title list and forbids `networkidle`. (#30)
- Exempted Dependabot from the DCO sign-off gate so automated dependency pull requests satisfy the required checks. (#28)

### Dependencies

- Bumped `laravel/framework`, `laravel/reverb`, `resend/resend-php`, `tailwindcss`, and related minor and patch dependencies, and refreshed the FrankenPHP/PHP base image digest. (#25, #26, #27)

## v0.0.4 — 2026-07-22

Security release. It binds browser sessions to the user authentication revision, closes the remaining old-password login race, makes the MCP transport fully session-free, clears the grpc-go HIGH finding from the production image, adopts laravel/mcp v0.9.1 with the upstreamed malformed-parameter fix, and prompts users to review surviving MCP tokens after a password reset.

### Security

- Bound authenticated browser sessions to the user authentication revision, closing the verified race where an old-password login could finish concurrently with a completed password reset. Sessions created before this release are logged out once on upgrade. (#21)
- Prompted users once after their first successful post-reset login to review any active MCP tokens that deliberately survived the password reset. (#21)
- Made every Laravel MCP HTTP route session-free and applied the pre-authenticated source-IP limiter to the package-generated compatibility methods as well as POST requests. (#21)
- Rebuilt the production FrankenPHP binary with grpc-go v1.82.1, clearing GHSA-hrxh-6v49-42gf from the nightly image audit while upstream still resolves the vulnerable dependency. (#21)

### Fixed

- Returned the retryable JSON-RPC installation-readiness response for every MCP transport method, including package-generated GET and DELETE compatibility routes. (#21)
- Required the artifact read ceiling to cover both Markdown and HTML write ceilings at validation, application, production-startup, diagnostic, and database boundaries. (#21)
- Advanced page metadata revisions when member removal reassigns ownership, so an already-open metadata form receives a conflict instead of overwriting the chosen replacement owner. (#21)

### Changed

- Upgraded laravel/mcp to v0.9.1, which ships our upstreamed malformed JSON-RPC parameter fix, and removed the local server-side shim it replaces. List-shaped tool arguments are now rejected at the protocol layer (-32602) instead of reaching tool-level validation. (#21)

## v0.0.3 — 2026-07-21

Security and correctness release. It completes the official Laravel MCP migration, closes the remaining authentication and concurrent-mutation races found by adversarial review, repairs rich-Markdown serialization, and hardens installation, backup, restore, and release operations.

### Security

- Replaced the hand-written MCP JSON-RPC transport with the official `laravel/mcp` package while preserving app-origin routing, installation readiness, scoped bearer tokens, the Editor authority ceiling, throttling, untrusted-data envelopes, and audit attribution. (#16)
- Serialized password reset and invitation workflows, invalidated stale 2FA login challenges after password changes, and made invitation delivery transactional without exposing invitation bearer data. (#16)
- Revalidated the locked user and authentication revision during MCP token issuance, closing the race where a token could otherwise be issued from stale password/TOTP verification state. Existing MCP tokens deliberately survive an ordinary password reset; operators can revoke them separately after a suspected compromise. (#17)
- Closed additional artifact-preview HTML tokenizer differentials while preserving the two-origin, opaque sandbox boundary. (#16)
- Tightened the fail-closed production gate and read-only doctor checks for database TLS root certificates, deliverable mail configuration, runtime role state, bootstrap credentials, and migration readiness. (#17)
- Added one-shot password-file inputs for administrative console commands so credentials need not appear in process arguments or shell history. (#17)

### Fixed

- Fixed rich-Markdown list and inline-format serialization that could absorb subsequent list items and code blocks into bold text. (#16)
- Made page metadata updates revision-aware under row lock, including workspace moves, so stale forms return `409` instead of overwriting newer ownership or metadata. (#17)
- Enforced hard-delete title confirmation under the page lock and mapped concurrent user-email uniqueness conflicts to the documented domain error. (#17)
- Made MCP token revocation report only the process that performed the actual state transition during concurrent revocations. (#17)
- Removed a fail-open installation-readiness memoization path in long-running workers. (#17)

### Changed

- Extended MCP client connection setup to discover and explicitly select among Claude Desktop, Claude Code, Codex homes, and Codex profiles without storing bearer tokens in repository configuration. (#16)
- Backup manifests now include a format version and SHA-256 hashes for both payloads. Restore verifies integrity before changing service state, requires application roles to be quiescent, and offers an explicit legacy-manifest upgrade path. (#17)
- Workspace names and MCP token names reject non-storable control characters at the validation boundary. (#17)

### Internal / Tooling

- Tag-driven releases now depend on the complete CI workflow before publishing images or GitHub Releases. (#17)
- Granted the reusable release CI gate its required read-only pull-request scope so tag workflows pass GitHub's startup validation.
- Expanded deterministic concurrency, deployment-gate, backup/restore, editor, sandbox-parser, and operational regression coverage. (#16, #17)
- Stabilized the saved-preview recovery E2E test by synchronizing on parent-observed iframe loads and the renewal response instead of racing the artifact's self-navigating document.

### Dependencies

- Added `laravel/mcp` 0.9.x and updated the locked Guzzle/PSR-7 and `shell-quote` versions to resolve published advisories. (#16)

## v0.0.2 — 2026-07-19

Security-hardening release. No new end-user features; it tightens the untrusted-artifact isolation boundary, closes several artifact-preview parser differentials, hardens mass assignment and rate limiting, and patches the base image.

### Security

- Artifact preview blocks nested browsing contexts and WebRTC egress: static `iframe`/`frame`/`fencedframe`/`portal` tags are neutralized server-side, and the early guard removes fresh `srcdoc`/`about:blank` child realms that bypass parent-realm API patches. A real UDP STUN listener regression-tests that no packet escapes. (#6)
- Hardened that nested-context neutralization against HTML parser differentials, including a neutralized iframe's inert `template` wrapper being closed from its raw-text interior. (#10)
- Closed comment- and declaration-parser differentials in the artifact-preview hardener. (#11)
- Require the artifact storage root to live outside the public web root; the production boot gate now fails closed otherwise. (#12)
- Rate limiting now requires a persistent cache store in production (boot gate), and workspace invitation tokens are stored hashed. (#13)
- Archiving a page increments `preview_access_revision`, so outstanding signed preview URLs are invalidated immediately on archive instead of waiting out the TTL.
- Locked down mass assignment on credential, authority, immutable-content, and installation-settings models (`McpAccessToken`, `TrustedDevice`, `PageVersion`, `InstallationSettings`) with `$guarded = ['*']`.
- Disabled legacy `document.execCommand('insertHTML')` inside artifact previews so it cannot create a nested browsing context during the MutationObserver microtask window; the advisory scanner and browser attack corpus now pin the rule.
- Production rate limiting now requires a shared database, Redis, Memcached, or DynamoDB counter backend; node-local file caches are rejected so limits cannot multiply across app replicas.

### Fixed

- Content saves keep succeeding when the after-commit realtime broadcast fails. (#8)
- Fresh and partially migrated deployments now return a secured, session-free setup-required response instead of exposing a missing-database-table exception; `/up` stays available during installation. The same manifest-aware gate covers MCP before token authentication and returns a retryable JSON-RPC 503 until migrations are current.

### Changed

- The saved-artifact preview-ready recovery signal is now a per-load nonce handshake (the parent posts a nonce; the opaque-origin document echoes it back), so a stale or pre-sent signal can't suppress URL recovery.
- A password login now opens a visible three-minute window to start and finish first-time 2FA enrollment without immediately re-entering the same password; expiry returns to password confirmation and invalidates the pending QR/secret so restarting generates a fresh one.
- The 2FA login challenge now presents recovery-code entry as an explicit alternate mode, hidden until requested; invalid authenticator and recovery values are excluded from flashed session input.
- Search ranking/match SQL moved to static `literal-string` constants; behavior is unchanged and user input stays parameterized.
- Threat model clarified: the full set of transitions that invalidate signed URLs, both embedding-iframe surfaces (current and historical version), and the ready-signal handshake.
- Operations guidance now distinguishes ordinary network APIs from the accepted self-navigation residual and requires upstream log redaction for invitation/reset bearer URLs.

### Internal / Tooling

- Broadened the best-effort AI agent guard hooks and documented the repository-shipped hooks. (#4, #7)
- Added architecture and infrastructure contract tests (mass-assignment, raw-SQL tripwire, workspace-scoped foreign keys, AI-harness drift, DCO validation) plus Semgrep rules, an explicit positive/negative Semgrep fixture corpus, and a Rector dry-run (`composer rector`).

### Dependencies

- Bumped the FrankenPHP production base image, clearing Go CVE-2026-39822 (`os.Root` symlink traversal); c-ares held at ≥ 1.34.8-r0 for CVE-2026-33630. (#2)
- Bumped vite 8.1.4 → 8.1.5 (#3) and nunomaduro/collision (#1).

## v0.0.1 — Alpha (2026-07)

First public release.

- Markdown/wiki pages with a rich editor over portable Markdown source, inline Mermaid diagrams (strict security mode, no external calls), and authorization-aware `[[Page Name]]` wiki links.
- Single-file HTML artifact pages (paste or upload) rendered only from an isolated, cookieless artifact origin behind sandboxed iframes and short-lived HMAC-signed URLs; pre-save draft preview uses an authenticated, short-lived HMAC capability bound to the exact content before rendering in the same opaque no-network sandbox.
- Immutable page versioning with restore, archive/unarchive, and Admin-only hard delete.
- Weighted PostgreSQL full-text search across metadata, tags, and extracted content.
- Personal and shared workspaces with Reader/Editor/Admin roles and per-page access overrides.
- Installation-wide human coworker autocomplete for workspace membership and page access. Human names, emails, and UIDs are intentionally discoverable to authenticated coworkers but never confer authority; service accounts stay out of human pickers and every mutation remains server-authorized. Explicit page Reader and Editor grants do not require workspace membership; page Admin grants do.
- MCP server (app origin only) with scoped, expiring bearer tokens hard-capped to Editor authority.
- TOTP two-factor auth with recovery codes and trusted devices; step-up confirmation on sensitive actions.
- Advisory content scanning with secret blocking on save; durable domain events and an append-only audit trail.
- Docker-based self-hosting with a local Compose quickstart, a multi-role production image, guided install wizard, config doctor, backup/restore tooling, and a fail-closed production boot gate.
- The per-page version limit (`PAGE_MAX_PAGE_VERSIONS`) is a **retention cap**, not a hard wall: appending a new version past the cap prunes the oldest whole version(s) instead of rejecting the edit, so a heavily-edited page can never become uneditable. Retained version content stays immutable; each pruned version is recorded as its own `page.version.pruned` domain event + audit entry, its bytes are released from the workspace storage counter, and its blob is deleted after commit. A post-commit deletion failure can leave an orphan blob; operators can inspect and remove those with the manual `artifactflow:prune-orphan-artifacts` command, while automatic orphan garbage collection remains deferred. Applies to editor, MCP, restore, and revert appends.
- Docker Compose mirrors the published host ports (`APP_PORT`, `ARTIFACT_HOST_PORT`) into the containers, and `artifactflow:doctor` warns when a host port and the URL that embeds it (`APP_URL`, `ARTIFACT_URL`) were not changed together. Local-only usability check; skipped in production and never a boot-gate failure.
