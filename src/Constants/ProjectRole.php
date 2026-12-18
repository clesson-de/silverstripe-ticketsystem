<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Constant;

/**
 * Available project member roles.
 *
 * @package Clesson\TicketSystem
 * @subpackage Constant
 */
class ProjectRole
{
    /** Manages the project and may close its tickets. */
    public const PROJECT_ADMIN = 'project_admin';

    /** Leads the project and may close its tickets. */
    public const PROJECT_LEAD = 'project_lead';

    /** Works on the tickets of the project. */
    public const MEMBER = 'member';

    /** Customer with access to the project. */
    public const CLIENT = 'client';

    /**
     * Returns all roles as an associative array of value => translated label.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::PROJECT_ADMIN => _t(__CLASS__ . '.PROJECT_ADMIN', 'Project admin'),
            self::PROJECT_LEAD  => _t(__CLASS__ . '.PROJECT_LEAD', 'Project lead'),
            self::MEMBER        => _t(__CLASS__ . '.MEMBER', 'Member'),
            self::CLIENT        => _t(__CLASS__ . '.CLIENT', 'Client'),
        ];
    }

    /**
     * Returns the translated label for a given role value.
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

