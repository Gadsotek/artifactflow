# Frequently asked questions

## What does ArtifactFlow store?

Markdown with Mermaid, self-contained HTML, normalized PNG/JPEG, and default-off
PDF, XLSX, and DOCX. PDF uses native text, XLSX uses a typed visible-cell manifest,
and DOCX uses an independently validated PDF derivative. No OCR or formula
recalculation. Document formats need isolated processors; DOCX also needs PDF.

## Can I start with one AI tool and continue with another?

Yes. Create the work in your AI tool of choice, then paste or upload a supported
file. An authorized MCP client can read supported content and save a new version.
The page link, access settings, and version history stay in ArtifactFlow.
The app requires no AI API key or model subscription. Chat history stays with
the tool that created it. [See the workflow](https://artifactflow.app/workflow/).

## How do teams and AI share the work?

Pages live in personal/shared workspaces with Reader, Editor, or Admin access
and page overrides. Shared workspaces may have three levels with downward
membership inheritance. Search and navigation filter by live access.

MCP tokens have operation and exact workspace scopes, capped at Editor.
They can search/read, create/update, upload supported files, organize metadata,
and create narrow owned-page shares with the required scopes. MCP cannot
administer workspaces or bypass permissions.

## Is version history unlimited?

No. Content changes append versions; configured retention prunes the oldest.
The default cap is 200. Restore appends a new version. Metadata has its own
revision and is not restored as a historical snapshot. Source diffs exist;
a visual diff UI and simultaneous editing do not.

## Can I share with someone without an account?

Yes, after administrator enablement and with permission to share the page.
External sharing is disabled by default. Expiring links allow multiple viewing
sessions during their validity period; expiry blocks new access and subsequent
loads. One-time links allow exactly one successful explicit redemption, not one
page view, with no time-based expiry. The established viewer session continues
while authorization remains valid. The two modes cannot be combined.

Both modes present one page and support manual revocation. A link follows
updates by default. You can pin a retained version in the browser or through
MCP. If retention removes that version, the link stops working.
Viewers have access only to the shared page. A bearer
link does not authenticate its recipient. Revocation blocks future loads.
Delivered content can be kept by the recipient. PDF/DOCX-PDF viewing is
download-equivalent. Original Office files are never shared.

## Can I run production with the bundled Compose file?

The bundled stack is local-only. Production needs separate HTTPS app/artifact
hostnames, verified database TLS, private shared storage, restricted database
roles, separate limiter stores, mail, and independent secrets. The artifact
host must receive no app cookies. Cookies ignore ports.

Follow [production operations](https://github.com/Gadsotek/artifactflow/blob/main/docs/operations/production.md).
Production currently supports dedicated database rate-limit stores only;
ordinary application cache options have a different contract.

## Is the sandbox a perfect network seal?

No. Origin isolation, an opaque iframe, and header CSP protect app authority.
Server rewriting and an early guard close maintained nested-frame/API cases.
HTML self-navigation can send embedded or user-entered data externally, and
WebRTC blocking is browser-dependent. Never enter secrets into an artifact.

## Does MCP solve prompt injection?

No. Content is marked as untrusted, but an AI can still follow it. The server
checks every operation's scope, authority, revisions, and budgets. Human
approval behavior belongs to the client. Use the smallest useful token scope.

## Has it been audited?

The project has internal AI-assisted adversarial review and automated checks.
The full browser suite runs on Chromium; artifact-security tests also run on
Firefox/WebKit. Released Safari/iOS has a separate manual pass. There has been
no independent third-party security audit.

## What license applies?

[AGPL-3.0-or-later](https://github.com/Gadsotek/artifactflow/blob/main/LICENSE),
with a [commercial option](https://github.com/Gadsotek/artifactflow/blob/main/COMMERCIAL.md).
Contributions require DCO sign-off and the one-time CLA. See
[Contributing](https://github.com/Gadsotek/artifactflow/blob/main/CONTRIBUTING.md).
