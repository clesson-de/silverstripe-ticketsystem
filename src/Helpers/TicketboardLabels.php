<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Helper;

/**
 * Provides the translated texts of the React ticketboard.
 *
 * The templates pass them to the script as JSON in the data-labels attribute. The keys must match
 * the English fallbacks in client/ticketboard/src/labels.ts.
 *
 * @package Clesson\TicketSystem
 * @subpackage Helper
 */
class TicketboardLabels
{
    /**
     * Returns all texts in the current locale.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            'LOADING' => _t(__CLASS__ . '.LOADING', 'Loading…'),
            'LOAD_BOARD_FAILED' => _t(__CLASS__ . '.LOAD_BOARD_FAILED', 'Failed to load board data.'),
            'NO_PROJECT' => _t(__CLASS__ . '.NO_PROJECT', 'No project configured.'),
            'LOGIN_REQUIRED' => _t(__CLASS__ . '.LOGIN_REQUIRED', 'Please {login} to view the ticketboard.'),
            'LOGIN_LINK' => _t(__CLASS__ . '.LOGIN_LINK', 'log in'),
            'LOAD_TICKET_FAILED' => _t(__CLASS__ . '.LOAD_TICKET_FAILED', 'Failed to load ticket.'),
            'SAVE_FAILED' => _t(__CLASS__ . '.SAVE_FAILED', 'Failed to save.'),
            'SAVING' => _t(__CLASS__ . '.SAVING', 'Saving…'),
            'CLOSE' => _t(__CLASS__ . '.CLOSE', 'Close'),
            'EDIT_SUMMARY_HINT' => _t(__CLASS__ . '.EDIT_SUMMARY_HINT', 'Click to edit'),
            'NO_SUMMARY' => _t(__CLASS__ . '.NO_SUMMARY', 'No title'),
            'TYPE' => _t(__CLASS__ . '.TYPE', 'Type'),
            'PRIORITY' => _t(__CLASS__ . '.PRIORITY', 'Priority'),
            'ASSIGNEE' => _t(__CLASS__ . '.ASSIGNEE', 'Assignee'),
            'UNASSIGNED' => _t(__CLASS__ . '.UNASSIGNED', '— Unassigned —'),
            'DESCRIPTION' => _t(__CLASS__ . '.DESCRIPTION', 'Description'),
            'EDIT_DESCRIPTION_HINT' => _t(__CLASS__ . '.EDIT_DESCRIPTION_HINT', 'Double-click to edit'),
            'NO_DESCRIPTION' => _t(__CLASS__ . '.NO_DESCRIPTION', 'No description — double-click to add one'),
            'COMMENTS' => _t(__CLASS__ . '.COMMENTS', 'Comments'),
            'HISTORY' => _t(__CLASS__ . '.HISTORY', 'History'),
            'ACTIVITY_LOG' => _t(__CLASS__ . '.ACTIVITY_LOG', 'Activity log'),
            'NO_ACTIVITY' => _t(__CLASS__ . '.NO_ACTIVITY', 'No activity yet.'),
            'NO_COMMENTS' => _t(__CLASS__ . '.NO_COMMENTS', 'No comments yet.'),
            'COMMENT_PLACEHOLDER' => _t(__CLASS__ . '.COMMENT_PLACEHOLDER', 'Add a comment…'),
            'ADD_COMMENT' => _t(__CLASS__ . '.ADD_COMMENT', 'Add comment'),
            'CUSTOMER_VISIBLE' => _t(__CLASS__ . '.CUSTOMER_VISIBLE', 'Visible to the customer'),
            'INTERNAL' => _t(__CLASS__ . '.INTERNAL', 'Internal'),
            'REPLY' => _t(__CLASS__ . '.REPLY', 'Reply'),
            'CANCEL' => _t(__CLASS__ . '.CANCEL', 'Cancel'),
            'REPLY_PLACEHOLDER' => _t(__CLASS__ . '.REPLY_PLACEHOLDER', 'Write a reply…'),
            'SEND' => _t(__CLASS__ . '.SEND', 'Send'),
            'SENDING' => _t(__CLASS__ . '.SENDING', 'Sending…'),
            'LINKED_TICKETS' => _t(__CLASS__ . '.LINKED_TICKETS', 'Linked tickets'),
            'NO_LINKS' => _t(__CLASS__ . '.NO_LINKS', 'No linked tickets.'),
            'REMOVE_LINK' => _t(__CLASS__ . '.REMOVE_LINK', 'Remove link'),
            'LINK_PLACEHOLDER' => _t(__CLASS__ . '.LINK_PLACEHOLDER', 'Link a ticket — enter number or title…'),
            'SEARCHING' => _t(__CLASS__ . '.SEARCHING', 'Searching…'),
            'NO_RESULTS' => _t(__CLASS__ . '.NO_RESULTS', 'No results'),
            'ATTACHMENTS' => _t(__CLASS__ . '.ATTACHMENTS', 'Attachments'),
            'UPLOADING' => _t(__CLASS__ . '.UPLOADING', 'Uploading…'),
            'NO_ATTACHMENTS' => _t(__CLASS__ . '.NO_ATTACHMENTS', 'No attachments — drag files into this window to upload them.'),
            'DROP_FILES' => _t(__CLASS__ . '.DROP_FILES', 'Drop to upload…'),
            'BOLD' => _t(__CLASS__ . '.BOLD', 'Bold'),
            'ITALIC' => _t(__CLASS__ . '.ITALIC', 'Italic'),
            'UNDERLINE' => _t(__CLASS__ . '.UNDERLINE', 'Underline'),
            'STRIKETHROUGH' => _t(__CLASS__ . '.STRIKETHROUGH', 'Strikethrough'),
            'BULLET_LIST' => _t(__CLASS__ . '.BULLET_LIST', 'Bullet list'),
            'NUMBERED_LIST' => _t(__CLASS__ . '.NUMBERED_LIST', 'Numbered list'),
            'REMOVE_FORMATTING' => _t(__CLASS__ . '.REMOVE_FORMATTING', 'Remove formatting'),
        ];
    }

    /**
     * Returns all texts as JSON for the data-labels attribute.
     *
     * @return string
     */
    public static function toJson(): string
    {
        return json_encode(self::all(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
