<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Constant;

/**
 * Available ticket priorities.
 *
 * @package Clesson\TicketSystem
 * @subpackage Constant
 */
class TicketPriority
{
    /** Default priority, handled in the regular order. */
    public const NORMAL = 'normal';

    /** Should be handled before tickets with normal priority. */
    public const HIGH = 'high';

    /** Needs immediate attention. */
    public const CRITICAL = 'critical';

    /**
     * Returns all priorities as an associative array of value => translated label.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::NORMAL   => _t(__CLASS__ . '.NORMAL', 'Normal'),
            self::HIGH     => _t(__CLASS__ . '.HIGH', 'High'),
            self::CRITICAL => _t(__CLASS__ . '.CRITICAL', 'Critical'),
        ];
    }

    /**
     * Returns the translated label for a given priority value.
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

