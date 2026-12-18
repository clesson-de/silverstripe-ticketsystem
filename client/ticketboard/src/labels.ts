/**
 * English fallbacks, used when the page passes no translation.
 *
 * The keys must match Clesson\TicketSystem\Helper\TicketboardLabels.
 */
const FALLBACKS = {
    LOADING: 'Loading…',
    LOAD_BOARD_FAILED: 'Failed to load board data.',
    NO_PROJECT: 'No project configured.',
    LOGIN_REQUIRED: 'Please {login} to view the ticketboard.',
    LOGIN_LINK: 'log in',
    LOAD_TICKET_FAILED: 'Failed to load ticket.',
    SAVE_FAILED: 'Failed to save.',
    SAVING: 'Saving…',
    CLOSE: 'Close',
    EDIT_SUMMARY_HINT: 'Click to edit',
    NO_SUMMARY: 'No title',
    TYPE: 'Type',
    PRIORITY: 'Priority',
    ASSIGNEE: 'Assignee',
    UNASSIGNED: '— Unassigned —',
    DESCRIPTION: 'Description',
    EDIT_DESCRIPTION_HINT: 'Double-click to edit',
    NO_DESCRIPTION: 'No description — double-click to add one',
    COMMENTS: 'Comments',
    HISTORY: 'History',
    ACTIVITY_LOG: 'Activity log',
    NO_ACTIVITY: 'No activity yet.',
    NO_COMMENTS: 'No comments yet.',
    COMMENT_PLACEHOLDER: 'Add a comment…',
    ADD_COMMENT: 'Add comment',
    CUSTOMER_VISIBLE: 'Visible to the customer',
    INTERNAL: 'Internal',
    REPLY: 'Reply',
    CANCEL: 'Cancel',
    REPLY_PLACEHOLDER: 'Write a reply…',
    SEND: 'Send',
    SENDING: 'Sending…',
    LINKED_TICKETS: 'Linked tickets',
    NO_LINKS: 'No linked tickets.',
    REMOVE_LINK: 'Remove link',
    LINK_PLACEHOLDER: 'Link a ticket — enter number or title…',
    SEARCHING: 'Searching…',
    NO_RESULTS: 'No results',
    ATTACHMENTS: 'Attachments',
    UPLOADING: 'Uploading…',
    NO_ATTACHMENTS: 'No attachments — drag files into this window to upload them.',
    DROP_FILES: 'Drop to upload…',
    BOLD: 'Bold',
    ITALIC: 'Italic',
    UNDERLINE: 'Underline',
    STRIKETHROUGH: 'Strikethrough',
    BULLET_LIST: 'Bullet list',
    NUMBERED_LIST: 'Numbered list',
    REMOVE_FORMATTING: 'Remove formatting',
};

export type LabelKey = keyof typeof FALLBACKS;

let labels: Record<LabelKey, string> = { ...FALLBACKS };

/**
 * Applies the translations from the data-labels attribute (JSON).
 */
export function setLabels(json: string | undefined): void {
    if (!json) {
        return;
    }

    try {
        labels = { ...FALLBACKS, ...JSON.parse(json) };
    } catch {
        console.error('[Ticketboard] data-labels is not valid JSON, using English texts.');
    }
}

/**
 * Returns the translated text for a key.
 */
export function t(key: LabelKey): string {
    return labels[key];
}
