<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Controller;

use Clesson\TicketSystem\Helper\TicketboardLabels;
use Clesson\TicketSystem\Model\TicketboardPage;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\CMS\Controllers\ContentController;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPResponse_Exception;
use SilverStripe\i18n\i18n;
use SilverStripe\Security\Security;
use SilverStripe\View\Requirements;

/**
 * Controller for the TicketboardPage page type.
 *
 * Loads the required frontend assets and provides the API URL to the template.
 *
 * @package Clesson\TicketSystem
 * @subpackage Controller
 */
class TicketboardPageController extends ContentController
{
    /**
     * Initializes frontend assets.
     *
     * @return void
     */
    protected function init(): void
    {
        parent::init();

        if (!TicketAccessPolicy::hasTicketPermission()) {
            $response = Security::permissionFailure($this);
            throw new HTTPResponse_Exception($response, $response->getStatusCode());
        }

        Requirements::css('clesson-de/silverstripe-ticketsystem:client/ticketboard/dist/ticketboard.css');
        Requirements::javascript('clesson-de/silverstripe-ticketsystem:client/ticketboard/dist/ticketboard.js');
    }

    /**
     * Returns the API URL for the ticketboard component.
     *
     * @return string
     */
    public function getTicketboardApiUrl(): string
    {
        return Director::absoluteURL('ticketboard-api');
    }

    /**
     * Returns the translated texts of the ticketboard as JSON.
     *
     * @return string
     */
    public function getTicketboardLabels(): string
    {
        return TicketboardLabels::toJson();
    }

    /**
     * Returns the current locale, so the API answers in the language of the page.
     *
     * @return string
     */
    public function getTicketboardLocale(): string
    {
        return i18n::get_locale();
    }

    /**
     * Returns the project ID for the ticketboard filter.
     *
     * @return int
     */
    public function getTicketboardProjectId(): int
    {
        /** @var TicketboardPage $page */
        $page = $this->data();

        return (int) $page->ProjectID;
    }
}
