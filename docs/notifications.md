# Notifications

This document describes all notifications sent by the ticket system, who receives them and how they are controlled.
In this document, "project leads" means the project members with the role `PROJECT_ADMIN` or `PROJECT_LEAD`.

---

## Overview

| # | Trigger | Recipients | Setting (`ProjectMember`) | Type |
|---|---|---|---|---|
| 1 | New ticket created | Project leads | `NotifyOnNewTicket` | Info |
| 2 | Ticket assigned | Assignee | `NotifyOnAssigned` | Info |
| 3 | Status changed | Ticket author | `NotifyOnOwnTicketStatusChange` | Info |
| 4 | New comment | Author, assignee, watchers | `NotifyOnComment` | Info |
| 5 | Ticket linked | Author, assignee | `NotifyOnLink` | Info |
| 6 | Work logged | Ticket author | `NotifyOnWorkLog` | Info |
| 7 | Time budget exceeded | Author, project leads | — (always) | Warning |
| 8 | Due date passed | Author, project leads | `NotifyOnOverdue` | Warning |
| 9 | Ticket still open (start date passed) | Assignee, author | `NotifyOnOverdue` | Info |
| 10 | SLA escalation (in progress without activity) | Project leads | `NotifyOnSlaEscalation` | Warning |
| 11 | Inactive ticket (no due date, not edited for a long time) | Ticket author | `NotifyOnOverdue` | Info |
| 12 | Work log reminder (no work logged in 7 days) | Assignee | `NotifyOnWorklogReminder` | Info |

---

## Details

### 1. New ticket created

- **Trigger:** A ticket is saved for the first time.
- **Recipients:** All project leads of the project, except the ticket author.
- **Setting:** `NotifyOnNewTicket`
- **Subject:** "New ticket: {ticket}"
- **Location:** `Ticket::notifyProjectLeads()`

### 2. Ticket assigned

- **Trigger:** The field `AssigneeID` changes and a person is assigned.
- **Recipients:** The newly assigned person (assignee).
- **Setting:** `NotifyOnAssigned`
- **Subject:** "Ticket assigned: {ticket}"
- **Location:** `Ticket::notifyAssignee()`

### 3. Status changed

- **Trigger:** The field `Status` changes.
- **Recipients:** The ticket author, unless they made the change themselves.
- **Setting:** `NotifyOnOwnTicketStatusChange`
- **Subject:** "Status changed: {ticket}"
- **Location:** `Ticket::notifyAuthorOnStatusChange()`

### 4. New comment

- **Trigger:** A new `TicketComment` is saved.
- **Recipients:** Ticket author, assignee and all watchers, except the comment author. If a customer comments on a ticket without assignee, also the project leads. Customers receive nothing about internal comments.
- **Setting:** `NotifyOnComment`
- **Subject:** "New comment on {ticket}"
- **Location:** `TicketComment::notifyStakeholders()`

### 5. Ticket linked

- **Trigger:** A new `TicketLink` is saved.
- **Recipients:** Author and assignee of the source ticket, except the current user.
- **Setting:** `NotifyOnLink`
- **Subject:** "Ticket linked: {ticket}"
- **Location:** `TicketLink::notifyLinkStakeholders()`

### 6. Work logged

- **Trigger:** A new `WorkLog` is saved.
- **Recipients:** The ticket author, except when they are the author of the work log.
- **Setting:** `NotifyOnWorkLog`
- **Subject:** "Work logged on {ticket}"
- **Location:** `WorkLog::notifyWorkLogStakeholders()`

### 7. Time budget exceeded

- **Trigger:** The total time of all work logs exceeds the estimate (`OriginalEstimateMinutes`).
- **Recipients:** Ticket author and project leads.
- **Setting:** None (always sent).
- **Subject:** "Time budget exceeded: {ticket}"
- **Type:** Warning
- **Location:** `WorkLog::notifyIfOverBudget()`

### 8. Due date passed (overdue)

- **Trigger:** `TicketReminderTask` — the `DueDate` of a ticket is in the past and its status is not "Closed".
- **Recipients:** Ticket author and project leads.
- **Setting:** `NotifyOnOverdue`
- **Subject:** "Ticket overdue: {ticket}"
- **Type:** Warning
- **Location:** `TicketReminderEligibility::isOverdue()` and `TicketReminderService::sendReason()`

### 9. Ticket still open (start date passed)

- **Trigger:** `TicketReminderTask` — the `StartDate` of a ticket is in the past, but its status is still "Open".
- **Recipients:** Assignee and ticket author.
- **Setting:** `NotifyOnOverdue`
- **Subject:** "Ticket still open: {ticket}"
- **Location:** `TicketReminderEligibility::isStaleOpen()` and `TicketReminderService::sendReason()`

### 10. SLA escalation

- **Trigger:** `TicketReminderTask` — a ticket is "In progress" and has not been edited for more than `Project.SlaEscalationDays` days.
- **Recipients:** Project leads.
- **Setting:** `NotifyOnSlaEscalation`
- **Subject:** "SLA escalation: {ticket}"
- **Type:** Warning
- **Location:** `TicketReminderEligibility::isSlaEscalation()` and `TicketReminderService::sendReason()`

### 11. Inactive ticket

- **Trigger:** `TicketReminderTask` — a ticket without a due date has not been edited for `TicketSystemConfig.InactiveThresholdDays` days, and its start date is empty or in the past. Set `InactiveThresholdDays = 0` to disable it.
- **Recipients:** Ticket author.
- **Setting:** `NotifyOnOverdue`
- **Subject:** "Ticket inactive: {ticket}"
- **Location:** `TicketReminderEligibility::isInactive()` and `TicketReminderService::sendReason()`

### 12. Work log reminder

- **Trigger:** `TicketReminderTask` — an assignee has active tickets (in progress / in review) without a work log entry in the last 7 days.
- **Recipients:** The assignee.
- **Setting:** `NotifyOnWorklogReminder`
- **Subject:** "Work log reminder"
- **Location:** `TicketReminderEligibility::isWorklogReminder()` and `TicketReminderService::checkWorklogDigests()`

---

## Customers

Members with the project role `CLIENT` only receive notifications 3 (status changed) and 4 (new comment, if it is visible to the customer). All other notifications stay within the team, whatever their settings say.

If an application manages its customers itself (see "Own customer management" in the [README](../README.md)), it decides who counts as a customer of a project. These people receive the same two notifications. Without a project membership they have no settings here.

---

## User settings

In their **project settings** (`ProjectMember`), every project member can choose for each project which notifications they want to receive. All settings are enabled by default.

| Field | Description | Default |
|---|---|---|
| `NotifyOnOwnTicketStatusChange` | Status change of own tickets | ✅ |
| `NotifyOnAssigned` | Ticket assignment | ✅ |
| `NotifyOnComment` | New comments | ✅ |
| `NotifyOnOverdue` | Overdue / inactive tickets | ✅ |
| `NotifyOnSlaEscalation` | SLA escalation | ✅ |
| `NotifyOnWorklogReminder` | Work log reminder | ✅ |
| `NotifyOnNewTicket` | New ticket in the project | ✅ |
| `NotifyOnLink` | Ticket link | ✅ |
| `NotifyOnWorkLog` | Work logged | ✅ |

The settings are available in:
- **Member profile:** tab "Ticket Projects" → edit the checkboxes inline
- **Project → Members → detail view:** all checkboxes as form fields

---

## Automations (task-based)

The following notifications are **not** sent immediately, but by the **`TicketReminderTask`** (run regularly as a cron job):

- Due date passed (#8)
- Ticket still open (#9)
- SLA escalation (#10)
- Inactive ticket (#11)
- Work log reminder (#12)
- Automatic priority escalation (no notification, but the priority change is logged)
- Auto-close after X days in "Done" (no notification, logged)

Reminders are tracked per ticket, recipient, reason and uninterrupted reminder episode. The default cooldown is 24 hours and can be configured with `ReminderCooldownHours`. When a reminder reason ends and occurs again later, a new episode begins, which can trigger a new notification immediately. A delivery that clearly failed before the handoff can be retried. If the outcome is unclear after the handoff has started, the delivery attempt is blocked for the cooldown and recorded in the task result.
