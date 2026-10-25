<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\TicketReminderReason;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketReminderState;
use DateTimeImmutable;
use SilverStripe\ORM\Connect\DatabaseException;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\DataObject;

/**
 * Reconciles reason episodes without changing the ticket's LastEdited timestamp.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
final class TicketReminderStateService
{
    /**
     * Synchronizes every reminder reason for a ticket.
     *
     * @param Ticket $ticket
     * @param DateTimeImmutable|null $now
     * @return void
     */
    public function syncTicket(Ticket $ticket, ?DateTimeImmutable $now = null): void
    {
        $now ??= new DateTimeImmutable();
        $activeReasons = TicketReminderEligibility::reasonsFor($ticket, $now);
        foreach (TicketReminderReason::all() as $reason) {
            $this->syncReason($ticket, $reason, in_array($reason, $activeReasons, true));
        }
    }

    /**
     * Returns the active episode identifier for one reminder reason.
     *
     * @param Ticket $ticket
     * @param string $reason
     * @return string|null
     */
    public function activeEpisode(Ticket $ticket, string $reason): ?string
    {
        $state = $this->findState($ticket, $reason);
        return $state && $state->Active ? (string) $state->Episode : null;
    }

    /**
     * Persists one false-to-true, true-to-false, or unchanged transition.
     */
    private function syncReason(Ticket $ticket, string $reason, bool $active): void
    {
        $state = $this->findState($ticket, $reason);
        if (!$state && !$active) {
            return;
        }
        if (!$state) {
            $state = TicketReminderState::create();
            $state->TicketID = $ticket->ID;
            $state->Reason = $reason;
            $state->Episode = bin2hex(random_bytes(16));
            $state->Active = true;
            try {
                $state->write();
            } catch (DatabaseException $exception) {
                if (!$this->findState($ticket, $reason)) {
                    throw $exception;
                }
            }
            return;
        }
        if ((bool) $state->Active === $active) {
            return;
        }

        $episode = $active ? bin2hex(random_bytes(16)) : (string) $state->Episode;
        $connection = DB::get_conn();
        DB::prepared_query(
            'UPDATE ' . $connection->escapeIdentifier(DataObject::getSchema()->tableName(TicketReminderState::class))
            . ' SET ' . $connection->escapeIdentifier('Active') . ' = ?, '
            . $connection->escapeIdentifier('Episode') . ' = ?'
            . ' WHERE ' . $connection->escapeIdentifier('ID') . ' = ? AND '
            . $connection->escapeIdentifier('Active') . ' = ?',
            [$active ? 1 : 0, $episode, $state->ID, $active ? 0 : 1]
        );
    }

    /**
     * Loads the unique state row for a ticket and reason.
     */
    private function findState(Ticket $ticket, string $reason): ?TicketReminderState
    {
        return TicketReminderState::get()->setUseCache(false)->filter([
            'TicketID' => $ticket->ID,
            'Reason' => $reason,
        ])->first();
    }
}
