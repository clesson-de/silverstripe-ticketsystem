<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\TicketReminderReason;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use DateTimeImmutable;

/**
 * Defines reminder reason predicates shared by candidate selection and episode tracking.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
final class TicketReminderEligibility
{
    /**
     * Returns all currently active reminder reasons for a ticket.
     *
     * @param Ticket $ticket
     * @param DateTimeImmutable|null $now
     * @return array<string>
     */
    public static function reasonsFor(Ticket $ticket, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        return array_values(array_filter(
            TicketReminderReason::all(),
            fn(string $reason): bool => self::isActive($ticket, $reason, $now)
        ));
    }

    /**
     * Evaluates one reminder predicate.
     *
     * @param Ticket $ticket
     * @param string $reason
     * @param DateTimeImmutable $now
     * @return bool
     */
    public static function isActive(Ticket $ticket, string $reason, DateTimeImmutable $now): bool
    {
        if ($ticket->isArchived() || !$ticket->ProjectID || !Project::get()->byID((int) $ticket->ProjectID)) {
            return false;
        }

        return match ($reason) {
            TicketReminderReason::OVERDUE => self::isOverdue($ticket, $now),
            TicketReminderReason::STALE_OPEN => self::isStaleOpen($ticket, $now),
            TicketReminderReason::SLA_ESCALATION => self::isSlaEscalation($ticket, $now),
            TicketReminderReason::INACTIVE => self::isInactive($ticket, $now),
            TicketReminderReason::WORKLOG => self::isWorklogReminder($ticket, $now),
            default => false,
        };
    }

    /**
     * Checks the overdue ticket predicate.
     */
    private static function isOverdue(Ticket $ticket, DateTimeImmutable $now): bool
    {
        return $ticket->DueDate !== ''
            && $ticket->Status !== TicketStatus::CLOSED
            && new DateTimeImmutable((string) $ticket->DueDate) < $now->setTime(0, 0);
    }

    /**
     * Checks the stale open ticket predicate.
     */
    private static function isStaleOpen(Ticket $ticket, DateTimeImmutable $now): bool
    {
        return $ticket->Status === TicketStatus::OPEN
            && $ticket->StartDate !== ''
            && new DateTimeImmutable((string) $ticket->StartDate) < $now->setTime(0, 0);
    }

    /**
     * Checks the project SLA escalation predicate.
     */
    private static function isSlaEscalation(Ticket $ticket, DateTimeImmutable $now): bool
    {
        $project = $ticket->Project();
        $days = (int) ($project?->SlaEscalationDays ?? 0);
        return $days > 0
            && $ticket->Status === TicketStatus::IN_PROGRESS
            && new DateTimeImmutable((string) $ticket->LastEdited) < $now->modify('-' . $days . ' days');
    }

    /**
     * Checks the configured inactive ticket predicate.
     */
    private static function isInactive(Ticket $ticket, DateTimeImmutable $now): bool
    {
        $days = (int) TicketSystemConfig::currentRecord()->InactiveThresholdDays;
        $statuses = [TicketStatus::OPEN, TicketStatus::IN_PROGRESS, TicketStatus::IN_REVIEW];
        $startIsPast = !$ticket->StartDate
            || new DateTimeImmutable((string) $ticket->StartDate) < $now->setTime(0, 0);

        return $days > 0
            && in_array($ticket->Status, $statuses, true)
            && !$ticket->DueDate
            && $startIsPast
            && new DateTimeImmutable((string) $ticket->LastEdited) < $now->modify('-' . $days . ' days');
    }

    /**
     * Checks whether an active ticket's assignee has had no worklog in seven days.
     */
    private static function isWorklogReminder(Ticket $ticket, DateTimeImmutable $now): bool
    {
        $statuses = [TicketStatus::IN_PROGRESS, TicketStatus::IN_REVIEW];
        if (!in_array($ticket->Status, $statuses, true) || (int) $ticket->AssigneeID <= 0) {
            return false;
        }
        $threshold = $now->modify('-7 days')->format('Y-m-d H:i:s');
        return $ticket->WorkLogs()->filter('Created:GreaterThan', $threshold)->count() === 0;
    }
}
