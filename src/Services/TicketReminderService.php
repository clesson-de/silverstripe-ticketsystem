<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\ProjectRole;
use Clesson\TicketSystem\Constant\TicketPriority;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketLog;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Member;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Service that checks tickets for overdue conditions and sends notifications.
 *
 * Performs two checks:
 * 1. Tickets (not CLOSED) whose DueDate has passed → notifies author + project leads.
 * 2. Tickets still OPEN whose StartDate has passed → notifies assignee + author.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
class TicketReminderService
{
    use Injectable;

    /**
     * Returns the base ticket list excluding archived tickets.
     *
     * @return \SilverStripe\ORM\DataList
     */
    private function activeTickets(): \SilverStripe\ORM\DataList
    {
        return Ticket::get()->filter('ArchivedAt', null);
    }

    /**
     * Runs all reminder checks and returns success/failure.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return bool
     */
    public function run(InputInterface $input, OutputInterface $output): bool
    {
        $overdue = $this->checkOverdueTickets($output);
        $stale = $this->checkStaleOpenTickets($output);
        $escalated = $this->checkSlaEscalation($output);
        $autoClosed = $this->autoCloseTickets($output);
        $worklogReminders = $this->checkWorklogReminders($output);
        $priorityEscalated = $this->escalatePriorityByDeadline($output);
        $inactive = $this->checkInactiveTickets($output);

        $output->writeln(
            '<info>Done. Overdue: ' . $overdue
            . ', stale open: ' . $stale
            . ', SLA escalated: ' . $escalated
            . ', auto-closed: ' . $autoClosed
            . ', worklog reminders: ' . $worklogReminders
            . ', priority escalated: ' . $priorityEscalated
            . ', inactive reminders: ' . $inactive
            . '</info>'
        );

        return true;
    }

    /**
     * Checks tickets whose DueDate has passed and status is not CLOSED.
     *
     * @param OutputInterface $output
     * @return int Number of tickets found
     */
    private function checkOverdueTickets(OutputInterface $output): int
    {
        $today = DBDatetime::now()->Format('y-MM-dd');

        $tickets = $this->activeTickets()->filter([
            'DueDate:LessThan' => $today,
            'Status:not'       => TicketStatus::CLOSED,
        ])->exclude('DueDate', null);

        $count = 0;

        foreach ($tickets as $ticket) {
            $recipients = $this->collectOverdueRecipients($ticket);

            if (empty($recipients)) {
                continue;
            }

            $this->sendOverdueNotification($ticket, $recipients);
            $count++;
        }

        $output->writeln('<comment>Overdue tickets notified: ' . $count . '</comment>');

        return $count;
    }

    /**
     * Checks tickets that are still OPEN but whose StartDate has passed.
     *
     * @param OutputInterface $output
     * @return int Number of tickets found
     */
    private function checkStaleOpenTickets(OutputInterface $output): int
    {
        $today = DBDatetime::now()->Format('y-MM-dd');

        $tickets = $this->activeTickets()->filter([
            'StartDate:LessThan' => $today,
            'Status'             => TicketStatus::OPEN,
        ])->exclude('StartDate', null);

        $count = 0;

        foreach ($tickets as $ticket) {
            $recipients = $this->collectStaleRecipients($ticket);

            if (empty($recipients)) {
                continue;
            }

            $this->sendStaleNotification($ticket, $recipients);
            $count++;
        }

        $output->writeln('<comment>Stale open tickets notified: ' . $count . '</comment>');

        return $count;
    }

    /**
     * Collects author and project leads for overdue notification.
     *
     * @param Ticket $ticket
     * @return array<Member>
     */
    private function collectOverdueRecipients(Ticket $ticket): array
    {
        $recipients = [];
        $seen = [];

        $author = $ticket->Author();
        if ($author && $author->exists()) {
            if ($this->isMemberNotifiable((int) $author->ID, (int) $ticket->ProjectID, 'NotifyOnOverdue')) {
                $recipients[] = $author;
            }
            $seen[$author->ID] = true;
        }

        if (!$ticket->ProjectID) {
            return $recipients;
        }

        $leads = ProjectMember::get()->filter([
            'ProjectID' => $ticket->ProjectID,
            'Role'      => [ProjectRole::PROJECT_ADMIN, ProjectRole::PROJECT_LEAD],
        ]);

        foreach ($leads as $pm) {
            $member = $pm->Member();
            if ($member && $member->exists() && !isset($seen[$member->ID])) {
                if ($pm->NotifyOnOverdue) {
                    $recipients[] = $member;
                }
                $seen[$member->ID] = true;
            }
        }

        return $recipients;
    }

    /**
     * Collects assignee and author for stale open ticket notification.
     *
     * @param Ticket $ticket
     * @return array<Member>
     */
    private function collectStaleRecipients(Ticket $ticket): array
    {
        $recipients = [];
        $seen = [];

        $assignee = $ticket->Assignee();
        if ($assignee && $assignee->exists()) {
            if ($this->isMemberNotifiable((int) $assignee->ID, (int) $ticket->ProjectID, 'NotifyOnOverdue')) {
                $recipients[] = $assignee;
            }
            $seen[$assignee->ID] = true;
        }

        $author = $ticket->Author();
        if ($author && $author->exists() && !isset($seen[$author->ID])) {
            if ($this->isMemberNotifiable((int) $author->ID, (int) $ticket->ProjectID, 'NotifyOnOverdue')) {
                $recipients[] = $author;
            }
        }

        return $recipients;
    }

    /**
     * Sends overdue notification via the NotificationFacade.
     *
     * @param Ticket $ticket
     * @param array<Member> $recipients
     * @return void
     */
    private function sendOverdueNotification(Ticket $ticket, array $recipients): void
    {
        $ticketNumber = $ticket->TicketNumber;
        $summary = $ticket->Summary;
        $dueDate = $ticket->dbObject('DueDate')->Nice();

        NotificationFacade::create()->sendLocalizedWarning(
            $recipients,
            function (Member $recipient) use ($ticketNumber, $summary, $dueDate): array {
                $subject = _t(
                    Ticket::class . '.OVERDUE_SUBJECT',
                    'Ticket overdue: {ticket}',
                    ['ticket' => $ticketNumber]
                );

                $body = _t(
                    Ticket::class . '.OVERDUE_BODY',
                    'Hello {firstname}, the ticket {ticket} "{summary}" was due on {dueDate} and is still not closed.',
                    [
                        'firstname' => $recipient->FirstName,
                        'ticket'    => $ticketNumber,
                        'summary'   => $summary,
                        'dueDate'   => $dueDate,
                    ]
                );

                return [$subject, $body];
            }
        );
    }

    /**
     * Sends stale open ticket notification via the NotificationFacade.
     *
     * @param Ticket $ticket
     * @param array<Member> $recipients
     * @return void
     */
    private function sendStaleNotification(Ticket $ticket, array $recipients): void
    {
        $ticketNumber = $ticket->TicketNumber;
        $summary = $ticket->Summary;
        $startDate = $ticket->dbObject('StartDate')->Nice();

        NotificationFacade::create()->sendLocalizedInfo(
            $recipients,
            function (Member $recipient) use ($ticketNumber, $summary, $startDate): array {
                $subject = _t(
                    Ticket::class . '.STALE_SUBJECT',
                    'Ticket still open: {ticket}',
                    ['ticket' => $ticketNumber]
                );

                $body = _t(
                    Ticket::class . '.STALE_BODY',
                    'Hello {firstname}, the ticket {ticket} "{summary}" has a start date of {startDate} but is still in status "Open".',
                    [
                        'firstname' => $recipient->FirstName,
                        'ticket'    => $ticketNumber,
                        'summary'   => $summary,
                        'startDate' => $startDate,
                    ]
                );

                return [$subject, $body];
            }
        );
    }

    /**
     * Checks tickets in "In Progress" that have not been edited within the project's SLA days.
     *
     * @param OutputInterface $output
     * @return int Number of tickets escalated
     */
    private function checkSlaEscalation(OutputInterface $output): int
    {
        $projects = Project::get()->filter('SlaEscalationDays:GreaterThan', 0);
        $count = 0;

        foreach ($projects as $project) {
            $threshold = date('Y-m-d H:i:s', strtotime('-' . $project->SlaEscalationDays . ' days'));

            $tickets = $this->activeTickets()->filter([
                'ProjectID'           => $project->ID,
                'Status'              => TicketStatus::IN_PROGRESS,
                'LastEdited:LessThan' => $threshold,
            ]);

            foreach ($tickets as $ticket) {
                $recipients = $this->collectProjectLeads($ticket);

                if (empty($recipients)) {
                    continue;
                }

                $this->sendSlaEscalationNotification($ticket, $recipients, $project->SlaEscalationDays);
                $count++;
            }
        }

        $output->writeln('<comment>SLA escalation tickets notified: ' . $count . '</comment>');

        return $count;
    }

    /**
     * Automatically closes tickets in "Done" status that have exceeded the project's auto-close days.
     *
     * @param OutputInterface $output
     * @return int Number of tickets auto-closed
     */
    private function autoCloseTickets(OutputInterface $output): int
    {
        $projects = Project::get()->filter('AutoCloseDays:GreaterThan', 0);
        $count = 0;

        foreach ($projects as $project) {
            $threshold = date('Y-m-d H:i:s', strtotime('-' . $project->AutoCloseDays . ' days'));

            $tickets = $this->activeTickets()->filter([
                'ProjectID'           => $project->ID,
                'Status'              => TicketStatus::DONE,
                'LastEdited:LessThan' => $threshold,
            ]);

            foreach ($tickets as $ticket) {
                $ticket->Status = TicketStatus::CLOSED;
                $ticket->write();
                TicketLog::log($ticket, 'AUTO_CLOSED');
                $count++;
            }
        }

        $output->writeln('<comment>Tickets auto-closed: ' . $count . '</comment>');

        return $count;
    }

    /**
     * Sends reminders to assignees who have active tickets but no work logs in the past 7 days.
     *
     * @param OutputInterface $output
     * @return int Number of reminders sent
     */
    private function checkWorklogReminders(OutputInterface $output): int
    {
        $sevenDaysAgo = date('Y-m-d H:i:s', strtotime('-7 days'));

        $activeTickets = $this->activeTickets()->filter([
            'Status'      => [TicketStatus::IN_PROGRESS, TicketStatus::IN_REVIEW],
            'AssigneeID:GreaterThan' => 0,
        ]);

        $assigneeTickets = [];

        foreach ($activeTickets as $ticket) {
            $recentLogs = $ticket->WorkLogs()->filter('Created:GreaterThan', $sevenDaysAgo);

            if ($recentLogs->count() > 0) {
                continue;
            }

            $assigneeID = (int) $ticket->AssigneeID;

            if (!$this->isMemberNotifiable($assigneeID, (int) $ticket->ProjectID, 'NotifyOnWorklogReminder')) {
                continue;
            }

            if (!isset($assigneeTickets[$assigneeID])) {
                $assigneeTickets[$assigneeID] = [];
            }

            $assigneeTickets[$assigneeID][] = $ticket;
        }

        $count = 0;

        foreach ($assigneeTickets as $memberID => $tickets) {
            $member = Member::get()->byID($memberID);

            if (!$member || !$member->exists()) {
                continue;
            }

            $this->sendWorklogReminderNotification($member, $tickets);
            $count++;
        }

        $output->writeln('<comment>Worklog reminders sent: ' . $count . '</comment>');

        return $count;
    }

    /**
     * Collects project leads/admins for a ticket's project.
     *
     * @param Ticket $ticket
     * @return array<Member>
     */
    private function collectProjectLeads(Ticket $ticket): array
    {
        if (!$ticket->ProjectID) {
            return [];
        }

        $leads = ProjectMember::get()->filter([
            'ProjectID' => $ticket->ProjectID,
            'Role'      => [ProjectRole::PROJECT_ADMIN, ProjectRole::PROJECT_LEAD],
        ]);

        $recipients = [];

        foreach ($leads as $pm) {
            $member = $pm->Member();
            if ($member && $member->exists() && $pm->NotifyOnSlaEscalation) {
                $recipients[] = $member;
            }
        }

        return $recipients;
    }

    /**
     * Sends SLA escalation notification to project leads.
     *
     * @param Ticket $ticket
     * @param array<Member> $recipients
     * @param int $days
     * @return void
     */
    private function sendSlaEscalationNotification(Ticket $ticket, array $recipients, int $days): void
    {
        $ticketNumber = $ticket->TicketNumber;
        $summary = $ticket->Summary;

        NotificationFacade::create()->sendLocalizedWarning(
            $recipients,
            function (Member $recipient) use ($ticketNumber, $summary, $days): array {
                $subject = _t(
                    Ticket::class . '.SLA_ESCALATION_SUBJECT',
                    'SLA escalation: {ticket}',
                    ['ticket' => $ticketNumber]
                );

                $body = _t(
                    Ticket::class . '.SLA_ESCALATION_BODY',
                    'Hello {firstname}, the ticket {ticket} "{summary}" has been in progress for more than {days} days without activity.',
                    [
                        'firstname' => $recipient->FirstName,
                        'ticket'    => $ticketNumber,
                        'summary'   => $summary,
                        'days'      => $days,
                    ]
                );

                return [$subject, $body];
            }
        );
    }

    /**
     * Sends a worklog reminder notification to an assignee for tickets without recent work logs.
     *
     * @param Member $member
     * @param array<Ticket> $tickets
     * @return void
     */
    private function sendWorklogReminderNotification(Member $member, array $tickets): void
    {
        $ticketList = implode(', ', array_map(
            fn(Ticket $t): string => $t->TicketNumber . ' "' . $t->Summary . '"',
            $tickets
        ));

        NotificationFacade::create()->sendLocalizedInfo(
            [$member],
            function (Member $recipient) use ($ticketList): array {
                $subject = _t(
                    Ticket::class . '.WORKLOG_REMINDER_SUBJECT',
                    'Work log reminder'
                );

                $body = _t(
                    Ticket::class . '.WORKLOG_REMINDER_BODY',
                    'Hello {firstname}, the following tickets have had no work logged in the past 7 days: {tickets}',
                    [
                        'firstname' => $recipient->FirstName,
                        'tickets'   => $ticketList,
                    ]
                );

                return [$subject, $body];
            }
        );
    }

    /**
     * Checks if a member has the given notification setting enabled for a project.
     *
     * @param int $memberID
     * @param int $projectID
     * @param string $settingField
     * @return bool
     */
    private function isMemberNotifiable(int $memberID, int $projectID, string $settingField): bool
    {
        if ($projectID <= 0 || $memberID <= 0) {
            return true;
        }

        $membership = ProjectMember::get()->filter([
            'ProjectID' => $projectID,
            'MemberID'  => $memberID,
        ])->first();

        if (!$membership) {
            return true;
        }

        return (bool) $membership->$settingField;
    }

    /**
     * Checks for tickets without a due date that have not been edited for a long time.
     *
     * The threshold is configured in TicketSystemConfig::InactiveThresholdDays.
     * If the value is 0, this check is skipped.
     *
     * Conditions:
     * - Status is not CLOSED or DONE
     * - DueDate is empty
     * - StartDate is empty or in the past
     * - LastEdited is older than the configured threshold
     *
     * Notifies the ticket author.
     *
     * @param OutputInterface $output
     * @return int Number of reminders sent
     */
    private function checkInactiveTickets(OutputInterface $output): int
    {
        $config = TicketSystemConfig::currentRecord();
        $thresholdDays = (int) $config->InactiveThresholdDays;

        if ($thresholdDays <= 0) {
            $output->writeln('<comment>Inactive ticket check disabled (threshold = 0).</comment>');
            return 0;
        }

        $threshold = date('Y-m-d H:i:s', strtotime('-' . $thresholdDays . ' days'));
        $today = DBDatetime::now()->Format('y-MM-dd');

        $tickets = $this->activeTickets()->filter([
            'Status'              => [TicketStatus::OPEN, TicketStatus::IN_PROGRESS, TicketStatus::IN_REVIEW],
            'LastEdited:LessThan' => $threshold,
            'DueDate'             => null,
        ])->filterAny([
            'StartDate'            => null,
            'StartDate:LessThan'   => $today,
        ]);

        $count = 0;

        foreach ($tickets as $ticket) {
            $author = $ticket->Author();

            if (!$author || !$author->exists()) {
                continue;
            }

            if (!$this->isMemberNotifiable((int) $author->ID, (int) $ticket->ProjectID, 'NotifyOnOverdue')) {
                continue;
            }

            $this->sendInactiveNotification($ticket, $author, $thresholdDays);
            $count++;
        }

        $output->writeln('<comment>Inactive ticket reminders sent: ' . $count . '</comment>');

        return $count;
    }

    /**
     * Sends an inactive ticket reminder to the author.
     *
     * @param Ticket $ticket
     * @param Member $author
     * @param int $days
     * @return void
     */
    private function sendInactiveNotification(Ticket $ticket, Member $author, int $days): void
    {
        $ticketNumber = $ticket->TicketNumber;
        $summary = $ticket->Summary;

        NotificationFacade::create()->sendLocalizedInfo(
            [$author],
            function (Member $recipient) use ($ticketNumber, $summary, $days): array {
                $subject = _t(
                    Ticket::class . '.INACTIVE_SUBJECT',
                    'Ticket inactive: {ticket}',
                    ['ticket' => $ticketNumber]
                );

                $body = _t(
                    Ticket::class . '.INACTIVE_BODY',
                    'Hello {firstname}, the ticket {ticket} "{summary}" has not been updated in {days} days and is still open.',
                    [
                        'firstname' => $recipient->FirstName,
                        'ticket'    => $ticketNumber,
                        'summary'   => $summary,
                        'days'      => $days,
                    ]
                );

                return [$subject, $body];
            }
        );
    }

    /**
     * Minutes per working day (8 hours).
     */
    private const MINUTES_PER_WORK_DAY = 480;

    /**
     * Escalates priority of tickets whose remaining work exceeds available working time until due date.
     *
     * Normal → High, High → Critical. Already critical tickets are not changed.
     *
     * @param OutputInterface $output
     * @return int Number of tickets escalated
     */
    private function escalatePriorityByDeadline(OutputInterface $output): int
    {
        $tickets = $this->activeTickets()->filter([
            'Status' => [TicketStatus::OPEN, TicketStatus::IN_PROGRESS, TicketStatus::IN_REVIEW],
            'Priority:not' => TicketPriority::CRITICAL,
            'OriginalEstimateMinutes:GreaterThan' => 0,
        ])->exclude('DueDate', null);

        $count = 0;

        foreach ($tickets as $ticket) {
            if ($this->shouldEscalatePriority($ticket)) {
                $ticket->Priority = $this->getNextPriority($ticket->Priority);
                $ticket->write();
                $count++;
            }
        }

        $output->writeln('<comment>Priority escalated by deadline: ' . $count . '</comment>');

        return $count;
    }

    /**
     * Determines whether a ticket's priority should be escalated.
     *
     * @param Ticket $ticket
     * @return bool
     */
    private function shouldEscalatePriority(Ticket $ticket): bool
    {
        $remainingMinutes = (int) $ticket->OriginalEstimateMinutes - $ticket->getTotalTimeSpentMinutes();

        if ($remainingMinutes <= 0) {
            return false;
        }

        $today = new \DateTime('today');
        $dueDate = new \DateTime($ticket->DueDate);

        if ($dueDate <= $today) {
            return true;
        }

        $availableWorkDays = $this->countWorkingDays($today, $dueDate);
        $availableMinutes = $availableWorkDays * self::MINUTES_PER_WORK_DAY;

        return $remainingMinutes > $availableMinutes;
    }

    /**
     * Returns the next higher priority level.
     *
     * @param string $currentPriority
     * @return string
     */
    private function getNextPriority(string $currentPriority): string
    {
        return match ($currentPriority) {
            TicketPriority::NORMAL => TicketPriority::HIGH,
            TicketPriority::HIGH   => TicketPriority::CRITICAL,
            default                => TicketPriority::CRITICAL,
        };
    }

    /**
     * Counts working days (Mon–Fri) between two dates, excluding the start date.
     *
     * @param \DateTime $start
     * @param \DateTime $end
     * @return int
     */
    private function countWorkingDays(\DateTime $start, \DateTime $end): int
    {
        $workDays = 0;
        $current = clone $start;
        $current->modify('+1 day');

        while ($current <= $end) {
            $dayOfWeek = (int) $current->format('N');

            if ($dayOfWeek <= 5) {
                $workDays++;
            }

            $current->modify('+1 day');
        }

        return $workDays;
    }
}




