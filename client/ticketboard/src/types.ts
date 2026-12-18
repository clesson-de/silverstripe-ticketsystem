/**
 * Represents a single ticket in the ticketboard.
 */
export interface TicketCard {
    id: number;
    ticketNumber: string;
    summary: string;
    status: string;
    priority: string;
    assignee: string | null;
    ticketType: string;
    ticketTypeKey: string;
}

/**
 * A project available for the board filter.
 */
export interface ProjectOption {
    id: number;
    name: string;
    key: string;
}

/**
 * API response for loading available projects.
 */
export interface ProjectsResponse {
    success: boolean;
    projects: ProjectOption[];
}

/**
 * Detailed ticket data for the edit modal.
 */
export interface TicketDetail {
    id: number;
    ticketNumber: string;
    summary: string;
    description: string;
    priority: string;
    ticketType: string;
    assigneeId: number;
}

/**
 * A comment with optional threaded replies.
 */
export interface Comment {
    id: number;
    author: string;
    comment: string;
    customerVisible: boolean;
    attachments: Attachment[];
    created: string;
    replies: Comment[];
}

/**
 * A linked ticket.
 */
export interface TicketLink {
    id: number;
    linkType: string;
    targetTicketNumber: string;
    targetTicketSummary: string;
    targetTicketId: number;
}

/**
 * A file attachment.
 */
export interface Attachment {
    id: number;
    name: string;
    size: string;
    url: string;
}

/**
 * An activity log entry.
 */
export interface ActivityLogEntry {
    id: number;
    author: string;
    message: string;
    created: string;
    oldValue: string | null;
    newValue: string | null;
}

/**
 * A selectable option (value + label).
 */
export interface SelectOption {
    value: string;
    label: string;
}

/**
 * Represents a column (status) in the ticketboard.
 */
export interface BoardColumn {
    key: string;
    label: string;
    tickets: TicketCard[];
}

/**
 * API response for loading the board data.
 */
export interface BoardDataResponse {
    success: boolean;
    columns: BoardColumn[];
}

/**
 * API response for moving a ticket.
 */
export interface MoveTicketResponse {
    success: boolean;
    message?: string;
}

/**
 * API response for loading ticket detail.
 */
export interface TicketDetailResponse {
    success: boolean;
    ticket?: TicketDetail;
    priorities?: SelectOption[];
    types?: SelectOption[];
    assignees?: SelectOption[];
    hasCustomers?: boolean;
    comments?: Comment[];
    links?: TicketLink[];
    linkTypes?: SelectOption[];
    attachments?: Attachment[];
    activityLog?: ActivityLogEntry[];
    message?: string;
}

/**
 * API response for updating a ticket.
 */
export interface UpdateTicketResponse {
    success: boolean;
    message?: string;
}

/**
 * Generic API response with success flag.
 */
export interface ApiResponse {
    success: boolean;
    message?: string;
    comments?: Comment[];
    links?: TicketLink[];
    attachments?: Attachment[];
}

/**
 * A ticket suggestion returned by the search endpoint.
 */
export interface TicketSuggestion {
    id: number;
    ticketNumber: string;
    summary: string;
}

/**
 * API response for the ticket search endpoint.
 */
export interface TicketSearchResponse {
    success: boolean;
    results: TicketSuggestion[];
}

