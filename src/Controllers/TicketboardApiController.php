<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Controller;

use Clesson\TicketSystem\Constant\ProjectRole;
use Clesson\TicketSystem\Constant\TicketLinkType;
use Clesson\TicketSystem\Constant\TicketPriority;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Constant\TicketType;
use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketComment;
use Clesson\TicketSystem\Model\TicketLink;
use Clesson\TicketSystem\Model\TicketLog;
use Clesson\TicketSystem\Service\CustomerAccess;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use Clesson\TicketSystem\Service\TicketAttachmentProtectionService;
use SilverStripe\Assets\File;
use SilverStripe\Assets\Upload;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\HTTPResponse_Exception;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\i18n\i18n;

/**
 * API controller for the frontend ticketboard component.
 *
 * Provides JSON endpoints to load board data and move tickets between columns.
 *
 * @package Clesson\TicketSystem
 * @subpackage Controller
 */
class TicketboardApiController extends Controller
{
    /** Request header with the locale of the page that shows the board. */
    public const LOCALE_HEADER = 'X-Ticketboard-Locale';

    /**
     * @config
     */
    private static array $allowed_actions = [
        'load',
        'move',
        'detail',
        'update',
        'addComment',
        'uploadAttachment',
        'projects',
        'searchTickets',
        'addLink',
        'removeLink',
    ];

    /**
     * @config
     */
    private static array $url_handlers = [
        'load' => 'load',
        'move' => 'move',
        'detail' => 'detail',
        'update' => 'update',
        'add-comment' => 'addComment',
        'upload-attachment' => 'uploadAttachment',
        'projects' => 'projects',
        'search-tickets' => 'searchTickets',
        'add-link' => 'addLink',
        'remove-link' => 'removeLink',
    ];

    /**
     * Ensures only authenticated users can access this controller.
     *
     * @return void
     */
    protected function init(): void
    {
        parent::init();
        $this->applyRequestLocale();

        if (!TicketAccessPolicy::hasTicketPermission()) {
            $response = HTTPResponse::create();
            $response->setStatusCode(403);
            $response->addHeader('Content-Type', 'application/json; charset=utf-8');
            $response->setBody(json_encode(['success' => false, 'auth' => false, 'message' => _t(__CLASS__ . '.NOT_LOGGED_IN', 'Not logged in.')]));

            throw new HTTPResponse_Exception($response, 403);
        }
    }

    /**
     * Answers in the language of the page that shows the board.
     *
     * The API route has no page, so on multilingual sites it would use the default locale.
     *
     * @return void
     */
    private function applyRequestLocale(): void
    {
        $locale = (string) $this->getRequest()->getHeader(self::LOCALE_HEADER);
        if (preg_match('/^[a-z]{2,3}([_-][A-Za-z0-9]{2,8})*$/D', $locale)) {
            i18n::set_locale($locale);
        }
    }

    /**
     * Returns all available projects as JSON.
     *
     * @param HTTPRequest $request
     * @return HTTPResponse
     */
    public function projects(HTTPRequest $request): HTTPResponse
    {
        $result = [];

        foreach (TicketAccessPolicy::accessibleProjects()->sort('"Name" ASC') as $project) {
            /** @var Project $project */
            $result[] = [
                'id' => $project->ID,
                'name' => $project->Name,
                'key' => $project->Key,
            ];
        }

        return $this->jsonResponse(['success' => true, 'projects' => $result]);
    }

    /**
     * Returns the board data as JSON with columns and tickets.
     *
     * @param HTTPRequest $request
     * @return HTTPResponse
     */
    public function load(HTTPRequest $request): HTTPResponse
    {
        $projectId = (int) ($request->getVar('projectId') ?? 0);

        if ($projectId <= 0) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.PROJECT_REQUIRED', 'A project must be selected.')]);
        }

        if (!TicketAccessPolicy::canAccessProject($projectId)) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.PROJECT_NOT_FOUND', 'Project not found.')], 403);
        }

        $statuses = [
            TicketStatus::OPEN,
            TicketStatus::IN_PROGRESS,
            TicketStatus::IN_REVIEW,
            TicketStatus::DONE,
        ];

        $columns = [];

        foreach ($statuses as $status) {
            $tickets = $this->loadTicketsForStatus($status, $projectId);
            $columns[] = [
                'key' => $status,
                'label' => TicketStatus::label($status),
                'tickets' => $tickets,
            ];
        }

        return $this->jsonResponse(['success' => true, 'columns' => $columns]);
    }

    /**
     * Moves a ticket to a new status.
     *
     * @param HTTPRequest $request
     * @return HTTPResponse
     */
    public function move(HTTPRequest $request): HTTPResponse
    {
        $ticketId = (int) ($request->postVar('TicketID') ?? 0);
        $newStatus = (string) ($request->postVar('NewStatus') ?? '');

        if (!$ticketId || !$newStatus) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.MISSING_PARAMETERS', 'Missing parameters.')]);
        }

        $validStatuses = array_keys(TicketStatus::options());

        if (!in_array($newStatus, $validStatuses, true)) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.INVALID_STATUS', 'Invalid status.')]);
        }

        $ticket = TicketAccessPolicy::accessibleTickets()->byID($ticketId);

        if (!$ticket) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.TICKET_NOT_FOUND', 'Ticket not found.')], 403);
        }

        if (!$ticket->canEdit()) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.NO_PERMISSION', 'No permission.')], 403);
        }

        $ticket->Status = $newStatus;
        $ticket->write();

        return $this->jsonResponse(['success' => true]);
    }

    /**
     * Returns detail data for a single ticket plus available options.
     *
     * @param HTTPRequest $request
     * @return HTTPResponse
     */
    public function detail(HTTPRequest $request): HTTPResponse
    {
        $ticketId = (int) ($request->getVar('ticketId') ?? 0);

        if (!$ticketId) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.MISSING_TICKET_ID', 'Missing ticket ID.')]);
        }

        $ticket = TicketAccessPolicy::accessibleTickets()->byID($ticketId);

        if (!$ticket) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.TICKET_NOT_FOUND', 'Ticket not found.')], 403);
        }

        if (!$ticket->canEdit()) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.NO_PERMISSION', 'No permission.')], 403);
        }

        $priorities = [];
        foreach (TicketPriority::options() as $value => $label) {
            $priorities[] = ['value' => $value, 'label' => $label];
        }

        $types = [];
        foreach (TicketType::options() as $value => $label) {
            $types[] = ['value' => $value, 'label' => $label];
        }

        $assignees = $this->buildAssigneeOptions($ticket);

        $linkTypes = [];
        foreach (TicketLinkType::options() as $value => $label) {
            $linkTypes[] = ['value' => $value, 'label' => $label];
        }

        return $this->jsonResponse([
            'success' => true,
            'ticket' => [
                'id' => $ticket->ID,
                'ticketNumber' => $ticket->TicketNumber,
                'summary' => $ticket->Summary,
                'description' => $ticket->Description ?: '',
                'priority' => $ticket->Priority,
                'ticketType' => $ticket->TicketType,
                'assigneeId' => (int) $ticket->AssigneeID,
            ],
            'priorities' => $priorities,
            'types' => $types,
            'assignees' => $assignees,
            'linkTypes' => $linkTypes,
            'hasCustomers' => $this->hasCustomers($ticket),
            'comments' => $this->buildCommentTree($ticket),
            'links' => $this->buildLinks($ticket),
            'attachments' => $this->buildAttachments($ticket),
            'activityLog' => $this->buildActivityLog($ticket),
        ]);
    }

    /**
     * Updates a ticket's summary, description, priority, and type.
     *
     * @param HTTPRequest $request
     * @return HTTPResponse
     */
    public function update(HTTPRequest $request): HTTPResponse
    {
        $ticketId = (int) ($request->postVar('TicketID') ?? 0);

        if (!$ticketId) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.MISSING_TICKET_ID', 'Missing ticket ID.')]);
        }

        $ticket = TicketAccessPolicy::accessibleTickets()->byID($ticketId);

        if (!$ticket) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.TICKET_NOT_FOUND', 'Ticket not found.')], 403);
        }

        if (!$ticket->canEdit()) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.NO_PERMISSION', 'No permission.')], 403);
        }

        $summary = (string) ($request->postVar('Summary') ?? '');
        $description = (string) ($request->postVar('Description') ?? '');
        $priority = (string) ($request->postVar('Priority') ?? '');
        $ticketType = (string) ($request->postVar('TicketType') ?? '');
        $assigneeId = (int) ($request->postVar('AssigneeID') ?? 0);

        if (!$summary) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.SUMMARY_REQUIRED', 'Summary is required.')]);
        }

        $validPriorities = array_keys(TicketPriority::options());
        if ($priority && $priority !== $ticket->Priority && !in_array($priority, $validPriorities, true)) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.INVALID_PRIORITY', 'Invalid priority.')]);
        }

        $validTypes = array_keys(TicketType::options());
        if ($ticketType && $ticketType !== $ticket->TicketType && !in_array($ticketType, $validTypes, true)) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.INVALID_TYPE', 'Invalid type.')]);
        }

        $ticket->Summary = $summary;
        $ticket->Description = $description;
        $ticket->AssigneeID = $assigneeId;

        if ($priority) {
            $ticket->Priority = $priority;
        }

        if ($ticketType) {
            $ticket->TicketType = $ticketType;
        }

        try {
            $ticket->write();
        } catch (ValidationException $exception) {
            return $this->jsonResponse(['success' => false, 'message' => $exception->getMessage()], 422);
        }

        return $this->jsonResponse(['success' => true]);
    }

    /**
     * Adds a comment (or reply) to a ticket.
     *
     * @param HTTPRequest $request
     * @return HTTPResponse
     */
    public function addComment(HTTPRequest $request): HTTPResponse
    {
        $ticketId = (int) ($request->postVar('TicketID') ?? 0);
        $commentText = (string) ($request->postVar('Comment') ?? '');
        $parentCommentId = (int) ($request->postVar('ParentCommentID') ?? 0);
        $customerVisible = (bool) ($request->postVar('CustomerVisible') ?? false);

        if (!$ticketId || !$commentText) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.MISSING_PARAMETERS', 'Missing parameters.')]);
        }

        $ticket = TicketAccessPolicy::accessibleTickets()->byID($ticketId);

        if (!$ticket) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.TICKET_NOT_FOUND', 'Ticket not found.')], 403);
        }

        if (!$ticket->canEdit()) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.NO_PERMISSION', 'No permission.')], 403);
        }

        $comment = TicketComment::create();
        $comment->Comment = $commentText;
        $comment->TicketID = $ticketId;
        $comment->CustomerVisible = $customerVisible;

        if ($parentCommentId > 0) {
            $comment->ParentCommentID = $parentCommentId;
        }

        $comment->write();

        return $this->jsonResponse([
            'success' => true,
            'comments' => $this->buildCommentTree($ticket),
        ]);
    }

    /**
     * Uploads file attachments to a ticket.
     *
     * @param HTTPRequest $request
     * @return HTTPResponse
     */
    public function uploadAttachment(HTTPRequest $request): HTTPResponse
    {
        $ticketId = (int) ($request->postVar('TicketID') ?? 0);

        if (!$ticketId) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.MISSING_TICKET_ID', 'Missing ticket ID.')]);
        }

        $ticket = TicketAccessPolicy::accessibleTickets()->byID($ticketId);

        if (!$ticket) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.TICKET_NOT_FOUND', 'Ticket not found.')], 403);
        }

        if (!$ticket->canEdit()) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.NO_PERMISSION', 'No permission.')], 403);
        }

        $files = $request->postVar('Files');

        if (empty($_FILES['Files'])) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.NO_FILES_UPLOADED', 'No files uploaded.')]);
        }

        $uploadedFiles = $_FILES['Files'];
        $count = is_array($uploadedFiles['name']) ? count($uploadedFiles['name']) : 1;

        for ($i = 0; $i < $count; $i++) {
            $tmpFile = [
                'name' => is_array($uploadedFiles['name']) ? $uploadedFiles['name'][$i] : $uploadedFiles['name'],
                'type' => is_array($uploadedFiles['type']) ? $uploadedFiles['type'][$i] : $uploadedFiles['type'],
                'tmp_name' => is_array($uploadedFiles['tmp_name']) ? $uploadedFiles['tmp_name'][$i] : $uploadedFiles['tmp_name'],
                'error' => is_array($uploadedFiles['error']) ? $uploadedFiles['error'][$i] : $uploadedFiles['error'],
                'size' => is_array($uploadedFiles['size']) ? $uploadedFiles['size'][$i] : $uploadedFiles['size'],
            ];

            if ($tmpFile['error'] !== UPLOAD_ERR_OK) {
                continue;
            }

            $file = File::create();
            $upload = Upload::create();
            $upload->loadIntoFile($tmpFile, $file, 'Tickets/' . $ticket->TicketNumber);

            if ($file->isInDB()) {
                $ticket->Attachments()->add($file);
                (new TicketAttachmentProtectionService())->protect($file);
            }
        }

        return $this->jsonResponse([
            'success' => true,
            'attachments' => $this->buildAttachments($ticket),
        ]);
    }

    /**
     * Builds a hierarchical comment tree for a ticket.
     *
     * @param Ticket $ticket
     * @return array<int, array<string, mixed>>
     */
    private function buildCommentTree(Ticket $ticket): array
    {
        $topLevel = TicketComment::get()->filter([
            'TicketID' => $ticket->ID,
            'ParentCommentID' => 0,
        ])->sort('"Created" ASC');

        $result = [];

        foreach ($topLevel as $comment) {
            $result[] = $this->serializeComment($comment);
        }

        return $result;
    }

    /**
     * Serializes a comment with its replies recursively.
     *
     * @param TicketComment $comment
     * @return array<string, mixed>
     */
    private function serializeComment(TicketComment $comment): array
    {
        $replies = [];

        foreach ($comment->Replies()->filter('TicketID', $comment->TicketID)->sort('"Created" ASC') as $reply) {
            $replies[] = $this->serializeComment($reply);
        }

        return [
            'id' => $comment->ID,
            'author' => $comment->Author()?->getName() ?? _t(TicketComment::class . '.UNKNOWN_AUTHOR', 'Unknown'),
            'comment' => (string) $comment->Comment,
            'customerVisible' => (bool) $comment->CustomerVisible,
            'attachments' => $this->buildAttachments($comment),
            'created' => $comment->dbObject('Created')->Ago(),
            'replies' => $replies,
        ];
    }

    /**
     * Builds the links array for a ticket.
     *
     * @param Ticket $ticket
     * @return array<int, array<string, mixed>>
     */
    private function buildLinks(Ticket $ticket): array
    {
        $result = [];

        foreach ($ticket->Links() as $link) {
            /** @var TicketLink $link */
            $target = $link->TargetTicket();
            if (!TicketAccessPolicy::canAccessTicket($target)) {
                continue;
            }

            $result[] = [
                'id' => $link->ID,
                'linkType' => TicketLinkType::label($link->LinkType),
                'targetTicketNumber' => $target?->TicketNumber ?? '',
                'targetTicketSummary' => $target?->Summary ?? '',
                'targetTicketId' => (int) $link->TargetTicketID,
            ];
        }

        return $result;
    }

    /**
     * Determines whether customers take part in the ticket's project.
     *
     * @param Ticket $ticket
     * @return bool
     */
    private function hasCustomers(Ticket $ticket): bool
    {
        return CustomerAccess::singleton()->getMemberIDs((int) $ticket->ProjectID) !== [];
    }

    /**
     * Builds the attachments array for a ticket or comment.
     *
     * @param Ticket|TicketComment $record
     * @return array<int, array<string, mixed>>
     */
    private function buildAttachments(Ticket|TicketComment $record): array
    {
        $result = [];

        foreach ($record->Attachments() as $file) {
            /** @var File $file */
            $result[] = [
                'id' => $file->ID,
                'name' => $file->Name,
                'size' => $file->getSize(),
                'url' => $file->getAbsoluteURL(),
            ];
        }

        return $result;
    }

    /**
     * Builds the assignee options for a ticket's project members.
     *
     * @param Ticket $ticket
     * @return array<int, array<string, string>>
     */
    private function buildAssigneeOptions(Ticket $ticket): array
    {
        $result = [];

        if (!$ticket->ProjectID) {
            return $result;
        }

        $memberships = ProjectMember::get()
            ->filter('ProjectID', $ticket->ProjectID)
            ->exclude('Role', ProjectRole::CLIENT);

        foreach ($memberships as $membership) {
            /** @var ProjectMember $membership */
            $member = $membership->Member();

            if ($member && $member->exists()) {
                $result[] = [
                    'value' => (string) $member->ID,
                    'label' => $member->getName(),
                ];
            }
        }

        return $result;
    }

    /**
     * Builds the activity log array for a ticket.
     *
     * @param Ticket $ticket
     * @return array<int, array<string, mixed>>
     */
    private function buildActivityLog(Ticket $ticket): array
    {
        $result = [];

        foreach ($ticket->LogEntries()->sort('"Created" DESC') as $entry) {
            /** @var TicketLog $entry */
            $data = $entry->getDecodedData();

            $oldValue = $data['old'] ?? null;
            $newValue = $data['new'] ?? $data['name'] ?? null;

            $result[] = [
                'id' => $entry->ID,
                'author' => $entry->Member()?->getName() ?? _t(__CLASS__ . '.SYSTEM_AUTHOR', 'System'),
                'message' => $entry->getMessage(),
                'created' => $entry->dbObject('Created')->Ago(),
                'oldValue' => $oldValue,
                'newValue' => $newValue,
            ];
        }

        return $result;
    }

    /**
     * Loads tickets for a given status and optional project filter.
     *
     * @param string $status
     * @param int $projectId
     * @return array<int, array<string, mixed>>
     */
    private function loadTicketsForStatus(string $status, int $projectId): array
    {
        $filter = ['Status' => $status, 'ArchivedAt' => null];

        if ($projectId > 0) {
            $filter['ProjectID'] = $projectId;
        }

        $tickets = TicketAccessPolicy::accessibleTickets()
            ->filter($filter)
            ->sort('"Priority" DESC, "Created" DESC');
        $result = [];

        foreach ($tickets as $ticket) {
            /** @var Ticket $ticket */
            $result[] = [
                'id' => $ticket->ID,
                'ticketNumber' => $ticket->TicketNumber,
                'summary' => $ticket->Summary,
                'status' => $ticket->Status,
                'priority' => $ticket->Priority,
                'assignee' => $ticket->Assignee()?->getName(),
                'ticketType' => TicketType::label($ticket->TicketType),
                'ticketTypeKey' => $ticket->TicketType ?: '',
            ];
        }

        return $result;
    }

    /**
     * Searches tickets by TicketNumber or Summary for the ticket link autocomplete.
     * Only returns tickets the current user is allowed to view.
     *
     * @param HTTPRequest $request
     * @return HTTPResponse
     */
    public function searchTickets(HTTPRequest $request): HTTPResponse
    {
        $query = trim((string) ($request->getVar('q') ?? ''));
        $excludeId = (int) ($request->getVar('excludeId') ?? 0);

        if (mb_strlen($query) < 2) {
            return $this->jsonResponse(['success' => true, 'results' => []]);
        }

        $tickets = TicketAccessPolicy::accessibleTickets()
            ->filter('ArchivedAt', null)
            ->filterAny([
                'TicketNumber:PartialMatch' => $query,
                'Summary:PartialMatch' => $query,
            ])
            ->sort('"Created" DESC')
            ->limit(50);

        $excludeIds = [$excludeId];
        if ($excludeId > 0) {
            $source = TicketAccessPolicy::accessibleTickets()->byID($excludeId);
            if ($source) {
                foreach ($source->Links() as $link) {
                    /** @var TicketLink $link */
                    $excludeIds[] = (int) $link->TargetTicketID;
                }
            }
        }

        $results = [];
        foreach ($tickets as $ticket) {
            /** @var Ticket $ticket */
            if (in_array((int) $ticket->ID, $excludeIds, true)) {
                continue;
            }
            $results[] = [
                'id' => (int) $ticket->ID,
                'ticketNumber' => $ticket->TicketNumber,
                'summary' => $ticket->Summary,
            ];
            if (count($results) >= 10) {
                break;
            }
        }

        return $this->jsonResponse(['success' => true, 'results' => $results]);
    }

    /**
     * Creates a link between the current ticket and a target ticket.
     *
     * @param HTTPRequest $request
     * @return HTTPResponse
     */
    public function addLink(HTTPRequest $request): HTTPResponse
    {
        $ticketId = (int) ($request->postVar('TicketID') ?? 0);
        $targetId = (int) ($request->postVar('TargetTicketID') ?? 0);
        $linkType = (string) ($request->postVar('LinkType') ?? TicketLinkType::RELATES_TO);

        if (!$ticketId || !$targetId || $ticketId === $targetId) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.INVALID_PARAMETERS', 'Invalid parameters.')]);
        }

        if (!array_key_exists($linkType, TicketLinkType::options())) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.INVALID_LINK_TYPE', 'Invalid link type.')]);
        }

        $ticket = TicketAccessPolicy::accessibleTickets()->byID($ticketId);
        $target = TicketAccessPolicy::accessibleTickets()->byID($targetId);

        if (!$ticket || !$target) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.TICKET_NOT_FOUND', 'Ticket not found.')], 403);
        }

        if (!$ticket->canEdit() || !TicketAccessPolicy::canAccessTicket($target)) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.NO_PERMISSION', 'No permission.')], 403);
        }

        $existing = TicketLink::get()->filter([
            'SourceTicketID' => $ticketId,
            'TargetTicketID' => $targetId,
        ])->first();

        if (!$existing) {
            $link = TicketLink::create();
            $link->SourceTicketID = $ticketId;
            $link->TargetTicketID = $targetId;
            $link->LinkType = $linkType;
            $link->write();
        }

        return $this->jsonResponse([
            'success' => true,
            'links' => $this->buildLinks($ticket),
        ]);
    }

    /**
     * Removes a link from the current ticket.
     *
     * @param HTTPRequest $request
     * @return HTTPResponse
     */
    public function removeLink(HTTPRequest $request): HTTPResponse
    {
        $ticketId = (int) ($request->postVar('TicketID') ?? 0);
        $linkId = (int) ($request->postVar('LinkID') ?? 0);

        if (!$ticketId || !$linkId) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.MISSING_PARAMETERS', 'Missing parameters.')]);
        }

        $ticket = TicketAccessPolicy::accessibleTickets()->byID($ticketId);
        $link = TicketLink::get()->byID($linkId);

        if (!$ticket || !$link) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.NOT_FOUND', 'Not found.')], 403);
        }

        if ((int) $link->SourceTicketID !== $ticketId) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.LINK_MISMATCH', 'Link does not belong to ticket.')], 403);
        }

        if (!$ticket->canEdit() || !$link->canDelete()) {
            return $this->jsonResponse(['success' => false, 'message' => _t(__CLASS__ . '.NO_PERMISSION', 'No permission.')], 403);
        }

        $link->delete();

        return $this->jsonResponse([
            'success' => true,
            'links' => $this->buildLinks($ticket),
        ]);
    }

    /**
     * Returns a JSON HTTP response.
     *
     * @param array<string, mixed> $data
     * @return HTTPResponse
     */
    private function jsonResponse(array $data, int $statusCode = 200): HTTPResponse
    {
        $response = HTTPResponse::create();
        $response->setStatusCode($statusCode);
        $response->addHeader('Content-Type', 'application/json; charset=utf-8');
        $response->setBody(json_encode($data));

        return $response;
    }
}
