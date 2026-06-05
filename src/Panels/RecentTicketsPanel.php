<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Panel;

use Clesson\Silverstripe\Dashboard\Panels\DashboardPanel;
use SilverStripe\Control\Director;

/**
 * Dashboard panel showing the 10 most recently created tickets.
 *
 * @package Clesson\TicketSystem
 * @subpackage Panel
 */
class RecentTicketsPanel extends DashboardPanel
{
    /**
     * Returns the translated panel title.
     *
     * @return string
     */
    public function getTitle(): string
    {
        return _t(__CLASS__ . '.TITLE', 'Recent tickets');
    }

    /**
     * Returns the API endpoint for loading the panel content.
     *
     * @return string
     */
    public function getResourceURL(): string
    {
        return Director::absoluteURL('ticketsystem-api/recent-tickets');
    }

    /**
     * Returns the default width of the panel.
     *
     * @return string
     */
    public function getDefaultWidth(): string
    {
        return 'double';
    }

    /**
     * Returns the default auto-refresh interval in seconds.
     *
     * @return int
     */
    public function getDefaultRefreshInterval(): int
    {
        return 60;
    }
}

