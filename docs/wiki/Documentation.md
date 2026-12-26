# Documentation

The main repository is the source of truth. These pages are short entry points.

## Finding and continuing your work

Home brings together recently opened pages, favorites, and workspace activity.
The workspace overview puts search above your personal page lists. Use the
workspace panel's filter to find a workspace; indentation shows its parent levels.
Use **Recently opened** for your last 100 page visits or **Favorites** for up to
200 saved references. These lists are private, reflect current page names, and
grant no additional access. Clearing recent history keeps favorites. Archived
pages leave recents and quick search; accessible archived favorites stay labeled.
If inaccessible favorites fill the limit, adding another favorite releases those
unavailable references. Visits and favorites do not create content versions or
change the page's shared activity or update time.

Open **Search or jump to** with its button or Cmd/Ctrl+K. Type part of a title,
choose all accessible workspaces or one exact workspace, and use the arrow keys
and Enter to open a result. Escape closes search. Search is limited to authorized
page metadata. Use **Library** to search full content across accessible
workspaces, including child workspaces. The Library opens in **All accessible
workspaces** from the main navigation. Use **Workspace** to narrow to one
workspace's own pages. If a scoped search is empty, **Search all accessible
workspaces** retries the same query and filters from the first page. The Library
shows 25 results at a time, with a range, total, and numbered page links.
Workspace badges count visible, non-archived artifacts held directly in each
workspace. The **More filters** menu narrows the result list.
Remove an active filter with its chip to restart at the first page while keeping
the other filters.

**New page** starts a separate page. **Add child page** explicitly preselects the
current page as its parent. Page breadcrumbs and child links provide local
navigation; editing, sharing, and versions stay prominent, with less frequent
tools under **More**. Sharing offers internal links, access settings, and external
link options; opening the dialog creates no external link.

Under **Share → External link options**, choose **Shared version**. Keep
**Follow latest version** to include future edits or pin a numbered version
to share its content as it is. Both expiring and one-time links support this
choice. If retention removes the pinned version, the link stops working.

Text editors warn before leaving unsaved changes. **Copy draft** and **Open
current version** support recovery after a conflict; saving still creates a new
version and refuses stale updates. There is no background draft persistence or
automatic merge. **AI connections** explains token permissions and provides
configuration copy controls; password and authenticator checks remain required.

| Need | Read |
| --- | --- |
| Product and local setup | [README](https://github.com/Gadsotek/artifactflow/blob/main/README.md) |
| Identity, versions, retention | [Artifact lifecycle](https://github.com/Gadsotek/artifactflow/blob/main/docs/ARTIFACT-LIFECYCLE.md) |
| System design | [Architecture](https://github.com/Gadsotek/artifactflow/blob/main/docs/ARCHITECTURE.md) |
| Deploy, recover, maintain, connect MCP | [Operations](https://github.com/Gadsotek/artifactflow/blob/main/docs/OPERATIONS.md) |
| Controls and residual risks | [Threat model](https://github.com/Gadsotek/artifactflow/blob/main/THREAT-MODEL.md) |
| Report a vulnerability | [Security policy](https://github.com/Gadsotek/artifactflow/blob/main/SECURITY.md) |
| Release a deployment | [Release checklist](https://github.com/Gadsotek/artifactflow/blob/main/RELEASE-CHECKLIST.md) |
| Contribute | [Contributing](https://github.com/Gadsotek/artifactflow/blob/main/CONTRIBUTING.md) |
| Planned work | [Roadmap](https://github.com/Gadsotek/artifactflow/blob/main/ROADMAP.md) |
| Licensing | [AGPL](https://github.com/Gadsotek/artifactflow/blob/main/LICENSE), [commercial](https://github.com/Gadsotek/artifactflow/blob/main/COMMERCIAL.md), [trademarks](https://github.com/Gadsotek/artifactflow/blob/main/TRADEMARKS.md) |

Maintainers review wiki source in `docs/wiki/` of the main repository and publish
the six Markdown pages to the separate wiki repository after merge.
