# ArtifactFlow

**A home for everything you build with AI.**

ArtifactFlow is an open-source, self-hosted artifact library that works across AI providers.
Keep single-file HTML tools, Markdown guides, diagrams and images together. Search
inside your documents, run tools in your browser and decide who can read or edit each page.

Build a sprint planner with Claude and save it in ArtifactFlow. Next week, ask Codex
to add a slider for planned leave. Your team opens the updated planner at the same
link without an AI subscription. The source and version history stay on your server.

[Try the example](https://artifactflow.app/) · [Connect an AI client](docs/operations/mcp.md) · [Self-host](https://artifactflow.app/self-hosting/) · [Releases](https://github.com/Gadsotek/artifactflow/releases)

![Sprint capacity planner running inside ArtifactFlow with sample data](site/assets/app-artifact-live.jpg)

## Try it locally

You'll need Docker with Compose v2 and GNU `make`.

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

## What you can save

| Format | How it works |
| --- | --- |
| Single-file HTML | Run AI-generated calculators, reports and dashboards in an isolated preview. Include scripts, styles and assets in the file. |
| Markdown | Write guides with wiki links and Mermaid diagrams. |
| PNG and JPEG | Keep re-encoded pixels. The original file and metadata are discarded. |
| [PDF](docs/architecture/pdf-artifacts.md), [XLSX](docs/architecture/xlsx-artifacts.md) and [DOCX](docs/architecture/docx-artifacts.md) | Optional, default-off processors extract searchable text or cells. DOCX requires PDF. Run `make build-assets` before enabling XLSX. |

Viewing a PDF or a DOCX preview is download-equivalent. XLSX shows a read-only grid
without recalculating formulas. See the [format contracts](docs/architecture/README.md).

## Change AI tools mid-project

Paste or upload a file, or connect an [MCP client](docs/operations/mcp.md).
Grant access by workspace and operation. An authorized client can read the latest
HTML or Markdown source and save a new version. ArtifactFlow rejects stale edits.
You can compare source and restore versions within your retention limits.

Your AI tool generates the file. ArtifactFlow needs no AI API key and does
not import chats or run a provider's backend. A client you authorize receives
the content it reads.

## Share a page

Teammates can search and open pages in their browser without Git. Workspace roles
and page permissions control access. Audit entries show who changed what and when.

External sharing is **disabled by default**. When enabled, an authorized user
can share one page. The link follows updates unless pinned to a retained version.
Choose an expiring link for multiple sessions or a one-time link for one successful
redemption with no time limit. The established session can continue while authorized.
Both are revocable. Anyone with the link may use it, and revocation cannot recall
delivered content. [Sharing details](docs/architecture/external-sharing.md)

<details>
<summary>More screenshots from the fictional Northstar Labs workspace</summary>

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

Operators manage updates, backups and security. Pin a release or verified image digest.
Check the [production guide](docs/operations/production.md), including the `__Host-`
cookie requirements, and the [release checklist](RELEASE-CHECKLIST.md).
ArtifactFlow has not had an independent security audit. [Report a vulnerability](SECURITY.md).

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
