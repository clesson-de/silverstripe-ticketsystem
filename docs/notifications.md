# Benachrichtigungen

Dieses Dokument beschreibt alle Benachrichtigungen, die das Ticketsystem versendet, an wen sie gerichtet sind und wie sie gesteuert werden.

---

## Übersicht

| # | Auslöser | Empfänger | Einstellung (`ProjectMember`) | Typ |
|---|---|---|---|---|
| 1 | Neues Ticket erstellt | Projektleiter | `NotifyOnNewTicket` | Info |
| 2 | Ticket zugewiesen | Assignee | `NotifyOnAssigned` | Info |
| 3 | Status geändert | Ticket-Autor | `NotifyOnOwnTicketStatusChange` | Info |
| 4 | Neuer Kommentar | Autor, Assignee, Watchers | `NotifyOnComment` | Info |
| 5 | Ticket verknüpft | Autor, Assignee | `NotifyOnLink` | Info |
| 6 | Arbeitszeit protokolliert | Ticket-Autor | `NotifyOnWorkLog` | Info |
| 7 | Zeitbudget überschritten | Autor, Projektleiter | — (immer) | Warnung |
| 8 | Fälligkeitsdatum überschritten | Autor, Projektleiter | `NotifyOnOverdue` | Warnung |
| 9 | Ticket noch offen (Startdatum überschritten) | Assignee, Autor | `NotifyOnOverdue` | Info |
| 10 | SLA-Eskalation (In Progress ohne Aktivität) | Projektleiter | `NotifyOnSlaEscalation` | Warnung |
| 11 | Inaktives Ticket (kein DueDate, lange nicht bearbeitet) | Ticket-Autor | `NotifyOnOverdue` | Info |
| 12 | Worklog-Erinnerung (keine Arbeitszeit in 7 Tagen) | Assignee | `NotifyOnWorklogReminder` | Info |

---

## Detailbeschreibung

### 1. Neues Ticket erstellt

- **Auslöser:** Ein Ticket wird zum ersten Mal gespeichert.
- **Empfänger:** Alle Projektleiter (`PROJECT_LEAD`) des Projekts — ausgenommen der Ticket-Autor.
- **Einstellung:** `NotifyOnNewTicket`
- **Betreff:** „Neuer Vorgang: {ticket}"
- **Ort:** `Ticket::notifyProjectLeads()`

### 2. Ticket zugewiesen

- **Auslöser:** Das Feld `AssigneeID` wird geändert und eine Person zugewiesen.
- **Empfänger:** Die neu zugewiesene Person (Assignee).
- **Einstellung:** `NotifyOnAssigned`
- **Betreff:** „Vorgang zugewiesen: {ticket}"
- **Ort:** `Ticket::notifyAssignee()`

### 3. Status geändert

- **Auslöser:** Das Feld `Status` wird geändert.
- **Empfänger:** Der Ticket-Autor — sofern er nicht selbst die Änderung vorgenommen hat.
- **Einstellung:** `NotifyOnOwnTicketStatusChange`
- **Betreff:** „Status geändert: {ticket}"
- **Ort:** `Ticket::notifyAuthorOnStatusChange()`

### 4. Neuer Kommentar

- **Auslöser:** Ein neuer `TicketComment` wird gespeichert.
- **Empfänger:** Ticket-Autor, Assignee und alle Watchers — ausgenommen der Kommentar-Autor.
- **Einstellung:** `NotifyOnComment`
- **Betreff:** „Neuer Kommentar zu {ticket}"
- **Ort:** `TicketComment::notifyStakeholders()`

### 5. Ticket verknüpft

- **Auslöser:** Ein neuer `TicketLink` wird gespeichert.
- **Empfänger:** Ticket-Autor und Assignee des Quell-Tickets — ausgenommen der aktuelle Benutzer.
- **Einstellung:** `NotifyOnLink`
- **Betreff:** „Ticket verknüpft: {ticket}"
- **Ort:** `TicketLink::notifyLinkStakeholders()`

### 6. Arbeitszeit protokolliert

- **Auslöser:** Ein neuer `WorkLog` wird gespeichert.
- **Empfänger:** Der Ticket-Autor — ausgenommen der WorkLog-Autor.
- **Einstellung:** `NotifyOnWorkLog`
- **Betreff:** „Arbeitszeit protokolliert: {ticket}"
- **Ort:** `WorkLog::notifyWorkLogStakeholders()`

### 7. Zeitbudget überschritten

- **Auslöser:** Die Gesamtzeit aller WorkLogs übersteigt die geschätzte Zeit (`OriginalEstimateMinutes`).
- **Empfänger:** Ticket-Autor und Projektleiter.
- **Einstellung:** Keine (wird immer versendet).
- **Betreff:** „Zeitbudget überschritten: {ticket}"
- **Typ:** Warnung
- **Ort:** `WorkLog::notifyIfOverBudget()`

### 8. Fälligkeitsdatum überschritten (Overdue)

- **Auslöser:** `TicketReminderTask` — Das `DueDate` eines Tickets liegt in der Vergangenheit und der Status ist nicht „Geschlossen".
- **Empfänger:** Ticket-Autor und Projektleiter.
- **Einstellung:** `NotifyOnOverdue`
- **Betreff:** „Ticket überfällig: {ticket}"
- **Typ:** Warnung
- **Ort:** `TicketReminderEligibility::isOverdue()` und `TicketReminderService::sendReason()`

### 9. Ticket noch offen (Startdatum überschritten)

- **Auslöser:** `TicketReminderTask` — Das `StartDate` eines Tickets liegt in der Vergangenheit, aber der Status ist noch „Offen".
- **Empfänger:** Assignee und Ticket-Autor.
- **Einstellung:** `NotifyOnOverdue`
- **Betreff:** „Ticket noch offen: {ticket}"
- **Ort:** `TicketReminderEligibility::isStaleOpen()` und `TicketReminderService::sendReason()`

### 10. SLA-Eskalation

- **Auslöser:** `TicketReminderTask` — Ein Ticket ist „In Bearbeitung" und wurde seit mehr als `Project.SlaEscalationDays` Tagen nicht bearbeitet.
- **Empfänger:** Projektleiter.
- **Einstellung:** `NotifyOnSlaEscalation`
- **Betreff:** „SLA-Eskalation: {ticket}"
- **Typ:** Warnung
- **Ort:** `TicketReminderEligibility::isSlaEscalation()` und `TicketReminderService::sendReason()`

### 11. Inaktives Ticket

- **Auslöser:** `TicketReminderTask` — Ein Ticket ohne DueDate wurde seit `TicketSystemConfig.InactiveThresholdDays` Tagen nicht bearbeitet, das Startdatum ist leer oder in der Vergangenheit. Deaktivierbar durch `InactiveThresholdDays = 0`.
- **Empfänger:** Ticket-Autor.
- **Einstellung:** `NotifyOnOverdue`
- **Betreff:** „Ticket inaktiv: {ticket}"
- **Ort:** `TicketReminderEligibility::isInactive()` und `TicketReminderService::sendReason()`

### 12. Worklog-Erinnerung

- **Auslöser:** `TicketReminderTask` — Ein Assignee hat aktive Tickets (In Progress / In Review) ohne WorkLog-Eintrag in den letzten 7 Tagen.
- **Empfänger:** Der Assignee.
- **Einstellung:** `NotifyOnWorklogReminder`
- **Betreff:** „Erinnerung: Arbeitszeit protokollieren"
- **Ort:** `TicketReminderEligibility::isWorklogReminder()` und `TicketReminderService::checkWorklogDigests()`

---

## Benutzer-Einstellungen

Jedes Projektmitglied kann in seinen **Projekteinstellungen** (`ProjectMember`) individuell pro Projekt festlegen, welche Benachrichtigungen es erhalten möchte. Alle Einstellungen sind standardmäßig aktiviert.

| Feld | Beschreibung | Default |
|---|---|---|
| `NotifyOnOwnTicketStatusChange` | Statusänderung eigener Tickets | ✅ |
| `NotifyOnAssigned` | Ticket-Zuweisung | ✅ |
| `NotifyOnComment` | Neue Kommentare | ✅ |
| `NotifyOnOverdue` | Überfällige / inaktive Tickets | ✅ |
| `NotifyOnSlaEscalation` | SLA-Eskalation | ✅ |
| `NotifyOnWorklogReminder` | Worklog-Erinnerung | ✅ |
| `NotifyOnNewTicket` | Neues Ticket im Projekt | ✅ |
| `NotifyOnLink` | Ticket-Verknüpfung | ✅ |
| `NotifyOnWorkLog` | Arbeitszeit protokolliert | ✅ |

Die Einstellungen sind erreichbar über:
- **Member-Profil:** Tab „Ticketprojekte" → Inline-Bearbeitung der Checkboxen
- **Projekt → Mitglieder → Detail:** Alle Checkboxen als Formularfelder

---

## Automatisierungen (Task-basiert)

Die folgenden Benachrichtigungen werden **nicht** sofort ausgelöst, sondern über den **`TicketReminderTask`** (als Cronjob regelmäßig ausgeführt):

- Fälligkeitsdatum überschritten (#8)
- Ticket noch offen (#9)
- SLA-Eskalation (#10)
- Inaktives Ticket (#11)
- Worklog-Erinnerung (#12)
- Automatische Prioritätseskalation (keine Benachrichtigung, aber Prioritätsänderung wird geloggt)
- Auto-Close nach X Tagen in „Erledigt" (keine Benachrichtigung, wird geloggt)

Reminder werden pro Ticket, Empfänger, Grund und ununterbrochener Reminder-Phase erfasst. Der Standard-Cooldown beträgt 24 Stunden und ist über `ReminderCooldownHours` konfigurierbar. Endet ein Reminder-Grund und tritt später erneut auf, beginnt eine neue Phase; sie kann sofort eine neue Benachrichtigung auslösen. Ein eindeutig vor der Übergabe fehlgeschlagener Versand kann erneut versucht werden. Ist der Ausgang nach Beginn der Übergabe unklar, wird der Versandversuch für den Cooldown gesperrt und im Task-Ergebnis protokolliert.
