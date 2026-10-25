<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\TicketReminderOutcome;
use Clesson\TicketSystem\Constant\TicketReminderStatus;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketReminderDelivery;
use DateTimeImmutable;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\ORM\Connect\DatabaseException;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\Security\Member;
use InvalidArgumentException;

/**
 * Acquires database-conditional reminder claims and records transport outcomes.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
final class TicketReminderDeliveryRepository
{
    /**
     * Atomically reserves a reminder tuple or returns null when it is not eligible.
     *
     * @param Ticket $ticket
     * @param Member $member
     * @param string $reason
     * @param string $episode
     * @param DateTimeImmutable $now
     * @param int $cooldownHours
     * @param int $leaseMinutes
     * @return array{id: int, token: string}|null
     */
    public function claim(
        Ticket $ticket,
        Member $member,
        string $reason,
        string $episode,
        DateTimeImmutable $now,
        int $cooldownHours,
        int $leaseMinutes
    ): ?array {
        $delivery = $this->findDelivery($ticket, $member, $reason, $episode);
        if (!$delivery) {
            return $this->createClaim($ticket, $member, $reason, $episode, $now);
        }
        $this->expireInterruptedClaim($delivery, $now, $cooldownHours, $leaseMinutes);
        return $this->reclaim($delivery, $now);
    }

    /**
     * Records accepted, known-failed, or uncertain dispatch with token protection.
     *
     * @param array{id: int, token: string} $claim
     * @param string $outcome
     * @param string $diagnostic
     * @param DateTimeImmutable $now
     * @param int $cooldownHours
     * @return bool
     */
    public function finish(
        array $claim,
        string $outcome,
        string $diagnostic,
        DateTimeImmutable $now,
        int $cooldownHours
    ): bool {
        $diagnostic = mb_substr($diagnostic, 0, 255);
        $values = ['Diagnostic' => $diagnostic];
        if ($outcome === TicketReminderOutcome::SENT) {
            $values['Status'] = TicketReminderStatus::SENT;
            $values['SentAt'] = $now->format('Y-m-d H:i:s');
            $values['NextEligibleAt'] = $now->modify('+' . $cooldownHours . ' hours')->format('Y-m-d H:i:s');
        } elseif ($outcome === TicketReminderOutcome::UNKNOWN) {
            $values['Status'] = TicketReminderStatus::UNKNOWN;
            $values['NextEligibleAt'] = $now->modify('+' . $cooldownHours . ' hours')->format('Y-m-d H:i:s');
        } elseif ($outcome === TicketReminderOutcome::FAILED) {
            $values['Status'] = TicketReminderStatus::FAILED;
            $values['NextEligibleAt'] = null;
        } else {
            throw new InvalidArgumentException('Suppressed reminders cannot be recorded as a transport outcome.');
        }

        return $this->updateClaim($claim, $values, TicketReminderStatus::RESERVED);
    }

    /**
     * Creates the first reservation and recognizes a competing unique insert.
     *
     * @return array{id: int, token: string}|null
     */
    private function createClaim(
        Ticket $ticket,
        Member $member,
        string $reason,
        string $episode,
        DateTimeImmutable $now
    ): ?array {
        $token = bin2hex(random_bytes(32));
        $delivery = TicketReminderDelivery::create();
        $delivery->TicketID = $ticket->ID;
        $delivery->MemberID = $member->ID;
        $delivery->Reason = $reason;
        $delivery->Episode = $episode;
        $delivery->Status = TicketReminderStatus::RESERVED;
        $delivery->ClaimToken = $token;
        $delivery->ClaimedAt = $now->format('Y-m-d H:i:s');
        $delivery->AttemptCount = 1;
        try {
            $delivery->write();
            return ['id' => (int) $delivery->ID, 'token' => $token];
        } catch (DatabaseException|ValidationException $exception) {
            if ($this->findDelivery($ticket, $member, $reason, $episode)) {
                return null;
            }
            throw $exception;
        }
    }

    /**
     * Reclaims safe failures or expired cooldowns using a conditional update.
     *
     * @return array{id: int, token: string}|null
     */
    private function reclaim(TicketReminderDelivery $delivery, DateTimeImmutable $now): ?array
    {
        $status = (string) $delivery->Status;
        if (
            $status === TicketReminderStatus::RESERVED
            || ($status !== TicketReminderStatus::FAILED
                && !$this->cooldownHasExpired($delivery, $now))
        ) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        $condition = $status === TicketReminderStatus::FAILED
            ? $this->identifier('Status') . ' = ?'
            : $this->identifier('Status') . ' IN (?, ?) AND '
                . $this->identifier('NextEligibleAt') . ' <= ?';
        $parameters = $status === TicketReminderStatus::FAILED
            ? [TicketReminderStatus::FAILED]
            : [TicketReminderStatus::SENT, TicketReminderStatus::UNKNOWN, $now->format('Y-m-d H:i:s')];
        $claimed = $this->atomicReclaim((int) $delivery->ID, $token, $now, $condition, $parameters);
        return $claimed ? ['id' => (int) $delivery->ID, 'token' => $token] : null;
    }

    /**
     * Converts an interrupted transport reservation to uncertain for a full cooldown.
     */
    private function expireInterruptedClaim(
        TicketReminderDelivery $delivery,
        DateTimeImmutable $now,
        int $cooldownHours,
        int $leaseMinutes
    ): void {
        if ($delivery->Status !== TicketReminderStatus::RESERVED) {
            return;
        }
        $expiredBefore = $now->modify('-' . $leaseMinutes . ' minutes')->format('Y-m-d H:i:s');
        $this->updateClaim(
            ['id' => (int) $delivery->ID, 'token' => (string) $delivery->ClaimToken],
            [
                'Status' => TicketReminderStatus::UNKNOWN,
                'Diagnostic' => 'Interrupted reservation; transport outcome is uncertain.',
                'NextEligibleAt' => $now->modify('+' . $cooldownHours . ' hours')->format('Y-m-d H:i:s'),
            ],
            TicketReminderStatus::RESERVED,
            $this->identifier('ClaimedAt') . ' < ?',
            [$expiredBefore]
        );
    }

    /**
     * Returns whether a sent or uncertain claim has passed its cooldown.
     */
    private function cooldownHasExpired(TicketReminderDelivery $delivery, DateTimeImmutable $now): bool
    {
        return in_array($delivery->Status, [TicketReminderStatus::SENT, TicketReminderStatus::UNKNOWN], true)
            && $delivery->NextEligibleAt
            && new DateTimeImmutable((string) $delivery->NextEligibleAt) <= $now;
    }

    /**
     * Creates a new exclusive reservation with a conditional status update.
     *
     * @param list<mixed> $parameters
     */
    private function atomicReclaim(
        int $deliveryID,
        string $token,
        DateTimeImmutable $now,
        string $condition,
        array $parameters
    ): bool {
        DB::prepared_query(
            'UPDATE ' . $this->quotedTable()
            . ' SET ' . $this->identifier('Status') . ' = ?, '
            . $this->identifier('ClaimToken') . ' = ?, '
            . $this->identifier('ClaimedAt') . ' = ?, '
            . $this->identifier('AttemptCount') . ' = ' . $this->identifier('AttemptCount') . ' + 1, '
            . $this->identifier('Diagnostic') . ' = ?'
            . ' WHERE ' . $this->identifier('ID') . ' = ? AND (' . $condition . ')',
            [
                TicketReminderStatus::RESERVED,
                $token,
                $now->format('Y-m-d H:i:s'),
                '',
                $deliveryID,
                ...$parameters,
            ]
        );
        return DB::affected_rows() === 1;
    }

    /**
     * Executes one token-conditional transition from a reserved claim.
     *
     * @param array{id: int, token: string} $claim
     * @param array<string, string|null> $values
     * @param list<mixed> $parameters
     */
    private function updateClaim(
        array $claim,
        array $values,
        string $expectedStatus,
        string $condition = '',
        array $parameters = []
    ): bool {
        $sets = [];
        $valuesToBind = [];
        foreach ($values as $field => $value) {
            $sets[] = $this->identifier($field) . ' = ?';
            $valuesToBind[] = $value;
        }
        $where = $this->identifier('ID') . ' = ? AND '
            . $this->identifier('ClaimToken') . ' = ? AND '
            . $this->identifier('Status') . ' = ?';
        array_push($valuesToBind, $claim['id'], $claim['token'], $expectedStatus);
        if ($condition !== '') {
            $where .= ' AND (' . $condition . ')';
            array_push($valuesToBind, ...$parameters);
        }
        DB::prepared_query(
            'UPDATE ' . $this->quotedTable() . ' SET ' . implode(', ', $sets) . ' WHERE ' . $where,
            $valuesToBind
        );
        return DB::affected_rows() === 1;
    }

    /**
     * Loads the unique tuple without reusing a cached result.
     */
    private function findDelivery(
        Ticket $ticket,
        Member $member,
        string $reason,
        string $episode
    ): ?TicketReminderDelivery {
        return TicketReminderDelivery::get()->setUseCache(false)->filter([
            'TicketID' => $ticket->ID,
            'MemberID' => $member->ID,
            'Reason' => $reason,
            'Episode' => $episode,
        ])->first();
    }

    /**
     * Returns the quoted table name for conditional SQL updates.
     */
    private function quotedTable(): string
    {
        return $this->identifier(DataObject::getSchema()->tableName(TicketReminderDelivery::class));
    }

    /**
     * Uses the active database driver's identifier quoting.
     */
    private function identifier(string $identifier): string
    {
        return DB::get_conn()->escapeIdentifier($identifier);
    }
}
