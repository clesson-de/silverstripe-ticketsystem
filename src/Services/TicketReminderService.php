<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\ProjectRole;
use Clesson\TicketSystem\Constant\TicketPriority;
use Clesson\TicketSystem\Constant\TicketReminderOutcome;
use Clesson\TicketSystem\Constant\TicketReminderReason;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketReminderDelivery;
use Clesson\TicketSystem\Model\TicketLog;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use DateTimeImmutable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\DataList;
use SilverStripe\Security\Member;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Evaluates all projects and dispatches reminders through atomic delivery claims.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
class TicketReminderService
{
    use Injectable;

    /**
     * Per-tuple outcomes emitted during the current task run.
     *
     * @var array<string, int>
     */
    private array $outcomes = [];

    /**
     * Current task output for operator-visible transport diagnostics.
     */
    private ?OutputInterface $output = null;

    /**
     * Reconciles reminder episodes, sends eligible notifications, and preserves task automations.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return bool
     */
    public function run(InputInterface $input, OutputInterface $output): bool
    {
        $this->output = $output;
        $this->resetOutcomes();
        $invalidTickets = $this->syncReminderEpisodes();
        $this->checkReminders();
        $closed = $this->autoCloseTickets();
        $escalated = $this->escalatePriorityByDeadline();
        $this->writeSummary($output, $invalidTickets, $closed, $escalated);
        return $this->outcomes['failed'] === 0
            && $this->outcomes['uncertain'] === 0
            && $invalidTickets === 0;
    }

    /**
     * Initializes outcome counters.
     */
    private function resetOutcomes(): void
    {
        $this->outcomes = [
            'sent' => 0,
            'suppressed' => 0,
            'skipped' => 0,
            'failed' => 0,
            'uncertain' => 0,
        ];
    }

    /**
     * Reconciles every valid ticket and reports legacy tickets without projects.
     */
    private function syncReminderEpisodes(): int
    {
        $stateService = new TicketReminderStateService();
        $invalid = 0;
        foreach (Ticket::get()->filter('ArchivedAt', null) as $ticket) {
            if (!$ticket->ProjectID || !Project::get()->byID((int) $ticket->ProjectID)) {
                $invalid++;
                continue;
            }
            $stateService->syncTicket($ticket);
        }
        return $invalid;
    }

    /**
     * Runs every independent reminder reason using its shared active episode.
     */
    private function checkReminders(): void
    {
        foreach (TicketReminderReason::all() as $reason) {
            if ($reason === TicketReminderReason::WORKLOG) {
                $this->checkWorklogDigests();
                continue;
            }
            $this->sendReason($reason);
        }
    }

    /**
     * Sends each active non-worklog reason to its explicit eligible recipients.
     */
    private function sendReason(string $reason): void
    {
        $stateService = new TicketReminderStateService();
        foreach ($this->activeTickets() as $ticket) {
            if ($stateService->activeEpisode($ticket, $reason) === null) {
                continue;
            }
            $recipients = $this->collectRecipients($ticket, $reason);
            $this->sendForTicket($ticket, $recipients, $reason);
        }
    }

    /**
     * Returns ticket rows only for real projects, leaving global Ticket::get() unscoped.
     *
     * @return DataList<Ticket>
     */
    private function activeTickets(): DataList
    {
        $projectIDs = Project::get()->column('ID');
        if (!$projectIDs) {
            return Ticket::get()->filter('ID', 0);
        }
        return Ticket::get()->filter([
            'ProjectID' => $projectIDs,
            'ArchivedAt' => null,
        ]);
    }

    /**
     * Builds the reason-specific explicit recipient set.
     *
     * @param Ticket $ticket
     * @param string $reason
     * @return array<Member>
     */
    private function collectRecipients(Ticket $ticket, string $reason): array
    {
        $recipients = match ($reason) {
            TicketReminderReason::OVERDUE => $this->authorAndLeads($ticket),
            TicketReminderReason::STALE_OPEN => $this->assigneeAndAuthor($ticket),
            TicketReminderReason::SLA_ESCALATION => $this->projectLeads($ticket),
            TicketReminderReason::INACTIVE => $this->ticketAuthor($ticket),
            default => [],
        };
        return $this->uniqueMembers($recipients);
    }

    /**
     * Claims and dispatches one reminder tuple for each currently eligible recipient.
     *
     * @param Ticket $ticket
     * @param array<Member> $recipients
     * @param string $reason
     * @return void
     */
    private function sendForTicket(Ticket $ticket, array $recipients, string $reason): void
    {
        $preference = $this->preferenceFor($reason);
        $recipients = TicketNotificationPolicy::eligibleRecipients($ticket, $recipients, $preference);
        if (!$recipients) {
            $this->recordOutcome('skipped');
            return;
        }

        $stateService = new TicketReminderStateService();
        $episode = $stateService->activeEpisode($ticket, $reason);
        if ($episode === null) {
            $this->recordOutcome('skipped');
            return;
        }
        foreach ($recipients as $recipient) {
            $this->sendClaimedReminder($ticket, $recipient, $reason, $episode, $preference);
        }
    }

    /**
     * Claims and dispatches one recipient's reminder.
     *
     * @param Ticket $ticket
     * @param Member $recipient
     * @param string $reason
     * @param string $episode
     * @param string $preference
     * @return void
     */
    private function sendClaimedReminder(
        Ticket $ticket,
        Member $recipient,
        string $reason,
        string $episode,
        string $preference
    ): void {
        $now = new DateTimeImmutable();
        $cooldown = $this->cooldownHours();
        $claim = (new TicketReminderDeliveryRepository())->claim(
            $ticket,
            $recipient,
            $reason,
            $episode,
            $now,
            $cooldown,
            15
        );
        if ($claim === null) {
            $this->recordOutcome('suppressed');
            return;
        }

        $result = NotificationFacade::create()->dispatchReminder(
            $ticket,
            $recipient,
            $preference,
            fn(Member $member): array => $this->buildMessage($ticket, $reason, $member),
            $reason === TicketReminderReason::OVERDUE || $reason === TicketReminderReason::SLA_ESCALATION
        );
        $this->recordDispatch($claim, $result, new DateTimeImmutable(), $cooldown);
    }

    /**
     * Records one dispatch result and its token-conditional persistence transition.
     *
     * @param array{id: int, token: string} $claim
     * @param array{status: string, diagnostic: string} $result
     * @param DateTimeImmutable $now
     * @param int $cooldown
     * @return void
     */
    private function recordDispatch(array $claim, array $result, DateTimeImmutable $now, int $cooldown): void
    {
        $status = $result['status'];
        if ($status === TicketReminderOutcome::SUPPRESSED) {
            $finished = (new TicketReminderDeliveryRepository())->finish(
                $claim,
                TicketReminderOutcome::FAILED,
                $result['diagnostic'],
                $now,
                $cooldown
            );
            if (!$finished) {
                $this->recordOutcome('failed');
                $this->output?->writeln(
                    '<error>Could not persist a suppressed reminder outcome for delivery #' . $claim['id'] . '.</error>'
                );
            }
            $this->recordOutcome('suppressed');
            return;
        }
        $finished = (new TicketReminderDeliveryRepository())->finish(
            $claim,
            $status,
            $result['diagnostic'],
            $now,
            $cooldown
        );
        if (!$finished) {
            $this->recordOutcome('failed');
            $this->output?->writeln(
                '<error>Could not persist the ' . $status . ' reminder outcome for delivery #' . $claim['id'] . '.</error>'
            );
            return;
        }
        $key = $status === TicketReminderOutcome::UNKNOWN ? 'uncertain' : $status;
        $this->recordOutcome($key);
        if (in_array($status, [TicketReminderOutcome::FAILED, TicketReminderOutcome::UNKNOWN], true)) {
            $delivery = TicketReminderDelivery::get()->byID($claim['id']);
            $this->output?->writeln(sprintf(
                '<error>Reminder %s (delivery #%d, ticket #%d, recipient #%d): %s</error>',
                $status,
                $claim['id'],
                $delivery?->TicketID ?? 0,
                $delivery?->MemberID ?? 0,
                $result['diagnostic'] ?: 'no diagnostic supplied'
            ));
        }
    }

    /**
     * Sends one aggregated worklog email after reserving each ticket tuple.
     */
    private function checkWorklogDigests(): void
    {
        foreach ($this->groupWorklogTickets() as $group) {
            $claimed = $this->reserveWorklogClaims($group['tickets'], $group['member']);
            $this->dispatchWorklogDigest($claimed);
        }
    }

    /**
     * Groups candidates without starting leases for later recipients.
     *
     * @return array<int, array{member: Member, tickets: array<Ticket>}>
     */
    private function groupWorklogTickets(): array
    {
        $groups = [];
        foreach ($this->activeTickets() as $ticket) {
            $assignee = $ticket->Assignee();
            if (!$assignee || !$assignee->exists()) {
                continue;
            }
            $id = (int) $assignee->ID;
            $groups[$id] ??= ['member' => $assignee, 'tickets' => []];
            $groups[$id]['tickets'][] = $ticket;
        }
        return $groups;
    }

    /**
     * Reserves only the assignee group that is about to be dispatched.
     *
     * @param array<Ticket> $tickets
     * @return array{member: Member, tickets: array<Ticket>, claims: array<array{id: int, token: string}>}
     */
    private function reserveWorklogClaims(array $tickets, Member $assignee): array
    {
        $group = ['member' => $assignee, 'tickets' => [], 'claims' => []];
        $stateService = new TicketReminderStateService();
        foreach ($tickets as $ticket) {
            $episode = $stateService->activeEpisode($ticket, TicketReminderReason::WORKLOG);
            if ($episode === null) {
                continue;
            }
            $preference = $this->preferenceFor(TicketReminderReason::WORKLOG);
            if (!TicketNotificationPolicy::eligibleRecipients($ticket, [$assignee], $preference)) {
                $this->recordOutcome('skipped');
                continue;
            }
            $claim = $this->claimWorklogTicket($ticket, $assignee, $episode);
            if ($claim === null) {
                continue;
            }
            $group['tickets'][] = $ticket;
            $group['claims'][] = $claim;
        }
        return $group;
    }

    /**
     * Acquires a worklog digest claim or records cooldown/concurrency suppression.
     *
     * @param Ticket $ticket
     * @param Member $assignee
     * @param string $episode
     * @return array{id: int, token: string}|null
     */
    private function claimWorklogTicket(Ticket $ticket, Member $assignee, string $episode): ?array
    {
        $now = new DateTimeImmutable();
        $cooldown = $this->cooldownHours();
        $claim = (new TicketReminderDeliveryRepository())->claim(
            $ticket,
            $assignee,
            TicketReminderReason::WORKLOG,
            $episode,
            $now,
            $cooldown,
            15
        );
        if ($claim === null) {
            $this->recordOutcome('suppressed');
        }
        return $claim;
    }

    /**
     * Rechecks every digest ticket before composing and handing off one aggregated email.
     *
     * @param array{member: Member, tickets: array<Ticket>, claims: array<array{id: int, token: string}>} $group
     * @return void
     */
    private function dispatchWorklogDigest(array $group): void
    {
        $member = $group['member'];
        $checks = [];
        $tickets = [];
        $claims = [];
        foreach ($group['tickets'] as $index => $ticket) {
            $preference = $this->preferenceFor(TicketReminderReason::WORKLOG);
            if (TicketNotificationPolicy::eligibleRecipients($ticket, [$member], $preference)) {
                $tickets[] = $ticket;
                $claims[] = $group['claims'][$index];
                $checks[] = ['ticket' => $ticket, 'preference' => $preference];
                continue;
            }
            $this->recordSuppressedClaim($group['claims'][$index]);
        }
        if (!$tickets) {
            return;
        }
        $now = new DateTimeImmutable();
        $cooldown = $this->cooldownHours();
        $ticketList = $this->formatTicketList($tickets);
        $result = NotificationFacade::create()->dispatchReminder(
            $tickets[0],
            $member,
            $this->preferenceFor(TicketReminderReason::WORKLOG),
            fn(Member $recipient): array => $this->buildWorklogMessage($recipient, $ticketList),
            false,
            null,
            $checks
        );
        foreach ($claims as $claim) {
            $this->recordDispatch($claim, $result, new DateTimeImmutable(), $cooldown);
        }
    }

    /**
     * Marks a digest tuple failed when eligibility disappeared before composition.
     *
     * @param array{id: int, token: string} $claim
     * @return void
     */
    private function recordSuppressedClaim(array $claim): void
    {
        $now = new DateTimeImmutable();
        $cooldown = $this->cooldownHours();
        $finished = (new TicketReminderDeliveryRepository())->finish(
            $claim,
            TicketReminderOutcome::FAILED,
            'Recipient no longer eligible before digest dispatch.',
            $now,
            $cooldown
        );
        if (!$finished) {
            $this->recordOutcome('failed');
            $this->output?->writeln(
                '<error>Could not persist suppressed worklog delivery #' . $claim['id'] . '.</error>'
            );
        }
        $this->recordOutcome('suppressed');
    }

    /**
     * Formats ticket identifiers for the aggregated worklog message.
     *
     * @param array<Ticket> $tickets
     * @return string
     */
    private function formatTicketList(array $tickets): string
    {
        return implode(', ', array_map(
            fn(Ticket $ticket): string => $ticket->TicketNumber . ' "' . $ticket->Summary . '"',
            $tickets
        ));
    }

    /**
     * Builds the translated message for an individual reminder reason.
     *
     * @param Ticket $ticket
     * @param string $reason
     * @param Member $recipient
     * @return array{0: string, 1: string}
     */
    private function buildMessage(Ticket $ticket, string $reason, Member $recipient): array
    {
        $values = [
            'firstname' => $recipient->FirstName,
            'ticket' => $ticket->TicketNumber,
            'summary' => $ticket->Summary,
        ];
        return match ($reason) {
            TicketReminderReason::OVERDUE => $this->overdueMessage($ticket, $values),
            TicketReminderReason::STALE_OPEN => $this->staleMessage($ticket, $values),
            TicketReminderReason::SLA_ESCALATION => $this->slaMessage($ticket, $values),
            TicketReminderReason::INACTIVE => $this->inactiveMessage($ticket, $values),
            default => ['', ''],
        };
    }

    /**
     * Builds the overdue message.
     *
     * @param Ticket $ticket
     * @param array<string, mixed> $values
     * @return array{0: string, 1: string}
     */
    private function overdueMessage(Ticket $ticket, array $values): array
    {
        $values['dueDate'] = $ticket->dbObject('DueDate')->Nice();
        return [
            _t(Ticket::class . '.OVERDUE_SUBJECT', 'Ticket overdue: {ticket}', $values),
            _t(Ticket::class . '.OVERDUE_BODY', 'Hello {firstname}, the ticket {ticket} "{summary}" was due on {dueDate} and is still not closed.', $values),
        ];
    }

    /**
     * Builds the stale open message.
     *
     * @param Ticket $ticket
     * @param array<string, mixed> $values
     * @return array{0: string, 1: string}
     */
    private function staleMessage(Ticket $ticket, array $values): array
    {
        $values['startDate'] = $ticket->dbObject('StartDate')->Nice();
        return [
            _t(Ticket::class . '.STALE_SUBJECT', 'Ticket still open: {ticket}', $values),
            _t(Ticket::class . '.STALE_BODY', 'Hello {firstname}, the ticket {ticket} "{summary}" has a start date of {startDate} but is still in status "Open".', $values),
        ];
    }

    /**
     * Builds the SLA escalation message.
     *
     * @param Ticket $ticket
     * @param array<string, mixed> $values
     * @return array{0: string, 1: string}
     */
    private function slaMessage(Ticket $ticket, array $values): array
    {
        $values['days'] = (int) $ticket->Project()->SlaEscalationDays;
        return [
            _t(Ticket::class . '.SLA_ESCALATION_SUBJECT', 'SLA escalation: {ticket}', $values),
            _t(Ticket::class . '.SLA_ESCALATION_BODY', 'Hello {firstname}, the ticket {ticket} "{summary}" has been in progress for more than {days} days without activity.', $values),
        ];
    }

    /**
     * Builds the inactive ticket message.
     *
     * @param Ticket $ticket
     * @param array<string, mixed> $values
     * @return array{0: string, 1: string}
     */
    private function inactiveMessage(Ticket $ticket, array $values): array
    {
        $values['days'] = (int) TicketSystemConfig::currentRecord()->InactiveThresholdDays;
        return [
            _t(Ticket::class . '.INACTIVE_SUBJECT', 'Ticket inactive: {ticket}', $values),
            _t(Ticket::class . '.INACTIVE_BODY', 'Hello {firstname}, the ticket {ticket} "{summary}" has not been updated in {days} days and is still open.', $values),
        ];
    }

    /**
     * Builds the aggregated worklog reminder message.
     *
     * @param Member $recipient
     * @param string $ticketList
     * @return array{0: string, 1: string}
     */
    private function buildWorklogMessage(Member $recipient, string $ticketList): array
    {
        return [
            _t(Ticket::class . '.WORKLOG_REMINDER_SUBJECT', 'Work log reminder'),
            _t(
                Ticket::class . '.WORKLOG_REMINDER_BODY',
                'Hello {firstname}, the following tickets have had no work logged in the past 7 days: {tickets}',
                ['firstname' => $recipient->FirstName, 'tickets' => $ticketList]
            ),
        ];
    }

    /**
     * Maps each reminder reason to its project preference field.
     */
    private function preferenceFor(string $reason): string
    {
        return $reason === TicketReminderReason::SLA_ESCALATION
            ? 'NotifyOnSlaEscalation'
            : ($reason === TicketReminderReason::WORKLOG
                ? 'NotifyOnWorklogReminder'
                : 'NotifyOnOverdue');
    }

    /**
     * Preserves the 24-hour default for pre-existing configuration rows.
     */
    private function cooldownHours(): int
    {
        $configured = (int) TicketSystemConfig::currentRecord()->ReminderCooldownHours;
        return $configured > 0 ? $configured : 24;
    }

    /**
     * Gets project lead members for overdue and SLA reminders.
     *
     * @param Ticket $ticket
     * @return array<Member>
     */
    private function projectLeads(Ticket $ticket): array
    {
        $memberships = ProjectMember::get()->filter([
            'ProjectID' => $ticket->ProjectID,
            'Role' => [ProjectRole::PROJECT_ADMIN, ProjectRole::PROJECT_LEAD],
        ]);
        $members = [];
        foreach ($memberships as $membership) {
            $member = $membership->Member();
            if ($member && $member->exists()) {
                $members[] = $member;
            }
        }
        return $members;
    }

    /**
     * Returns the ticket author when one exists.
     *
     * @param Ticket $ticket
     * @return array<Member>
     */
    private function ticketAuthor(Ticket $ticket): array
    {
        $author = $ticket->Author();
        return $author && $author->exists() ? [$author] : [];
    }

    /**
     * Combines the ticket author and project leads.
     *
     * @param Ticket $ticket
     * @return array<Member>
     */
    private function authorAndLeads(Ticket $ticket): array
    {
        return array_merge($this->ticketAuthor($ticket), $this->projectLeads($ticket));
    }

    /**
     * Combines the assignee and author for stale open reminders.
     *
     * @param Ticket $ticket
     * @return array<Member>
     */
    private function assigneeAndAuthor(Ticket $ticket): array
    {
        $assignee = $ticket->Assignee();
        return array_merge(
            $assignee && $assignee->exists() ? [$assignee] : [],
            $this->ticketAuthor($ticket)
        );
    }

    /**
     * Removes duplicate recipient members by ID.
     *
     * @param array<Member> $members
     * @return array<Member>
     */
    private function uniqueMembers(array $members): array
    {
        $unique = [];
        foreach ($members as $member) {
            $unique[(int) $member->ID] = $member;
        }
        return array_values($unique);
    }

    /**
     * Preserves automatic close behavior for valid-project tickets.
     */
    private function autoCloseTickets(): int
    {
        $count = 0;
        foreach (Project::get()->filter('AutoCloseDays:GreaterThan', 0) as $project) {
            $threshold = (new DateTimeImmutable())
                ->modify('-' . (int) $project->AutoCloseDays . ' days')
                ->format('Y-m-d H:i:s');
            $tickets = $this->activeTickets()->filter([
                'ProjectID' => $project->ID,
                'Status' => TicketStatus::DONE,
                'LastEdited:LessThan' => $threshold,
            ]);
            foreach ($tickets as $ticket) {
                $ticket->Status = TicketStatus::CLOSED;
                $ticket->write();
                TicketLog::log($ticket, 'AUTO_CLOSED');
                $count++;
            }
        }
        return $count;
    }

    /**
     * Preserves the existing deadline-based priority escalation behavior.
     */
    private function escalatePriorityByDeadline(): int
    {
        $tickets = $this->activeTickets()->filter([
            'Status' => [TicketStatus::OPEN, TicketStatus::IN_PROGRESS, TicketStatus::IN_REVIEW],
            'Priority:not' => TicketPriority::CRITICAL,
            'OriginalEstimateMinutes:GreaterThan' => 0,
        ])->exclude('DueDate', null);
        $count = 0;
        foreach ($tickets as $ticket) {
            if (!$this->shouldEscalatePriority($ticket)) {
                continue;
            }
            $ticket->Priority = $this->getNextPriority($ticket->Priority);
            $ticket->write();
            $count++;
        }
        return $count;
    }

    /**
     * Determines whether remaining work exceeds the time until the due date.
     */
    private function shouldEscalatePriority(Ticket $ticket): bool
    {
        $remaining = (int) $ticket->OriginalEstimateMinutes - $ticket->getTotalTimeSpentMinutes();
        if ($remaining <= 0) {
            return false;
        }
        $today = new DateTimeImmutable('today');
        $dueDate = new DateTimeImmutable((string) $ticket->DueDate);
        return $dueDate <= $today
            || $remaining > $this->countWorkingDays($today, $dueDate) * 480;
    }

    /**
     * Selects the next priority value.
     */
    private function getNextPriority(string $current): string
    {
        return match ($current) {
            TicketPriority::NORMAL => TicketPriority::HIGH,
            TicketPriority::HIGH => TicketPriority::CRITICAL,
            default => TicketPriority::CRITICAL,
        };
    }

    /**
     * Counts weekdays after start through the due date.
     */
    private function countWorkingDays(DateTimeImmutable $start, DateTimeImmutable $end): int
    {
        $days = 0;
        for ($date = $start->modify('+1 day'); $date <= $end; $date = $date->modify('+1 day')) {
            if ((int) $date->format('N') <= 5) {
                $days++;
            }
        }
        return $days;
    }

    /**
     * Counts a task outcome.
     */
    private function recordOutcome(string $outcome): void
    {
        if (isset($this->outcomes[$outcome])) {
            $this->outcomes[$outcome]++;
        }
    }

    /**
     * Writes operator-visible delivery and automation totals.
     */
    private function writeSummary(OutputInterface $output, int $invalid, int $closed, int $escalated): void
    {
        $this->outcomes['skipped'] += $invalid;
        $output->writeln('<info>Reminder delivery summary:</info>');
        foreach ($this->outcomes as $outcome => $count) {
            $output->writeln('<comment>' . ucfirst($outcome) . ': ' . $count . '</comment>');
        }
        $output->writeln('<comment>Invalid project tickets skipped: ' . $invalid . '</comment>');
        $output->writeln('<comment>Automatically closed: ' . $closed . '</comment>');
        $output->writeln('<comment>Priority escalated: ' . $escalated . '</comment>');
    }
}
