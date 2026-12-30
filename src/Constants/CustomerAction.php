<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Constant;

/**
 * What a customer can do in a project besides reading, see {@see \Clesson\TicketSystem\Service\CustomerAccess}.
 *
 * @package Clesson\TicketSystem
 * @subpackage Constant
 */
class CustomerAction
{
    /** Create tickets, edit and close the own ones, and open finished ones again. */
    public const CREATE = 'create';

    /** Write comments and edit the own ones. */
    public const COMMENT = 'comment';

    /** Approve finished work or send it back. */
    public const APPROVE = 'approve';

    /**
     * Returns all actions as an associative array of value => translated label.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::CREATE => _t(__CLASS__ . '.CREATE', 'Create tickets'),
            self::COMMENT => _t(__CLASS__ . '.COMMENT', 'Write comments'),
            self::APPROVE => _t(__CLASS__ . '.APPROVE', 'Approve finished work'),
        ];
    }

    /**
     * Returns the translated label for a given action.
     *
     * @param mixed $value
     * @return string
     */
    public static function label(mixed $value): string
    {
        return self::options()[(string) $value] ?? (string) $value;
    }
}
