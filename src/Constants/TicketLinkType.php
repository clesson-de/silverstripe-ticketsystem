<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Constant;

/**
 * Available link types for ticket-to-ticket relations.
 *
 * @package Clesson\TicketSystem
 * @subpackage Constant
 */
class TicketLinkType
{
    /** Both tickets deal with the same topic. */
    public const RELATES_TO = 'relates_to';

    /** The source ticket prevents work on the target ticket. */
    public const BLOCKS = 'blocks';

    /** The source ticket has to wait for the target ticket. */
    public const IS_BLOCKED_BY = 'is_blocked_by';

    /** The source ticket repeats the target ticket. */
    public const DUPLICATES = 'duplicates';

    /** The target ticket repeats the source ticket. */
    public const IS_DUPLICATED_BY = 'is_duplicated_by';

    /** The target ticket is a part of the source ticket. */
    public const IS_PARENT_OF = 'is_parent_of';

    /** The source ticket is a part of the target ticket. */
    public const IS_CHILD_OF = 'is_child_of';

    /**
     * Returns all link types as an associative array of value => translated label.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::RELATES_TO       => _t(__CLASS__ . '.RELATES_TO', 'relates to'),
            self::BLOCKS           => _t(__CLASS__ . '.BLOCKS', 'blocks'),
            self::IS_BLOCKED_BY    => _t(__CLASS__ . '.IS_BLOCKED_BY', 'is blocked by'),
            self::DUPLICATES       => _t(__CLASS__ . '.DUPLICATES', 'duplicates'),
            self::IS_DUPLICATED_BY => _t(__CLASS__ . '.IS_DUPLICATED_BY', 'is duplicated by'),
            self::IS_PARENT_OF     => _t(__CLASS__ . '.IS_PARENT_OF', 'is parent of'),
            self::IS_CHILD_OF      => _t(__CLASS__ . '.IS_CHILD_OF', 'is child of'),
        ];
    }

    /**
     * Returns the translated label for a given link type value.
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

