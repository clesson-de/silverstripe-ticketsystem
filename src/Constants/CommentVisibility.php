<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Constant;

/**
 * Who may read a comment, as chosen in the CMS. The record stores it in TicketComment.CustomerVisible.
 *
 * @package Clesson\TicketSystem
 * @subpackage Constant
 */
class CommentVisibility
{
    /** Only the project team reads the comment. */
    public const INTERNAL = 'internal';

    /** The customers of the project read the comment as well. */
    public const CUSTOMER = 'customer';

    /**
     * Returns all values with their translated labels.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::INTERNAL => _t(__CLASS__ . '.INTERNAL', 'Internal, only for the team'),
            self::CUSTOMER => _t(__CLASS__ . '.CUSTOMER', 'To the customer'),
        ];
    }

    /**
     * Returns the translated label of a value.
     *
     * @param mixed $value
     * @return string
     */
    public static function label(mixed $value): string
    {
        return self::options()[(string) $value] ?? (string) $value;
    }
}
