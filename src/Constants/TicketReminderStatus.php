<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Constant;

/**
 * Persistence states for individual reminder deliveries.
 *
 * @package Clesson\TicketSystem
 * @subpackage Constant
 */
final class TicketReminderStatus
{
    /** Exclusive claim is active or transport is in progress. */
    public const RESERVED = 'reserved';
    /** Provider accepted the handoff. */
    public const SENT = 'sent';
    /** Definite pre-transport failure that can be retried. */
    public const FAILED = 'failed';
    /** Transport may have accepted the message; retries are delayed. */
    public const UNKNOWN = 'unknown';
}
