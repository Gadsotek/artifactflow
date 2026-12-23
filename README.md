# ArtifactFlow

**A home for everything you build with AI.**

ArtifactFlow is an open-source, self-hosted library for AI-generated tools
and documents. It works across AI providers.

*Where did I put that one-pager I made last month?*

**Full-text search** finds *Launch brief* by the words `pilot stores` inside it,
even if you’ve forgotten the title.

- **Switch AI tools.** Save a single-file HTML planner from Claude. Ask Codex to update it through MCP.
- **Connect pages.** Link a tool to its guide or propose a replacement.
- **Roll back.** Restore retained content as a new version at the same link.
- **Share externally.** When enabled, send an expiring or one-time link to one page.

[Examples](https://artifactflow.app/#search) · [Features](https://artifactflow.app/roadmap/#now) · [MCP](docs/operations/mcp.md) · [Self-host](https://artifactflow.app/self-hosting/) · [Releases](https://github.com/Gadsotek/artifactflow/releases)

![Sprint capacity planner running inside ArtifactFlow with sample data](site/assets/app-artifact-live.jpg)

## Try it locally

Requires Docker Compose v2 and GNU `make`.

```sh
git clone https://github.com/Gadsotek/artifactflow
cd artifactflow
make up
make shell
php artisan artifactflow:install
```

Choose **local**, create the first System Admin and exit the shell. If configuration
changed, rerun `make up`, then `make doctor`. [Sign in locally](http://localhost:18080/login).

The bundled Compose stack is for local use only. Existing installations use
`make migrate`. See [operations](docs/OPERATIONS.md) for upgrades and backups.

## What you can save and search

Search indexes current content and respects permissions. Each content edit
adds a version. Compare HTML or Markdown source within your retention limits.

| Format | What you can find |
| --- | --- |
| Single-file HTML | Search static text and labels. Run self-contained tools in an isolated preview. |
| Markdown | Search inside one-pagers, reports and guides with wiki links and Mermaid diagrams. |
| PNG and JPEG | Search titles, tags and descriptions. No OCR. Only re-encoded pixels are kept. |
| [PDF](docs/architecture/pdf-artifacts.md), [XLSX](docs/architecture/xlsx-artifacts.md) and [DOCX](docs/architecture/docx-artifacts.md) | Optional, default-off processors extract searchable text or cells. DOCX requires PDF. Run `make build-assets` before enabling XLSX. |

Viewing a PDF or a DOCX preview is download-equivalent. XLSX shows a read-only grid
without recalculating formulas. See the [format contracts](docs/architecture/README.md).

## Work across AI clients

> Find the “annual discount” calculator. Check it against the current pricing
> guide before saving any changes.

An [MCP client](https://artifactflow.app/mcp/#example) can search, read source,
check related pages, organize and update work. You grant access by workspace
and action. ArtifactFlow rejects stale edits. Clients receive what they read.

Link complementary pages, flag conflicts or propose replacements for review.
If you mark a one-pager as derived from a guide, an AI client can tell
when the guide changes.

Paste or upload without an AI key. Chats and provider backends stay outside ArtifactFlow.

## Share a page

Teammates use their browser without Git or an AI subscription. Workspace roles
and page permissions control access. Audit history records changes.

External sharing is **disabled by default**. Once enabled, authorized users can
share one page. Browser links follow updates. MCP can pin a retained version.
Choose an expiring link for multiple sessions or a one-time link for one successful
redemption with no time limit. The established session can continue while authorized.
Both are revocable. Anyone with the link may use it, and revocation cannot recall
delivered content. [Sharing details](docs/architecture/external-sharing.md)

<details>
<summary>Sample workspace screenshots</summary>

![Workspace home](site/assets/app-dashboard.jpg)

![Library with nested workspaces](site/assets/app-library.jpg)

![Quick page search](site/assets/app-quick-navigation.jpg)

![Markdown guide with a Mermaid diagram](site/assets/app-markdown.jpg)

</details>

## Production and security

Production requires **two separate HTTPS origins**. Untrusted HTML runs on a
cookieless artifact host with a sandbox, restrictive CSP and short-lived signed
preview URLs. Scanning is advisory. A sandboxed HTML artifact can still navigate itself
and send data externally. WebRTC blocking is browser-dependent.

Pin a release or verified image digest. See the [production guide](docs/operations/production.md)
for `__Host-` cookies, updates and backups, and the [release checklist](RELEASE-CHECKLIST.md).
ArtifactFlow has not had an independent security audit. [Report a vulnerability](SECURITY.md).

For one Linux VM, see the [Podman reference deployment](https://github.com/Gadsotek/artifactflow-podman).

## Documentation

- [Artifact workflow](docs/ARTIFACT-LIFECYCLE.md): versions, metadata and retention.
- [Architecture](docs/ARCHITECTURE.md), [system map](docs/architecture/overview.svg) and [preview flows](docs/architecture/workflows.svg)
- [Threat model](THREAT-MODEL.md) and [Claude Desktop setup](docs/operations/mcp-desktop.md)
- [Roadmap](ROADMAP.md) and [changelog](CHANGELOG.md)

## Contributing

Read [CONTRIBUTING.md](CONTRIBUTING.md) and [AGENTS.md](AGENTS.md). Use only
`make test` and `make e2e` for their respective isolated suites. `make quality-full`
includes `make type-coverage` (100% types) and `make coverage` (95% PCOV line floor).
See [agent containment](scripts/agent-containment/README.md) for Codex and Claude Code.

## License

[AGPL-3.0-or-later](LICENSE), with a separate [commercial license](COMMERCIAL.md).
Set `APP_SOURCE_URL` to your corresponding source URL when operating a modified
network deployment under the AGPL. See [third-party notices](THIRD_PARTY_NOTICES.md).
Contributions require DCO sign-off and the one-time [CLA](CLA.md).

Copyright (C) 2026 Gadsotek.
