<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form;

use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Forms\FormField;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\Model\List\SS_List;
use SilverStripe\Security\SecurityToken;
use SilverStripe\View\Requirements;

/**
 * A Kanban board form field that displays tickets grouped by status columns.
 *
 * Supports drag-and-drop status changes via the field's built-in request handler.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form
 */
class KanbanBoardField extends FormField
{
    /**
     * @inheritdoc
     */
    protected $schemaDataType = 'Custom';

    /**
     * @inheritdoc
     */
    protected $inputType = '';

    /**
     * Allowed HTTP actions on this field.
     *
     * @var array<string>
     */
    private static array $allowed_actions = [
        'moveTicket',
    ];

    /**
     * The list of tickets to display.
     */
    private ?SS_List $tickets = null;

    /**
     * The statuses to display as columns. If empty, statuses are derived from the tickets.
     *
     * @var array<string, string>
     */
    private array $statuses = [];

    /**
     * Creates a new KanbanBoardField.
     *
     * @param string $name Field name
     * @param string|null $title Field title
     * @param SS_List|null $tickets List of Ticket objects
     * @param array<string, string> $statuses Associative array of status value => label
     */
    public function __construct(string $name, ?string $title = null, ?SS_List $tickets = null, array $statuses = [])
    {
        parent::__construct($name, $title);

        if ($tickets !== null) {
            $this->tickets = $tickets;
        }

        $this->statuses = $statuses;

        // Suppress the left-side label in the CMS form layout
        $this->setTitle(null);
    }

    /**
     * Sets the ticket list.
     *
     * @param SS_List $tickets
     * @return $this
     */
    public function setTickets(SS_List $tickets): static
    {
        $this->tickets = $tickets;
        return $this;
    }

    /**
     * Returns the ticket list.
     *
     * @return SS_List|null
     */
    public function getTickets(): ?SS_List
    {
        return $this->tickets;
    }

    /**
     * Sets the statuses to display as columns.
     *
     * @param array<string, string> $statuses Associative array of status value => label
     * @return $this
     */
    public function setStatuses(array $statuses): static
    {
        $this->statuses = $statuses;
        return $this;
    }

    /**
     * Returns the statuses to display. If none were set, derives them from the ticket list.
     *
     * @return array<string, string>
     */
    public function getStatuses(): array
    {
        if (!empty($this->statuses)) {
            return $this->statuses;
        }

        if ($this->tickets === null || $this->tickets->count() === 0) {
            return TicketStatus::options();
        }

        $usedStatuses = [];
        $allOptions = TicketStatus::options();

        foreach ($this->tickets as $ticket) {
            $status = $ticket->Status;
            if ($status && !isset($usedStatuses[$status])) {
                $usedStatuses[$status] = $allOptions[$status] ?? TicketStatus::label($status);
            }
        }

        return $usedStatuses;
    }

    /**
     * Returns tickets grouped by status for the template.
     *
     * @return ArrayList
     */
    public function getColumns(): ArrayList
    {
        $statuses = $this->getStatuses();
        $columns = [];

        foreach ($statuses as $statusValue => $statusLabel) {
            $columns[$statusValue] = [
                'label'   => $statusLabel,
                'tickets' => ArrayList::create(),
            ];
        }

        if ($this->tickets !== null) {
            foreach ($this->tickets as $ticket) {
                $status = $ticket->Status;
                if (isset($columns[$status])) {
                    $columns[$status]['tickets']->push($ticket);
                }
            }
        }

        $result = ArrayList::create();

        foreach ($columns as $statusValue => $data) {
            $result->push(ArrayData::create([
                'status'  => $statusValue,
                'label'   => $data['label'],
                'tickets' => $data['tickets'],
            ]));
        }

        return $result;
    }

    /**
     * Handles a ticket move request via AJAX.
     *
     * Expected POST params:
     * - TicketID: int
     * - NewStatus: string
     *
     * @param HTTPRequest $request
     * @return HTTPResponse
     */
    public function moveTicket(HTTPRequest $request): HTTPResponse
    {
        $response = HTTPResponse::create();
        $response->addHeader('Content-Type', 'application/json');

        if (!$request->isPOST()) {
            $response->setStatusCode(405);
            $response->setBody(json_encode(['success' => false, 'message' => 'Method not allowed']));
            return $response;
        }

        if (!SecurityToken::inst()->checkRequest($request)) {
            $response->setStatusCode(403);
            $response->setBody(json_encode(['success' => false, 'message' => 'Invalid security token']));
            return $response;
        }

        $ticketID = (int) $request->postVar('TicketID');
        $newStatus = (string) $request->postVar('NewStatus');

        if ($ticketID <= 0 || $newStatus === '') {
            $response->setStatusCode(400);
            $response->setBody(json_encode(['success' => false, 'message' => 'Missing parameters']));
            return $response;
        }

        $validStatuses = array_keys($this->getStatuses());
        if (!in_array($newStatus, $validStatuses, true)) {
            $response->setStatusCode(400);
            $response->setBody(json_encode([
                'success' => false,
                'message' => _t(__CLASS__ . '.INVALID_STATUS', 'Invalid status'),
            ]));
            return $response;
        }

        $ticket = TicketAccessPolicy::accessibleTickets()->byID($ticketID);

        if ($ticket === null) {
            $response->setStatusCode(404);
            $response->setBody(json_encode([
                'success' => false,
                'message' => _t(__CLASS__ . '.TICKET_NOT_FOUND', 'Ticket not found'),
            ]));
            return $response;
        }

        if (!$ticket->canEdit()) {
            $response->setStatusCode(403);
            $response->setBody(json_encode([
                'success' => false,
                'message' => _t(__CLASS__ . '.NO_PERMISSION', 'No permission to edit this ticket'),
            ]));
            return $response;
        }

        $ticket->Status = $newStatus;
        $ticket->write();

        $response->setBody(json_encode([
            'success'   => true,
            'ticketID'  => $ticket->ID,
            'newStatus' => $newStatus,
        ]));

        return $response;
    }

    /**
     * Renders the field without a label wrapper.
     *
     * @param array $properties
     * @return string
     */
    public function FieldHolder($properties = []): string
    {
        return $this->Field($properties);
    }

    /**
     * Includes required CSS and JS assets and renders the field.
     *
     * @param array $properties
     * @return string
     */
    public function Field($properties = []): string
    {
        Requirements::css('clesson-de/silverstripe-ticketsystem:client/kanban/dist/kanban.css');
        Requirements::javascript('clesson-de/silverstripe-ticketsystem:client/kanban/dist/kanban.js');

        return (string) parent::Field($properties);
    }

    /**
     * Returns the endpoint URL for the moveTicket action.
     *
     * @return string
     */
    public function getMoveTicketLink(): string
    {
        return $this->Link('moveTicket');
    }

    /**
     * Returns the security token value for AJAX requests.
     *
     * @return string
     */
    public function getSecurityToken(): string
    {
        return SecurityToken::inst()->getValue();
    }

    /**
     * Returns the security token name for AJAX requests.
     *
     * @return string
     */
    public function getSecurityTokenName(): string
    {
        return SecurityToken::inst()->getName();
    }

}


