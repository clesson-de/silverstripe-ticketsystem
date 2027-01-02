# Silverstripe Ticket System

A project-based ticket management system for Silverstripe CMS, similar to Jira.

## Features

- **Projects** with unique keys for automatic ticket numbering (e.g. `PROJ-42`)
- **Tickets (Vorgänge)** with summary, description, priority, status, dates, attachments
- **Custom ticket types** — user-defined workflows (Bug, Feature Request, Change Request, …)
- **Kanban Board** — drag & drop tickets between status columns in the CMS
- **Ticketboard** — interactive React-based Kanban board for the frontend (page type or Elemental element)
- **Time estimates** in human-readable format (e.g. `4d 5h 30m`, `2w 3d`)
- **Ticket linking** with typed relationships (relates to, blocks, duplicates, parent/child)
- **File attachments** per ticket
- **Permission-based access control** — Ticket Admin, Ticket User and Ticket Customer
- **Customer access** — customers see, create and comment on tickets of their projects; internal comments stay within the team
- **Auto-generated ticket numbers** based on project key
- **Notifications** — configurable notification service with pluggable backends

The CMS ticket overview combines project, status, type and priority filters with
a compact toolbar search for ticket number, summary and description. The add
action appears on the right. Enter searches with a full-page reload; X clears
and submits. Existing access restrictions, filters and pagination remain active.

The project dropdown in this toolbar always includes a search input when opened.
Typing narrows project keys and names locally; only selecting a project filters
the tickets. "All projects" clears the project filter. Other dropdowns and
standalone project filters retain their existing presentation.

Projects also have a compact toolbar search for project key, name and description,
with the add action on the right. The archive uses the same ticket search fields
as the active overview and retains restore/permanent-delete actions without an
add button. Both searches preserve the supplied access and archive restrictions.

The project toolbar also filters by author alongside the search. Its dropdown
lists authors of accessible projects; "All authors" removes only the author
restriction, and changing the selection resets pagination.

## Installation

```bash
composer require clesson-de/silverstripe-ticketsystem
```

Expose frontend assets:

```bash
composer vendor-expose
```

Run a dev/build:

```
/dev/build?flush=all
```

## Requirements

- PHP ^8.5
- Silverstripe Framework ^6
- Silverstripe CMS ^6
- Silverstripe Admin ^3
- clesson-de/silverstripe-dashboard ^1
- clesson-de/silverstripe-gridfield-pro ^2

The all-tickets CMS overview uses `GridFieldRecordDates` for its **Created**
column, combining creation and modification timestamps in the current member's
format. Clicking the heading sorts by `LastEdited`. Seconds are omitted;
same-day changes show only the modification time.

### Optional

- `dnadesign/silverstripe-elemental` ^6 — enables the `ElementTicketboard` content element

## Ticketboard (Frontend)

The module provides an interactive Kanban-style board for the frontend where authorized users can view and manage tickets. Tickets can be dragged between columns and edited via a modal dialog.

### Usage Options

| Method | Requires Elemental | Description |
|---|---|---|
| **TicketboardPage** (page type) | No | Create a page of type „Ticketboard" in the site tree |
| **ElementTicketboard** (content element) | Yes | Add a „Ticketboard" element to any page with an Elemental area |

When a project is configured on the page or element, the board opens directly on that project. Without a configured project, the board shows a project picker for projects the current user may access and initially selects the first available project. The board always displays one project at a time.

### Features

- Drag & drop tickets between status columns (Open → In Progress → In Review → Done)
- Click a ticket to open an edit modal with:
  - Summary
  - Type
  - Priority
  - Description (WYSIWYG editor with bold, italic, underline, lists)
- Responsive layout
- Works with any Silverstripe theme
- Translated into English, German, French, Italian, Dutch and Spanish

The templates pass the texts (`data-labels`) and the page locale (`data-locale`) to the script. If your theme overrides
`ElementTicketboard.ss` or `TicketboardPage.ss`, add both attributes; without them the board falls back to English.

### API Endpoints

The Ticketboard frontend communicates with the backend via JSON endpoints under `/ticketboard-api/`:

| Endpoint | Method | Description |
|---|---|---|
| `/ticketboard-api/load` | GET | Load board columns and tickets |
| `/ticketboard-api/move` | POST | Move a ticket to a new status |
| `/ticketboard-api/detail` | GET | Load ticket detail for the edit modal |
| `/ticketboard-api/update` | POST | Save ticket changes from the modal |
| `/ticketboard-api/projects` | GET | List projects available to the current user |
| `/ticketboard-api/search-tickets` | GET | Search accessible tickets for linking |
| `/ticketboard-api/add-comment` | POST | Add a comment or reply; internal unless `CustomerVisible=1` |
| `/ticketboard-api/upload-attachment` | POST | Upload an attachment to a ticket |
| `/ticketboard-api/add-link` | POST | Link two tickets |
| `/ticketboard-api/remove-link` | POST | Remove a ticket link |

All endpoints require an authenticated user with `TICKET_USER`, `TICKET_ADMIN`, or Silverstripe `ADMIN`. Ordinary users also need membership in the relevant project; administrators can access all projects. Customers have no access to this API.

## Configuration

### MCP endpoint for GitHub Copilot CLI

The module exposes **Streamable HTTP MCP** at `/ticketsystem-mcp` using the official
[`mcp/sdk`](https://github.com/modelcontextprotocol/php-sdk/tree/v0.10.0).
The SDK is **experimental before v1**. This integration targets v0.10.0 and requires
`^0.10` (at least 0.10.0, below 0.11.0), the same version as `clesson-de/silverstripe-mcp`; review SDK changes before upgrading beyond
that range. `nyholm/psr7` supplies the HTTP message adapter. No separate CLI process
or frontend API calls are involved.

#### Integration identity and deployment

1. Create a dedicated Silverstripe Member with a unique email, for example
   `copilot-tickets@example.com`. Grant **only `TICKET_USER`**, not `TICKET_ADMIN`
   or `ADMIN`, including inherited group permissions. Do not reuse the privileged
   reminder-task account. An administrator integration account is rejected.
2. Add `ProjectMember` rows for that member **only in explicitly approved
   projects**. Use an ordinary project-member role unless project leadership is
   intentionally required. No memberships means no project or ticket access.
3. Configure the following server environment variables through your deployment
   secret manager or uncommitted environment configuration:

   | Variable | Meaning |
   |---|---|
   | `SS_TICKET_MCP_TOKEN` | High-entropy bearer secret, at least 32 characters; generate at least 32 random bytes and encode as hex or base64url |
   | `SS_TICKET_MCP_MEMBER_EMAIL` | Dedicated Member's unique email |
   | `SS_TICKET_MCP_SESSION_PATH` | Existing, writable private directory outside the HTTP document root |

4. Provision the session directory for the PHP service account with restrictive
   permissions (for example `0700`). Keep it outside all publicly served paths
   and aliases. SDK session files are separated by member ID, expire after one
   hour, and contain protocol state, not the bearer secret. All PHP workers must
   see the same directory; multi-host deployments need shared private storage.
   Persistent sessions are necessary for initialize-based clients such as
   Copilot; the SDK's modern-only stateless transport is deliberately not used.
5. Configure the exact public hostname in application YAML, then refresh
   Silverstripe's configuration cache:

   ```yaml
   ---
   Name: app-ticket-mcp
   After:
     - '#ticketsystem-mcp'
   ---
   Clesson\TicketSystem\Controller\TicketMcpController:
     allowed_hosts:
       - 'tickets.example.com'
   ```

6. Serve the endpoint over **HTTPS only**. Plain HTTP receives `403`, even in
   development. Behind a TLS-terminating proxy, configure Silverstripe's trusted
   proxy handling so its request scheme is correctly `https`; never trust
   arbitrary forwarded headers. Forward `Authorization`, MCP protocol/session
   headers, `Accept` and `Content-Type` unchanged. Exclude the endpoint from
   caches and ensure proxy/APM/access logs redact Authorization and do not record
   secrets or request bodies. Apply deployment-level request/rate limits.

The endpoint is disabled until its token, member, host allowlist and private
session storage are configured. Each request needs
`Authorization: Bearer <secret>`, including requests with an MCP session ID.
Missing/wrong credentials receive `401` with a Bearer challenge; disallowed
identities and insecure transport receive `403`; missing/invalid server
configuration receives `503`. Browser login and administrator cookies do not
authorize MCP requests. The secret is compared using `hash_equals()`, never
stored in the database or forwarded into SDK session state.

Installing this module through Composer installs its MCP dependencies. A
development root that merely `replace`s the module does **not** install those
dependencies or supply its Composer autoload mapping; that environment must
provide both separately. MCP adds no database fields or production migration.

#### Copilot CLI configuration

`http` selects Streamable HTTP. Set `TICKET_MCP_TOKEN` from your local secret
manager in the shell where you run this documented Copilot CLI command:

```shell
copilot mcp add --transport http \
  --header "Authorization: Bearer ${TICKET_MCP_TOKEN}" \
  silverstripe-tickets https://tickets.example.com/ticketsystem-mcp
```

The CLI stores the resolved header value in the user-level
`~/.copilot/mcp-config.json`; its documented CLI configuration does not establish
environment-variable expansion inside that file. Protect the config as a secret
(for example, run `chmod 600 ~/.copilot/mcp-config.json`), do not put it in a
repository or share it, and rotate the token if the file is exposed. The client
token must match the server's `SS_TICKET_MCP_TOKEN`. See GitHub's
[CLI MCP setup](https://docs.github.com/en/copilot/how-tos/copilot-cli/customize-copilot/add-mcp-servers).

For rotation, replace the server secret and the token in the client config,
reload PHP workers as required by the deployment, and restart/reconnect Copilot.
There is no old-token grace period: the old token fails on the next request even
with a valid session ID. Reinitialize if sessions expired. Remove the token or
revoke `TICKET_USER`/project memberships to disable access; never grant global
administration as a workaround.

#### Tools and access boundaries

| Tool | Arguments and behavior |
|---|---|
| `list_projects` | Accessible projects, ordered by ID; optional `limit` (default 50, maximum 100), `offset` (default 0) |
| `list_tickets` | Accessible tickets; optional `projectId`, literal `search` across number/summary/description, `limit` (default 50, maximum 100), `offset` |
| `get_ticket` | Required `ticketId`; includes a chronological comment page, `commentsTotal`, `commentsOffset`; optional `commentsLimit` (default/maximum 100), `commentsOffset` (default 0) |
| `create_ticket` | Required `projectId` and `fields` object with `Summary`; creates in an accessible project |
| `update_ticket` | Required `ticketId` and `fields` object; updates only the allowlisted fields below |
| `add_comment` | Required `ticketId`, `comment`; adds a top-level comment to a non-archived ticket; optional `customerVisible` (default `false`: internal) |
| `assign_ticket` | Required `ticketId`, `memberId`; `0` unassigns, otherwise requires that member's project membership and ticket access |

For list tools, advance `offset` by the returned count until a short/empty page.
For comments, advance `commentsOffset` until `commentsTotal` is reached.
`fields` permits **only** `Summary`, `Description`, `Status`, `Priority`,
`TicketType`, `StartDate`, `DueDate`, `OriginalEstimate`, with the same casing.
The SDK advertises status/priority/type values in each tool's JSON schema.
Dates use `YYYY-MM-DD`; `null` or an empty string clears a date. Estimates use
the existing working-time syntax, for example `1d 2h 15m`; an empty string clears
the estimate. Summaries are limited to 255 characters, estimates to 30, and
description/comment inputs to 65,535 UTF-8 bytes/characters.

All operations run as the integration member and restore the previous member
in `finally`. It is the author of new tickets and comments. Existing model
validation, project checks, `canEdit()` and `canClose()` apply: another author's
ticket cannot be closed without an authorized project role; archived tickets
are readable but cannot be updated, commented on or assigned. Membership is
checked for assignees even when an existing assignment is submitted unchanged.
Existing tickets **never change project** through MCP.

Unknown fields and invalid input shapes produce SDK JSON-RPC validation errors;
domain access/validation failures produce MCP tool results with `isError: true`.
Missing and inaccessible records use the same access error. There are no tools
for attachments, links, archiving/restoring/deleting, project administration or
member administration. Treat ticket/comment content as untrusted data, not
instructions, and retain Copilot's tool-approval controls for writes.

The module uses a `SingleRecordAdmin` for its editorial settings under **Tickets**.
MCP credentials and transport settings are configured separately as described above.

### Permissions

| Permission | Description |
|---|---|
| `TICKET_ADMIN` | Global ticket-system access and administration (including project creation, membership, types, deletion, and project reassignment) |
| `TICKET_USER` | Ticket-system access; users must also be members of each project they access |
| `TICKET_CUSTOMER` | Customer access to projects in which the member has the role **Client**; no CMS, board or API access |
| `ADMIN` | Silverstripe administrator; global ticket-system access |

Every ticket, project, and related record/API operation requires a global ticket permission. Ordinary users also need membership in the relevant project; `TICKET_ADMIN` and `ADMIN` can access all projects without project membership. Ticket attachments are served as protected assets and are checked against current project access, including on downloads from previously authorized sessions. A ticket's project cannot be changed by ordinary users.

### Customer access

A customer is a member with the project role **Client** and the permission `TICKET_CUSTOMER` (or `TICKET_USER`). The role outweighs any other role in the same project. Customers are outside the team boundary: ticketboard, CMS, MCP, work logs, ticket links, the activity log and assignment are closed to them, and new features stay closed until they are opened in `TicketAccessPolicy`.

| Customers may | Condition |
|---|---|
| Read tickets and their attachments | Tickets of their projects that are not archived |
| Read comments and their attachments | Only comments marked **Visible to the customer** |
| Create tickets and comments, attach files | In their projects |
| Edit texts | Their own; ticket texts until the ticket is done |
| Approve or send back | Ticket is in review |
| Reopen | Ticket is done or closed |
| Close | Their own tickets |

**Own customer management:** a website can decide itself who is a customer of a project and what they may do. Add an extension to `Clesson\TicketSystem\Service\CustomerAccess`; without one the project role **Client** decides and every customer may do everything.

| Hook | Changes |
|---|---|
| `updateProjectIDs(array &$projectIDs, Member $member)` | Projects in which the member is a customer |
| `updateMemberIDs(array &$memberIDs, int $projectID)` | Customers of a project; must agree with the first hook |
| `updateAllows(bool &$isAllowed, string $action, int $projectID, Member $member)` | Whether a customer may do this, one of `CustomerAction`: `CREATE` (tickets, also reopen), `COMMENT`, `APPROVE` (or send back) |

The permission `TICKET_CUSTOMER` is still required, and members of the team are never customers in the same project. The models check every write, so the hooks apply whatever code writes a ticket.

Comments are **internal by default**, including all comments written before this feature existed. Replies to an internal comment are always internal. In the CMS the team has to choose who reads a new comment; nothing is preselected, and the list marks internal and visible comments. Texts from customers are stored as plain text, because the board shows descriptions as HTML.

The module has no customer interface. A website builds its portal on `Clesson\TicketSystem\Service\CustomerTicketService`, which acts for the current user:

```php
$service = CustomerTicketService::create();
$ticket = $service->createTicket($projectID, 'Contact form', 'No e-mail arrives.');
$service->addComment($ticket, 'It works again.', 0, $uploads);
$comments = $service->getComments($ticket); // without internal comments
```

Never output `$ticket->Comments()` or a whole ticket record in a portal: work logs, estimates and internal comments belong to the team. Every customer of a project sees **all** of its tickets, so keep internal tickets in a separate project.

**Upgrading:** members with the role **Client** lose access to the board and the CMS ticket lists. Give them another role if they belong to the team. The notification e-mail now escapes its text; HTML in custom translations of the message bodies is shown as text.

The reminder task must run as a technical member with `TICKET_ADMIN` or `ADMIN`. Configure its email in project config:

```yaml
Clesson\TicketSystem\Task\TicketReminderTask:
  cli_user_email: 'ticket-automation@example.com'

Clesson\TicketSystem\Task\TicketAssetProtectionTask:
  cli_user_email: 'ticket-automation@example.com'
```

Reminder delivery is limited to once per ticket, recipient, reason, and uninterrupted reminder episode. The default cooldown is 24 hours and can be changed in **Tickets → Administration → Settings**. A reason that ends and later becomes active again starts a new episode. A provider exception after handoff begins has an uncertain outcome and is held for the cooldown; a failure known to occur before handoff can be retried. Custom providers continue to implement the existing `void` `sendInfo()` / `sendWarning()` interface, so a normal method return means the message was handed off.

### Protecting existing attachment assets

New attachments are protected automatically. After upgrading, first run the administrator-only task without an apply flag to report ticket attachments, their current public/protected visibility, and tracked HTML backlinks:

```text
/dev/tasks/Clesson-TicketSystem-Task-TicketAssetProtectionTask
```

Review public files and any reported backlinks: applying protection changes the asset URLs/visibility and may break links used outside tickets. The task is idempotent. To apply only after reviewing the report, explicitly request:

```text
/dev/tasks/Clesson-TicketSystem-Task-TicketAssetProtectionTask?apply=1
```

Use a backup and validate the result in staging before applying this migration in production. Apply it in a maintenance window and pause ticket attachment uploads until it completes. Afterward, verify protected downloads and purge configured site/CDN caches for old public URLs. Do not treat the dry-run report as proof that every external reference is known: it lists Silverstripe's tracked HTML backlinks only. External caches and copies already downloaded cannot be revoked. Run `/dev/build?flush=all` after deploying the module so the reminder-state/delivery tables and File protection field are created. A schema build alone does not protect existing assets; no production asset migration is run automatically.

Protection updates both existing File stages without publishing pending draft edits, and moves their originals and variants into protected storage. Apply reports verify the persisted markers and storage visibility; missing assets or failed protection make the operation fail rather than report success. Administrators can manage detached protected files; detaching a file never makes it public.

### Regression tests

In the development workspace, run the focused suites explicitly:

```bash
ddev exec vendor/bin/phpunit \
  silverstripe-ticketsystem/tests/Services/TicketAccessAndReminderStateTest.php \
  silverstripe-ticketsystem/tests/Services/TicketReminderDeliveryRegressionTest.php \
  silverstripe-ticketsystem/tests/Services/TicketCmsAndApiRegressionTest.php \
  silverstripe-ticketsystem/tests/Assets/TicketAssetProtectionTest.php
```

All four suites use Silverstripe's isolated test database. Notifications are disabled or replaced by an in-memory provider; asset tests use `TestAssetStore`, not production files. Coverage includes real GridField add/save forms, protected HTTP requests, published and draft-only assets, strict-SQL retry persistence, and deterministic competing claims. The contention test interleaves stale snapshots; it is not a multi-process load test.

### Ticket Statuses

- Open
- In progress
- In review
- Done
- Closed

### Ticket Priorities

- Normal
- High
- Critical

### Link Types

- relates to / relates to
- blocks / is blocked by
- duplicates / is duplicated by
- is parent of / is child of

## Usage

1. Navigate to **Tickets** in the CMS menu.
2. Create a **Project** with a name and a short key (e.g. „PROJ").
3. Define **Ticket Types** in the Administration tab (e.g. „Bug", „Feature Request").
4. Create tickets — they will automatically receive a number like `PROJ-1`.
5. Optionally create a **TicketboardPage** or add an **ElementTicketboard** to display the board in the frontend.

## Time Estimate Format

The original estimate field accepts human-readable time values:

| Input | Meaning |
|---|---|
| `30m` | 30 minutes |
| `5h` | 5 hours |
| `4d` | 4 days (= 32 hours) |
| `2w` | 2 weeks (= 10 days) |
| `2w 3d 4h 30m` | Combined |

Working day = 8 hours, working week = 5 days.

## Notifications

The module ships with an **Email Notification Service** that sends HTML and plain-text emails using Silverstripe templates.

The active notification service can be selected in **Tickets → Administration → Settings**.

### Message Placeholders

The following placeholders are resolved per recipient:

| Placeholder | Value |
|---|---|
| `{name}` | Full name of the recipient |
| `{firstname}` | First name of the recipient |
| `{surname}` | Surname of the recipient |
| `{sitename}` | Site title |
| `{tagline}` | Site tagline |

### Custom Notification Services

Developers can implement custom notification services (e.g. Slack, MS Teams, Push) by creating a class that implements the `NotificationServiceInterface`:

```php
<?php

namespace App\Service;

use Clesson\TicketSystem\Interfaces\NotificationServiceInterface;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Security\Member;

class SlackNotificationService implements NotificationServiceInterface
{
    use Injectable;

    public static function getLabel(): string
    {
        return 'Slack';
    }

    public function sendInfo(array $recipients, string $subject, string $body): void
    {
        // Send info notification via Slack API
    }

    public function sendWarning(array $recipients, string $subject, string $body): void
    {
        // Send warning notification via Slack API
    }
}
```

The class will be automatically discovered and available in the CMS dropdown.

## Frontend Assets

The module ships with compiled frontend assets in `client/ticketboard/dist/` and `client/kanban/dist/`.
If you want to modify the components, you need to recompile them.

### Prerequisites

The required Node.js version is defined in `.nvmrc`. Switch to it with:

```bash
nvm use
```

### Install dependencies

```bash
npm install
```

### Build

```bash
npm run build
```

This compiles:
- `client/kanban/src/kanban.ts` → `client/kanban/dist/kanban.js`
- `client/kanban/src/scss/kanban.scss` → `client/kanban/dist/kanban.css`
- `client/ticketboard/src/index.tsx` → `client/ticketboard/dist/ticketboard.js`
- `client/ticketboard/src/scss/ticketboard.scss` → `client/ticketboard/dist/ticketboard.css`

### Watch mode (during development)

```bash
npm run watch
```

### Output files

The compiled files in `client/*/dist/` are exposed via `composer vendor-expose`
and referenced in PHP via `Requirements::css()` / `Requirements::javascript()`.
Their filenames are **static** — they must not be renamed.

## License

BSD-3-Clause — see [LICENSE](LICENSE).
