# Silverstripe Ticket System

A project-based ticket management system for Silverstripe CMS.

## Features

- **Projects** with unique keys for automatic ticket numbering (e.g. `PROJ-42`)
- **Tickets (Vorgänge)** with summary, description, priority, status, dates, attachments
- **Custom ticket types** — user-defined workflows (Bug, Feature Request, Change Request, …)
- **Kanban Board** — drag & drop tickets between status columns in the CMS
- **Ticketboard** — interactive React-based Kanban board for the frontend (page type or Elemental element)
- **Time estimates** in human-readable format (e.g. `4d 5h 30m`, `2w 3d`)
- **Ticket linking** with typed relationships (relates to, blocks, duplicates, parent/child)
- **File attachments** per ticket
- **Permission-based access control** — Ticket Admin and Ticket User roles
- **Auto-generated ticket numbers** based on project key
- **Notifications** — configurable notification service with pluggable backends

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

- PHP ^8.1
- Silverstripe Framework ^6
- Silverstripe CMS ^6
- Silverstripe Admin ^3

### Optional

- `dnadesign/silverstripe-elemental` ^6 — enables the `ElementTicketboard` content element

## Ticketboard (Frontend)

The module provides an interactive Kanban-style board for the frontend where logged-in users can view and manage tickets. Tickets can be dragged between columns and edited via a modal dialog.

### Usage Options

| Method | Requires Elemental | Description |
|---|---|---|
| **TicketboardPage** (page type) | No | Create a page of type „Ticketboard" in the site tree |
| **ElementTicketboard** (content element) | Yes | Add a „Ticketboard" element to any page with an Elemental area |

Both options allow filtering by project. If no project is selected, all tickets are shown.

### Features

- Drag & drop tickets between status columns (Open → In Progress → In Review → Done)
- Click a ticket to open an edit modal with:
  - Summary
  - Type
  - Priority
  - Description (WYSIWYG editor with bold, italic, underline, lists)
- Responsive layout
- Works with any Silverstripe theme

### API Endpoints

The Ticketboard frontend communicates with the backend via JSON endpoints under `/ticketboard-api/`:

| Endpoint | Method | Description |
|---|---|---|
| `/ticketboard-api/load` | GET | Load board columns and tickets |
| `/ticketboard-api/move` | POST | Move a ticket to a new status |
| `/ticketboard-api/detail` | GET | Load ticket detail for the edit modal |
| `/ticketboard-api/update` | POST | Save ticket changes from the modal |

All endpoints require an authenticated user.

## Configuration

The module uses a `SingleRecordAdmin` — all configuration is managed via the CMS under **Tickets**.

### Permissions

| Permission | Description |
|---|---|
| `TICKET_ADMIN` | Full administrative access (create projects, manage types, delete tickets) |
| `TICKET_USER` | Standard access (create/edit tickets, manage links and attachments) |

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

