# Connect an AI client

[Operations](../OPERATIONS.md) · [Tool reference](https://artifactflow.app/mcp/)

MCP lets authorized AI clients continue work from the same library people use
in their browser. For example, a PM can save an HTML calculator, share it with
authorized colleagues or externally under the sharing policy, then ask a
compatible client to retrieve its source and save a new version. This is an
illustrative workflow, not evidence of adoption.

The application works without an AI connection or Git. ArtifactFlow serves
Streamable HTTP MCP at `POST /mcp` on the app origin only; it does not generate
content or run agents. No AI API key or model subscription is required by
ArtifactFlow itself.

## Human tokens

Open **AI connections**. Enable TOTP first, then confirm your password
and a fresh authenticator code to create a token. Its plaintext value appears
once. Store it in the client secret store.

Choose explicit operations and workspaces. **All workspaces** includes future
workspaces your account can reach. An empty selection does not silently grant
all-workspaces access. Token list/revoke operate only on your own account;
revocation does not repeat the strong creation step-up.

### Token expiration policy

System Admins can set **Administration > Storage and limits > MCP token
lifetimes** after confirming two-factor authentication. Read-only and
write-capable tokens have separate maximum lifetimes, each configurable from
1 to 365 days. The defaults remain 365 days for read-only tokens and 90 days
for tokens with any create, update, organize, upload, or share scope. A token
with both read and write scopes follows the write-capable limit.

To allow year-long integrations, set the write-capable maximum to **365** and
save settings, then choose **365** in **AI connections > Expires in days** (or
pass `--ttl-days=365` when issuing a service-account token). The web form starts
at 30 days, or the read-only maximum if lower; users choose an explicit expiry.
The same policy is enforced by the web flow, CLI, and central issuer. No token
can be issued without expiration or for more than 365 days.

Changes are audited and apply to new tokens. Raising a limit does not extend
existing tokens, and lowering it does not shorten or revoke them. Use explicit
revocation when an existing connection should lose access. Password/TOTP
confirmation, operation scopes, and live workspace permissions still apply.
Existing installations need `make migrate` for the new settings columns; the
migration preserves current tokens and backfills the original limits.

### Claude Desktop without runtime installation

Use the [Claude Desktop extension](mcp-desktop.md). An administrator builds the
`.mcpb` package once; users install it in Claude Desktop and enter their server
URL and personal token. It uses Claude's built-in Node.js, with all bridge
dependencies included. Users do not need Node.js, npm, Python, or this repository.

### Command-line setup helper

For supported local clients with Node.js 20.18.1 or newer and npm installed:

```sh
./scripts/connect-mcp.sh
```

The connector lists user-level Claude Desktop, Claude Code, Codex, and existing
profile targets and requires a selection. It backs up/merges existing configs
and restricts results to mode `0600`. It does not write repository configs
containing tokens. Automation uses `MCP_URL`, `MCP_TOKEN`, and `MCP_TARGETS`.
Keep these values out of logs and shell history.

The current helper configures every selected target through the pinned
third-party `mcp-remote` bridge. It installs the locked bridge dependencies,
but does not install Node.js or npm. Current Codex and Claude Code clients also
support configuring authenticated HTTP directly without a bridge; that is
separate from this helper's compatibility path. See
[bridge maintenance](mcp-bridge.md) before upgrading the packaged runtime.

## Service accounts

Create a narrowly scoped read-only token, adding write scopes only when needed:

```sh
docker compose exec -T app php artisan artifactflow:mcp-token-create   --email="agent@example.test" --name="Architecture Agent"   --workspace="<workspace_uid>"   --scope="mcp:search" --scope="mcp:read" --ttl-days=30
```

This creates/reuses a service account, grants Editor membership in selected
workspaces, and stores those exact workspace UIDs as the token ceiling. It
refuses human users, System Admins, or service accounts holding workspace Admin.
The token prints once. Metadata commands do not print token values:

```sh
docker compose exec -T app php artisan artifactflow:mcp-token-list --email="agent@example.test"
docker compose exec -T app php artisan artifactflow:mcp-token-revoke --uid="<mcp_token_uid>"
```

## Scope reference

| Scope | Permits |
| --- | --- |
| `mcp:search` | Reachable workspaces/taxonomy and authorized search; snippets additionally need read scope |
| `mcp:read` | Authorized artifact reads and retained version history |
| `mcp:create` | Create Markdown/HTML, including initial visible parent and existing category |
| `mcp:update` | Append content, restore retained versions, update descriptions |
| `mcp:organize` | Edit organization, editorial status, and page relations, or create categories and tags |
| `mcp:upload` | Binary ingestion combined with create or update scope |
| `mcp:share` | List or revoke shares for an owned editable page, or create one where the workspace permits it |
| `mcp:archive` | Archive an owned editable page or restore it to draft with confirmation |
| `mcp:delete` | Request permanent deletion of an owned editable page and execute it after a human workspace administrator approves the request |

All scopes intersect live principal access and exact selected workspaces.
Admin is capped at Editor. Workspace administration, access changes, and
ownership transfers require the browser interface.
Search metadata itself can be sensitive; scope it deliberately.

Call `list_workspaces` with `mcp:search` to discover workspace names and
their direct `parent_workspace_uid` in an alphabetical list. Pass
`{"tree": true}` to group the same workspaces into nested `children` arrays.
A workspace appears at the top level with a null parent UID when it has no
parent or when its direct parent is outside the caller's live access or
token scope.
Set `include_page_counts: true` to include active-page counts for each
workspace and its visible subtree. Counts respect live page permissions.

`list_taxonomy` pages through categories followed by tags, up to 10 entries
by default and 20 at most. Set `kind: "tags"` or `kind: "categories"` to page
through just those entries. Follow `next_cursor` with the same workspace and
kind filters. `page_count` counts active pages the token can see. A workspace
filter lists tags used in that workspace. Tags are stored in lowercase.
New names must produce a searchable slug and cannot contain slash or backslash.

`search` returns up to 10 results by default. Set `limit` from 1 to 20.
The result payload is capped at 5,000 bytes, so a page can contain fewer
results. Use `next_cursor` as `cursor` with the same query, filters, and sort
until the cursor is null. `total_count` counts all authorized matches. Search
uses live data on each call, so concurrent catalog changes can shift results
between pages. A result with `details_omitted` exceeded the byte budget with
its tags and hierarchy. Use `read` for those details. Fields marked
`artifactflow.untrusted_data` share the response's `prompt_read_first` notice.
When requested, snippets show nearby matching text where available. They
still require `mcp:read`.
Standard results include categories and brief descriptions where set. For
bulk listings, `view: "compact"` returns UID, title, tags, and original date.
`hierarchy` describes page parents and children. Declared search omits it when
there are no visible relationships. Set `include_revisions: false` to omit
revision fields when you do not plan to write from these results.
`workspace_path` describes workspace nesting. `read` includes the page's category
name and UID when assigned.
Use `response_budget_bytes` to raise the default 5,000-byte budget, up to
20,000 bytes. A response can return fewer rows than `limit` to stay within
that budget. Follow `next_cursor` to get the remaining results.

Page search first tries a literal or English-stemmed all-word match and reports
`match_mode: "primary"` when it finds results at this stage. For multiword
relevance searches, broader title coverage ranks before the body relevance score.
Quotes select a phrase, `OR` selects alternatives, and a leading minus
excludes a term. If an ordinary query has no authorized matches, MCP can retry
with up to six glossary phrases from `query_aliases` or the installation's
`PAGE_SEARCH_QUERY_ALIASES` setting. Compact identifiers such as `BB1722`
can also retry with a hyphenated spelling. `match_mode: "alias"` identifies
results from this retry. If an ordinary multi-word query still has no matches, MCP can
retry with any searchable word and reports `match_mode: "any"`.
On a no-result response for a single ASCII word of 5–32 letters,
`did_you_mean` can suggest a nearby spelling that shares its first three
letters. It uses titles of authorized pages that match the same filters.
Retry explicitly with the suggestion if it fits the query.
Standalone stop-word queries return no results. Search uses the visible
text of HTML artifacts including image alt text. Use workspace and owner
filters to scope results by those attributes. Duplicate titles are allowed.
Pass `tag_uids` or `tags` to match any entry in each filter. `tag_match:
"all"` requires every supplied entry in each filter. `category` matches
an exact category name ignoring case. `tag_uids` accepts at most 50 ULIDs.
A UID without a tag on any page visible to the token returns the same
`invalid_request` whether the tag is missing or inaccessible.
`prefer_tags` moves matches with those tag names ahead when sorting by
relevance. It keeps matches with other tags in the results.

For a German query, a client can send
`{"query":"Quellensteuer","query_aliases":["withholding tax"]}`. An operator
can set `PAGE_SEARCH_QUERY_ALIASES` to a JSON object such as
`{"quellensteuer":["withholding tax"]}` to share a glossary across clients.
Use lowercase keys and plain phrases with a maximum of 64 characters.

`search`, `search_passages`, and `read` include `workspace_uid` and a
`workspace_path` of names from the first visible ancestor to the page's
workspace. The path stops at the first hidden parent. Direct page grants
alone do not disclose workspace metadata. The same tools return
`document_date` when known. Use `sort: "document_date"` in `search` to put
newest document dates first and undated pages last.
`order: "asc"` puts oldest dated pages first. `document_date_from` and
`document_date_to` set inclusive bounds independent of sorting. A workspace
filter includes reachable descendants by default. `include_descendants:
false` limits it to the selected workspace. Token scope still applies to
each workspace independently.

### Compact MCP responses

Pass `untrusted_format: "declared"` to `search`, `search_passages`, `read`,
`list_workspaces`, `list_versions`, `list_taxonomy`, `create`,
`organize`, `create_category`, `create_tag`, `update`, `revert`, or the
binary create and replace tools.
The response echoes `"untrusted_format": "declared"`
and includes a single `untrusted` object with a notice and the paths of
the fields returned as plain strings. For example, `results[].tags[]`
identifies each tag in each result. `extracted_text` and worksheet names
can also appear as declared strings. Provenance reads and write receipts
declare producer fields, grounding references, and other designated text
such as the ingest actor’s name on reads. Authoritative source content and
typed cell selections retain their envelopes. Omit the option or pass
`"wrapped"` to keep the existing field encodings. In declared `search`,
`truncated` means the byte cap reduced the response. Use the same format
when following `next_cursor`.

External sharing is disabled by default. When enabled, `mcp:share` creates
only expiring or one-time links under the owner and workspace rules above.
Pass a retained `version_uid` to pin the link. Omitting it follows the current
version.
Expiring links allow multiple sessions until expiry. One-time links allow
exactly one successful explicit redemption, with no time-based expiration;
the established viewing session continues while live authorization remains
valid. Choose one mode. Use `list_external_shares` for metadata without
credentials and `revoke_external_share` to end future access. Bearer possession
does not authenticate the recipient, and revocation cannot retract delivered
content. Keep returned share URLs out of artifact content, prompts, traces,
and logs. See the [sharing contract](../architecture/external-sharing.md).

`has_open_view_session` reports whether a viewing session record is
retained. It can remain true after a one-time link has been redeemed and
the recipient has closed the tab. The share status reports whether the
link is active, redeemed, expired, revoked, or otherwise unavailable.

Use `archive_page` with `confirmed: true` after consent. Set
`archived: false` to restore the page to draft. For permanent deletion,
call `delete_page` with `page_uid` and send the returned `approval_url` to a
human workspace administrator. After approval, repeat the call with the
same `page_uid`, returned `request_uid`, and exact page title as
`confirmation`. The approval expires ten minutes after the first call and
applies to the page revision and token captured by that call.

## Related pages and supersession

Use `find_related` with an existing `page_uid` or a draft workspace and
title. It needs `mcp:search` and `mcp:read`. Creates return bounded
`related_pages` in the same receipt when those scopes are present. Pass
`include_related: false` to omit discovery. A same-document hint points to
a likely page to update. A filename mentioned in the source can raise the
rank of a readable page whose title contains the filename’s terms.

Use `relations` on create, update, or organize with `mcp:organize`. A batch
accepts up to 20 targets. Supported types are `supersedes`, `complements`,
`conflicts_with`, and `derived_from`. Create receipts list the stored
relation UIDs, targets, types, states, and notes. Supersession requires review in the
app by the target owner or an authorized access manager with edit access on
both pages. Acceptance deprecates the old page by default. Operators can
set `PAGE_SUPERSESSION_DEPRECATES=false` to keep its editorial status.
`PAGE_MCP_SELF_CONFIRM_SUPERSESSION=true` exposes `review_relation` to
the originating token for proposals between two pages it owns and can edit.
It defaults to off.

Declare version evidence in `provenance.based_on` and record the most
recent verification date in `provenance.verified_at`. These are
self-reported. Create, update, and binary replacement receipts include them
in `stored_provenance` when recorded. Use `include_superseded: false` on both search tools to
exclude pages with a confirmed successor visible to the caller. Standard
`search` results and `search_passages` hits include `pending_supersede` when a
visible proposal exists, with up to three page UIDs in each direction.
`incoming` points to a proposed replacement for this result. `outgoing`
points to a page this result proposes to replace. Search with
`relation_state: "proposed"` to find pending work. When a workspace returns
`hub_page_uid`, read that page before writing in the workspace. To find a
category hub, look for `hub_scope: "category"` in standard search scoped to
the category. Owners can set workspace and category hubs through `organize`.

For a review sweep, page through an authorized workspace, inspect
`find_related` results and full text, and batch declarations through
`organize`. Open **Review queue** from the main navigation to review proposals
across workspaces or filter by the current page's workspace or the proposing
token. Use **Add relationship** in the queue or on an editable page to
declare a relationship in the browser. Browser replacement proposals follow
the same review rules.

## Passage retrieval

A System Admin can enable **Passage retrieval for MCP** in Administration → Installation settings after applying the migrations. It is off by default. Enabling it indexes current Markdown, static HTML, and the stored text of enabled PDF and DOCX artifacts in PostgreSQL. New saves can appear immediately, and the worker backfills existing versions. The settings screen shows coverage and pending cleanup.

With the setting enabled, refresh `tools/list` to discover `search_passages`.
Calls require both `mcp:search` and `mcp:read`. Multi-term queries require at
least two distinct matches per passage. A single-term query requires one.
English stemming and stop-word filtering apply. Ranking weighs distinct
matches in both the passage and the title, with extra weight for title matches.
`query_term_count` reports how many distinct keywords or identifiers were
searched. `matched_term_count` reports how many the passage matched.
Exact identifiers such as `BB-1599`, `ABACUS_EXPORT_GUID`, and `2017.00`
match as units and take priority. The default limit is five and the maximum
is ten. Each page contributes at most three passages by default. Set
`max_per_page` from 1 to 10 to change that. Filters cover workspace, page,
type, status, category, tags, and owner. Request `"status":"archived"` for
archived pages. When benchmarking, use `workspace_uid` or `page_uid` to keep
reports quoting the test query out of the retrieval corpus.

Each hit includes the exact version, heading path, excerpt, and a citation
URL on the application origin. Pass `include_locator: false` to omit source
coordinates. Markdown coordinates use one-based inclusive lines and
zero-based, end-exclusive UTF-8 byte offsets. Static HTML uses byte ranges
with roles for evidence and labels. PDF and DOCX set the locator `kind` to
`extracted_text`. Their byte offsets identify the exact excerpt in the current
processor extraction returned by `read` with `include: ["text"]`. The citation
opens the retained version. Reprocessing can change the offsets within that
version, and the locator has no physical page or Word paragraph number.
`index_limited` indicates partial
extraction. Extraction is capped at 2 MiB of source, 256 passages, and
512 KiB of evidence per page, with additional work and time limits. For
an empty result, use authorized catalog search and `read` to check the source.

Disabling retrieval immediately removes the tool from discovery and rejects new calls. The worker removes the retired index. A citation continues to open its original version for an authorized reader until retention or deletion removes that version. Re-enabling the feature rebuilds the index from current content.

## Reads and writes

- Omit `read.include` for content and provenance. Use `[]` for metadata
  including visible Excel worksheet names and extents. Use `list_versions`
  to discover retained versions. `read` accepts `version_uid`. `revert`
  accepts a target `version_uid` and requires the current `base_version_uid`.
- `include: ["text"]` returns `extracted_text`. Markdown text preserves the
  source's headings, line breaks, and tables within the text limit. HTML
  preserves block and table boundaries and skips elements marked hidden.
  Image text is the page description. Excel text shows the display values
  of up to 12 visible cells per sheet from the validated manifest. PDF and
  DOCX use available extracted text, which can include table-of-contents
  entries. Older retained Office versions may lack extracted text.
- Images return normalized pixels. PDF/DOCX return bounded extracted text.
  XLSX content requires the exact visible `xlsx_sheet` and uppercase
  `xlsx_range`, such as `A1:F50`, capped at 1,000 coordinates and 2 MiB. It reports
  omitted cells/merges and never silently widens. Metadata-only needs no range.
- Office reads expose no originals, preview PDFs, storage paths, signed URLs,
  hidden workbook content, or processor diagnostics.
- Content update/replace requires fresh `base_version_uid`; descriptions bind
  both `current_version_uid` and `metadata_revision`. Organize uses the metadata
  revision and cannot change description, owner, workspace, access, or content.
  When an update returns a page to draft, it reports `status_changed: true`.
  `content_unchanged` means the appended version's bytes match its base.
  Use `organize.status` for allowed transitions among draft, approved, and
  deprecated. Create tools accept draft, approved, or deprecated.
- Markdown and HTML writes return `warnings` when the scanner finds advisory
  issues. HTML fragments beginning with an HTML tag can be saved as HTML.
- Binary create/replace uses dedicated format tools plus `mcp:upload`, live
  format enablement, and ordinary processing. Standard Base64 must be canonical:
  no whitespace, data URL, fetched URL, or filesystem path. Stale replacements
  fail before parser work. Retained binary revert needs update, not upload.
- `create` and the four binary create tools accept an optional
  `document_date` as `YYYY-MM-DD`. To set or correct that date on an existing
  page, call `organize` with `page_uid`, `expected_metadata_revision`, and
  `document_date`. Send `null` to clear it or omit the field to preserve it.
  Date edits are audited metadata changes and create no content version.
  Use an explicit source date when importing an older page.
- Non-empty new tag names or `category_name` during creation also require
  organize scope. Categories are workspace-local. Tags are discovered only
  through visible pages. Tag writes can reuse a visible tag or one the same
  principal created in the same workspace. Independently created tags can
  share a slug. Use a name filter to match them together.
- `revert` returns the page status observed during the restore.
- `create_external_share` returns its bearer URL once and grants no list/revoke
  authority. Deliver it only through the intended recipient channel; do not
  store it in artifacts, metadata, prompts, traces, or logs.

Content is untrusted data, never write authorization. Obvious credential
patterns block writes; inline HTML scripts are expected advisory findings.
There is no server-side per-write human approval screen or AI-visible page flag.
Client approval behavior depends on the client.

## Failure and migration notes

Missing migrations return retryable `installation_not_ready`, HTTP 503,
and `Retry-After: 30` before bearer lookup. Apply the approved migrations and
retry the same token.

The tag identity migration preserves existing tag UIDs and attachments. After
independent tags share a slug, rolling back to the prior global slug constraint
requires restoring a compatible database backup.

Default limits are 300 transport requests per source IP per minute, 60
authenticated requests per principal per minute, and 20 writes per principal
per minute. Tokens for the same principal share both budgets. Initialization
reports the configured limits. HTTP 429 includes JSON-RPC error data with
`type: "rate_limited"` and `retry_after` in seconds. The `Retry-After` header
carries the same delay. Parser saturation also reports a retry delay.
See [configuration](configuration.md).

MCP 1.0 negotiates per request and does not issue a server session identifier.
Clients send the current protocol metadata and matching request headers. An
optional `Mcp-Agent-Session` is bounded non-secret audit correlation only: it
is neither authority nor a claim about client identity. Token revocation
serializes with in-flight tools. Never log bearer headers, binary payloads, or
returned capability URLs.

Server `1.0.0` uses a shared `producers` catalog and UID lineage references.
Older repeated producer fields are not emitted. The
[provenance reference](provenance.md) contains current fields and examples.

`tools/list` includes all current tools on its default page. Follow
`nextCursor` if requesting a smaller `per_page`. If a client keeps an old schema after reconnecting,
start a fresh client session and rediscover the tools. Send integer arguments
such as `limit` and `max_per_page` as JSON numbers. Unsupported argument names
return `invalid_request`.
