<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Admin;

use Clesson\TicketSystem\Model\TicketSystemConfig;
use SilverStripe\Admin\SingleRecordAdmin;

/**
 * CMS admin interface for the ticket system.
 *
 * Uses SingleRecordAdmin to manage a single TicketSystemConfig record
 * that holds projects and ticket types.
 *
 * @package Clesson\TicketSystem
 * @subpackage Admin
 */
class TicketSystemAdmin extends SingleRecordAdmin
{
    /**
     * @inheritdoc
     */
    private static string $url_segment = 'tickets';

    /**
     * @inheritdoc
     */
    private static string $menu_title = 'Tickets';

    /**
     * @inheritdoc
     */
    private static float $menu_priority = 3;

    /**
     * @inheritdoc
     */
    private static string $menu_icon_class = 'font-icon-checklist';

    /**
     * @inheritdoc
     */
    private static string $model_class = TicketSystemConfig::class;
}

