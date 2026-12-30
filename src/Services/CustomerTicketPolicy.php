<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\CustomerAction;
use Clesson\TicketSystem\Constant\TicketPriority;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Constant\TicketType;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketComment;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * Decides what customers may change. The models call it on every write, whatever the entry point.
 *
 * Only listed changes are allowed, so new fields are closed to customers until they are added here.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
class CustomerTicketPolicy
{
    /**
     * Status changes open to customers: old status => new status => the action they need.
     *
     * @var array<string, array<string, string>>
     */
    private const STATUS_CHANGES = [
        TicketStatus::IN_REVIEW => [
            TicketStatus::DONE => CustomerAction::APPROVE,
            TicketStatus::IN_PROGRESS => CustomerAction::APPROVE,
        ],
        TicketStatus::DONE => [TicketStatus::OPEN => CustomerAction::CREATE],
        TicketStatus::CLOSED => [TicketStatus::OPEN => CustomerAction::CREATE],
    ];

    /**
     * Fields only the team fills in when a ticket is created.
     *
     * @var list<string>
     */
    private const TEAM_FIELDS = [
        'TicketNumber', 'AssigneeID', 'StartDate', 'DueDate', 'OrderNumber',
        'OriginalEstimate', 'OriginalEstimateMinutes', 'ArchivedAt',
    ];

    /**
     * Determines whether the current user writes this ticket as a customer.
     *
     * The stored project counts, not a submitted one.
     *
     * @param Ticket $ticket
     * @return bool
     */
    public static function isCustomerWrite(Ticket $ticket): bool
    {
        return $ticket->isInDB()
            ? TicketAccessPolicy::isCustomerOfTicket($ticket)
            : TicketAccessPolicy::isCustomerOfProject((int) $ticket->ProjectID);
    }

    /**
     * Checks all pending changes of a ticket written by the current customer.
     *
     * @param Ticket $ticket
     * @return bool
     */
    public static function allowsTicketWrite(Ticket $ticket): bool
    {
        $member = Security::getCurrentUser();
        if (!$member) {
            return false;
        }

        $stored = $ticket->isInDB() ? Ticket::get()->byID((int) $ticket->ID) : null;
        if (!$stored) {
            return self::allowsNewTicket($ticket, $member);
        }

        $changed = self::changedFields($ticket);
        if (in_array('Description', $changed, true) && !self::isPlainDescription((string) $ticket->Description)) {
            return false;
        }

        return !array_diff($changed, ['Summary', 'Description', 'Status'])
            && (!array_intersect($changed, ['Summary', 'Description']) || self::canEditText($stored, $member))
            && (!in_array('Status', $changed, true) || self::canChangeStatus($stored, (string) $ticket->Status, $member));
    }

    /**
     * Customers edit their own ticket text until the ticket is finished.
     *
     * @param Ticket $ticket Stored ticket
     * @param Member $member
     * @return bool
     */
    public static function canEditText(Ticket $ticket, Member $member): bool
    {
        return TicketAccessPolicy::isCustomerOfTicket($ticket, $member)
            && TicketAccessPolicy::customerMay(CustomerAction::CREATE, (int) $ticket->ProjectID, $member)
            && (int) $ticket->AuthorID === (int) $member->ID
            && !in_array($ticket->Status, [TicketStatus::DONE, TicketStatus::CLOSED], true);
    }

    /**
     * Approving, rejecting and reopening each need their action; only the author may close.
     *
     * @param Ticket $ticket Stored ticket
     * @param string $status New status
     * @param Member $member
     * @return bool
     */
    public static function canChangeStatus(Ticket $ticket, string $status, Member $member): bool
    {
        if (!TicketAccessPolicy::isCustomerOfTicket($ticket, $member)) {
            return false;
        }

        if ($status === TicketStatus::CLOSED) {
            return $ticket->Status !== TicketStatus::CLOSED
                && (int) $ticket->AuthorID === (int) $member->ID
                && TicketAccessPolicy::customerMay(CustomerAction::CREATE, (int) $ticket->ProjectID, $member);
        }

        $action = self::STATUS_CHANGES[$ticket->Status][$status] ?? null;

        return $action !== null && TicketAccessPolicy::customerMay($action, (int) $ticket->ProjectID, $member);
    }

    /**
     * Checks a comment written by the current customer: own text only, no reply to internal comments.
     *
     * @param TicketComment $comment
     * @return bool
     */
    public static function allowsCommentWrite(TicketComment $comment): bool
    {
        $member = Security::getCurrentUser();
        $projectID = (int) $comment->Ticket()->ProjectID;
        if (!$member || !TicketAccessPolicy::customerMay(CustomerAction::COMMENT, $projectID, $member)) {
            return false;
        }

        if ($comment->isInDB()) {
            $stored = TicketComment::get()->byID((int) $comment->ID);

            return $stored
                && $stored->CustomerVisible
                && (int) $stored->AuthorID === (int) $member->ID
                && !array_diff(self::changedFields($comment), ['Comment']);
        }

        return in_array((int) $comment->AuthorID, [0, (int) $member->ID], true)
            && (!$comment->ParentCommentID || $comment->ParentComment()->CustomerVisible);
    }

    /**
     * Converts plain text from a customer into the HTML stored in the ticket description.
     *
     * @param string $text
     * @return string
     */
    public static function textToDescription(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        return $text === ''
            ? ''
            : '<p>' . str_replace("\n", '<br>', htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>';
    }

    /**
     * A new ticket carries the customer as author, starts open and leaves the team's fields empty.
     *
     * @param Ticket $ticket
     * @param Member $member
     * @return bool
     */
    private static function allowsNewTicket(Ticket $ticket, Member $member): bool
    {
        if (!TicketAccessPolicy::customerMay(CustomerAction::CREATE, (int) $ticket->ProjectID, $member)) {
            return false;
        }

        foreach (self::TEAM_FIELDS as $field) {
            if ($ticket->getField($field)) {
                return false;
            }
        }

        return in_array((int) $ticket->AuthorID, [0, (int) $member->ID], true)
            && $ticket->Status === TicketStatus::OPEN
            && self::isPlainDescription((string) $ticket->Description)
            && isset(TicketPriority::options()[(string) $ticket->Priority])
            && (!$ticket->TicketType || isset(TicketType::options()[$ticket->TicketType]));
    }

    /**
     * The board shows descriptions as HTML, so customers may only store paragraphs and line breaks.
     *
     * @param string $description
     * @return bool
     */
    private static function isPlainDescription(string $description): bool
    {
        return !str_contains(str_replace(['<p>', '</p>', '<br>'], '', $description), '<');
    }

    /**
     * Returns the names of all database fields whose value differs from the stored one.
     *
     * @param DataObject $record
     * @return list<string>
     */
    private static function changedFields(DataObject $record): array
    {
        return array_keys($record->getChangedFields(true, DataObject::CHANGE_VALUE));
    }
}
