<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Model\Ticket;
use SilverStripe\Security\Member;

/**
 * Filters explicit notification recipients by ticket access and project settings.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
class TicketNotificationPolicy
{
    /**
     * Returns recipients who can view every referenced ticket and opted into the event.
     *
     * @param Ticket $ticket
     * @param array<Member> $recipients
     * @param string|null $preference
     * @param Ticket|null $relatedTicket
     * @return array<Member>
     */
    public static function eligibleRecipients(
        Ticket $ticket,
        array $recipients,
        ?string $preference = null,
        ?Ticket $relatedTicket = null
    ): array {
        $eligible = [];
        $seen = [];

        foreach ($recipients as $recipient) {
            if (
                !$recipient instanceof Member
                || isset($seen[$recipient->ID])
                || !TicketAccessPolicy::canNotify($ticket, $recipient, $preference)
                || ($relatedTicket && !TicketAccessPolicy::canNotify($relatedTicket, $recipient, $preference))
                || !self::hasPreference($ticket, $recipient, $preference)
            ) {
                continue;
            }

            $eligible[] = $recipient;
            $seen[$recipient->ID] = true;
        }

        return $eligible;
    }

    /**
     * Applies the per-project preference of the membership. Customers without one, see {@see CustomerAccess},
     * have no preferences here; canNotify() limits what they receive.
     *
     * @param Ticket $ticket
     * @param Member $recipient
     * @param string|null $preference
     * @return bool
     */
    private static function hasPreference(Ticket $ticket, Member $recipient, ?string $preference): bool
    {
        if ($preference === null) {
            return true;
        }

        $membership = ProjectMember::get()->filter([
            'ProjectID' => $ticket->ProjectID,
            'MemberID' => $recipient->ID,
        ])->first();

        return $membership !== null
            ? (bool) $membership->$preference
            : TicketAccessPolicy::isCustomerOfTicket($ticket, $recipient);
    }
}
