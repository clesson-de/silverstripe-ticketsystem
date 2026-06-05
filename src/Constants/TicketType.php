<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Constant;

/**
 * Available ticket types.
 *
 * @package Clesson\TicketSystem
 * @subpackage Constant
 */
class TicketType
{
    public const BUG = 'bug';
    public const RELEASE = 'release';
    public const FEATURE = 'feature';
    public const TASK = 'task';
    public const CHANGE_REQUEST = 'change-request';

    /**
     * Returns all ticket types as an associative array of value => translated label.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::BUG            => _t(__CLASS__ . '.BUG', 'Bug'),
            self::RELEASE        => _t(__CLASS__ . '.RELEASE', 'Release'),
            self::FEATURE        => _t(__CLASS__ . '.FEATURE', 'Feature'),
            self::TASK           => _t(__CLASS__ . '.TASK', 'Task'),
            self::CHANGE_REQUEST => _t(__CLASS__ . '.CHANGE_REQUEST', 'Change Request'),
        ];
    }

    /**
     * Returns the translated label for a given ticket type value.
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

