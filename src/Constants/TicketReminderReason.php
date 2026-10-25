<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Constant;

/**
 * Independent reminder predicates tracked as delivery episodes.
 *
 * @package Clesson\TicketSystem
 * @subpackage Constant
 */
final class TicketReminderReason
{
    /** Overdue due-date reason. */
    public const OVERDUE = 'overdue';
    /** Past start date while the ticket remains open. */
    public const STALE_OPEN = 'stale_open';
    /** In-progress ticket beyond its project SLA threshold. */
    public const SLA_ESCALATION = 'sla_escalation';
    /** Ticket has not been edited within the configured inactive threshold. */
    public const INACTIVE = 'inactive';
    /** Active assignment without a worklog in seven days. */
    public const WORKLOG = 'worklog';

    /**
     * Returns every reminder reason.
     *
     * @return array<string>
     */
    public static function all(): array
    {
        return [
            self::OVERDUE,
            self::STALE_OPEN,
            self::SLA_ESCALATION,
            self::INACTIVE,
            self::WORKLOG,
        ];
    }
}
