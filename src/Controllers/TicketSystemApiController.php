<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Controller;

use Clesson\TicketSystem\Constant\TicketPriority;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\i18n\i18n;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Security;

/**
 * API controller for the ticket system dashboard panels.
 *
 * Provides endpoints to load panel content as HTML.
 *
 * @package Clesson\TicketSystem
 * @subpackage Controller
 */
class TicketSystemApiController extends Controller
{
    /**
     * @config
     */
    private static array $allowed_actions = [
        'recentTickets',
    ];

    /**
     * @config
     */
    private static array $url_handlers = [
        'recent-tickets' => 'recentTickets',
    ];

    /**
     * Ensures only authenticated users can access this controller.
     *
     * @return void
     */
    protected function init(): void
    {
        parent::init();

        $member = Security::getCurrentUser();

        if (!$member || !TicketAccessPolicy::hasTicketPermission($member)) {
            $this->httpError(403, 'Not logged in.');
        }

        $locale = $member->Locale ?: i18n::get_locale();
        i18n::set_locale($locale);
    }

    /**
     * Returns HTML with the 10 most recently created tickets.
     *
     * @param HTTPRequest $request
     * @return HTTPResponse
     */
    public function recentTickets(HTTPRequest $request): HTTPResponse
    {
        $member = Security::getCurrentUser();
        $limit = min(max((int) ($request->getVar('limit') ?: 10), 1), 50);
        $tickets = TicketAccessPolicy::accessibleTickets($member)
            ->sort('"Created" DESC')
            ->limit($limit);

        $html = $this->buildTimestamp();

        if ($tickets->count() === 0) {
            $html .= '<p style="color:#6c757d;font-style:italic;">'
                . _t(__CLASS__ . '.NO_TICKETS', 'No tickets yet.')
                . '</p>';
        } else {
            $html .= '<table style="width:100%;border-collapse:collapse;">';
            $html .= '<tbody>';

            foreach ($tickets as $ticket) {
                /** @var Ticket $ticket */
                $html .= '<tr style="border-bottom:1px solid #eee;">';

                // Ticket number + summary
                $html .= '<td style="padding:6px 8px;">';
                $html .= '<strong>' . htmlspecialchars((string) $ticket->TicketNumber) . '</strong> ';
                $html .= htmlspecialchars((string) $ticket->Summary);
                $html .= '</td>';

                // Status
                $html .= '<td style="padding:6px 8px;white-space:nowrap;">';
                $html .= htmlspecialchars(TicketStatus::label($ticket->Status));
                $html .= '</td>';

                // Priority
                $html .= '<td style="padding:6px 8px;white-space:nowrap;">';
                $html .= $this->buildPriorityBadge($ticket->Priority);
                $html .= '</td>';

                // Created ago
                $html .= '<td style="padding:6px 8px;color:#6c757d;text-align:right;white-space:nowrap;">';
                $html .= htmlspecialchars(DBDatetime::create_field('Datetime', $ticket->Created)->Ago());
                $html .= '</td>';

                $html .= '</tr>';
            }

            $html .= '</tbody></table>';
        }

        $response = HTTPResponse::create();
        $response->addHeader('Content-Type', 'text/html; charset=utf-8');
        $response->setBody($html);

        return $response;
    }

    /**
     * Builds a priority badge with color.
     *
     * @param string|null $priority
     * @return string
     */
    private function buildPriorityBadge(?string $priority): string
    {
        $colors = [
            TicketPriority::NORMAL   => '#6c757d',
            TicketPriority::HIGH     => '#e67e22',
            TicketPriority::CRITICAL => '#e74c3c',
        ];

        $color = $colors[$priority] ?? '#6c757d';
        $label = htmlspecialchars(TicketPriority::label($priority));

        return '<span style="display:inline-block;padding:2px 8px;border-radius:3px;font-size:0.8em;color:#fff;background:' . $color . ';">'
            . $label
            . '</span>';
    }

    /**
     * Builds a small timestamp line.
     *
     * @return string
     */
    private function buildTimestamp(): string
    {
        return '<div style="font-size:0.75em;color:#aaa;text-align:right;margin-bottom:4px;">'
            . DBDatetime::now()->Nice()
            . '</div>';
    }
}
