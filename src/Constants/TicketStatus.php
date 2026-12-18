<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Constant;

/**
 * Available ticket statuses.
 *
 * @package Clesson\TicketSystem
 * @subpackage Constant
 */
class TicketStatus
{
    /** Created, work has not started yet. */
    public const OPEN = 'open';

    /** Somebody is working on the ticket. */
    public const IN_PROGRESS = 'in_progress';

    /** Work is finished and waits for a check. */
    public const IN_REVIEW = 'in_review';

    /** Work is completed, the ticket can be closed. */
    public const DONE = 'done';

    /** Finally closed, no further work is expected. */
    public const CLOSED = 'closed';

    /**
     * Returns all statuses as an associative array of value => translated label.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::OPEN        => _t(__CLASS__ . '.OPEN', 'Open'),
            self::IN_PROGRESS => _t(__CLASS__ . '.IN_PROGRESS', 'In progress'),
            self::IN_REVIEW   => _t(__CLASS__ . '.IN_REVIEW', 'In review'),
            self::DONE        => _t(__CLASS__ . '.DONE', 'Done'),
            self::CLOSED      => _t(__CLASS__ . '.CLOSED', 'Closed'),
        ];
    }

    /**
     * Returns the translated label for a given status value.
     *
     * @param mixed $value
     * @return string
     */
    public static function label(mixed $value): string
    {
        $options = self::options();
        return isset($options[$value]) ? $options[$value] : (string) $value;
    }
}

