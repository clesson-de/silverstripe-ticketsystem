<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Constant;

/**
 * Permission codes used by the ticket system.
 *
 * @package Clesson\TicketSystem
 * @subpackage Constant
 */
class TicketPermission
{
    /**
     * Full administrative access to the ticket system.
     */
    public const ADMIN = 'TICKET_ADMIN';

    /**
     * Standard user access — can create and edit tickets.
     */
    public const USER = 'TICKET_USER';

    /**
     * Customer access — only tickets of projects in which the member has the role "client".
     */
    public const CUSTOMER = 'TICKET_CUSTOMER';
}

