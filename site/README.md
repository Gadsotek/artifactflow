# ArtifactFlow website

Static site for ArtifactFlow, an open-source, self-hosted workspace for AI-generated
tools and documents. The homepage, README and social card share the headline
“A home for everything you build with AI.” Lead with finding a saved tool or
document by words inside it, even when the title and original chat are forgotten.
Use named tools in examples that show how people can switch clients and keep
their source, permissions and history. The feature overview links to rollback,
external sharing and page relationships. A restore appends a content version.
Connecting two pages keeps their histories separate. Replacement needs review.
Generation and provider-specific runtimes stay outside ArtifactFlow.

The site ships separately from the application. Each route is an `index.html`.
The shared styles live in `assets/site.css`. The homepage and workflow add
`assets/home.css` and `assets/workflow.css` respectively. All pages load the
local theme control before rendering. Only the homepage and MCP reference load
`assets/site.js`. Keep content readable without JavaScript and serve all runtime
assets locally.

The homepage search examples pair fixed phrases with sample passages. The
phrases appear only in the body. Native radio buttons select examples
without sending queries or connecting to an installation. The public site
does not search private artifacts.

The workflow page depicts an authorized MCP client finding a saved planner and
guide from a teammate’s question about sprint capacity. The example is static.

The homepage planner is a fixed first-party example. Its two sample revisions
illustrate how planned leave affects capacity. Only the local script handles the
controls. Keep the static calculation readable without JavaScript. Never embed
uploaded HTML or connect the example to an AI service or an installation.

Follow the [external sharing contract](../docs/architecture/external-sharing.md).
Sharing is off by default. Browser links follow changes. An authorized MCP
client can also pin a retained revision when creating a link.
Choose either expiring or one-time access. One-time allows one successful
redemption with no time limit. Its established session continues while authorized.
Both modes are revocable. Possession does not verify identity, and revocation
cannot retract delivered content. PDF, XLSX and DOCX require explicit enablement.

Canonical routes:

- `/`
- `/workflow/`
- `/security/`
- `/mcp/`
- `/self-hosting/`
- `/engineering-harness/`
- `/roadmap/`
- `/guides/ai-artifact-vault/`
- `/guides/safe-ai-generated-html/`
- `/guides/ai-artifact-storage/`

`robots.txt`, `sitemap.xml`, and `llms.txt` describe only this public marketing
origin. The authenticated application keeps its separate, intentionally
non-indexable `public/robots.txt` policy. `assets/` holds shared marks, the social
card, and responsive AVIF/JPEG screenshot variants (also used by the repository
README, so keep this directory tracked).

## Refresh product screenshots

Product screenshots use the fictional **Northstar Labs** team: Alex Morgan,
Jamie Chen, and Sam Rivera. The sample workspaces include Engineering, nested
Runbooks, Product design, and Operations. Pages show favorites, recent history,
versioned Markdown with Mermaid, and a working HTML sprint-capacity planner.
No real account, token, or production content is needed.

Capture through the isolated browser-test wrapper:

```sh
make build-assets
capture_run=$(date +%Y%m%d-%H%M%S)
E2E_MARKETING_CAPTURE=automatic \
E2E_GREP='marketing screenshots show' \
PLAYWRIGHT_OUTPUT_DIR="storage/framework/testing/marketing-results-$capture_run" \
PLAYWRIGHT_HTML_OUTPUT_DIR="storage/framework/testing/marketing-report-$capture_run" \
PLAYWRIGHT_HTML_OPEN=never make e2e
```

The fixture refuses to seed outside the uniquely named E2E database on `db-test`.
The wrapper drops that database and stops the dedicated services on exit.
Screenshots are written to `storage/framework/testing/marketing-capture/` at
1600 × 1000. Review them before replacing the published JPEG/AVIF assets; update
every responsive variant together so the site never mixes old and new UI.
The current set includes Home (`app-dashboard`), Library (`app-library`),
quick page search (`app-quick-navigation`), the interactive HTML planner
(`app-artifact-live`), and the Markdown incident guide (`app-markdown`). Each
has JPEG and AVIF versions at widths of 800, 1200, and 1600 pixels; the full-size
JPEG uses the base filename without a width suffix.
The capture also renders `artifactflow-social.png` at 1200 × 630 using the Library
and the project mark. The homepage and repository README show the working planner
and link to screenshots of the Library, Markdown guide, quick search and Home.

For a supervised capture with the provided in-app browser, use
`E2E_MARKETING_CAPTURE=manual E2E_GREP='prepare isolated marketing demo'` with the
same wrapper. It writes temporary demo login details to the ignored capture
directory and keeps the isolated services alive for up to 14 minutes. Create the
`storage/framework/testing/marketing-capture/complete` marker after capturing;
remove only that marker before the next session. This prepares a demo environment
and does not replace the automated browser/security checks.

`Staticfile` is an intentional zero-byte marker consumed by staticfile
buildpacks (Cloud Foundry / Heroku-style) so this directory can be deployed
as-is as a static site. It is not used by the application.
