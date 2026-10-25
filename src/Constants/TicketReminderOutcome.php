<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Constant;

/**
 * Outcomes returned by tracked reminder dispatch.
 *
 * @package Clesson\TicketSystem
 * @subpackage Constant
 */
final class TicketReminderOutcome
{
    /** The configured provider returned normally. */
    public const SENT = 'sent';
    /** A known failure occurred before provider handoff. */
    public const FAILED = 'failed';
    /** Provider handoff outcome could not be established. */
    public const UNKNOWN = 'uncertain';
    /** Access or preference changed before dispatch. */
    public const SUPPRESSED = 'suppressed';
}
