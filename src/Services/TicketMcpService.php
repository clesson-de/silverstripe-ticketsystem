<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\TicketPermission;
use Clesson\TicketSystem\Constant\TicketPriority;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Constant\TicketType;
use Clesson\TicketSystem\Helper\TimeEstimateHelper;
use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketComment;
use Mcp\Server\Exception\ToolCallException;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;

/**
 * Exposes a bounded ticket domain API under one non-administrative integration identity.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
class TicketMcpService
{
    /**
     * The only ticket fields accepted by the integration.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public const ALLOWED_FIELDS = [
        'Summary', 'Description', 'Status', 'Priority', 'TicketType',
        'StartDate', 'DueDate', 'OriginalEstimate',
    ];

    /** Fields searched with literal substring matching. */
    private const SEARCH_FIELDS = ['Summary', 'Description', 'TicketNumber'];

    /**
     * Maximum number of records materialized by any list.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public const MAX_LIMIT = 100;

    /**
     * Maximum summary length matching the model's Varchar.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public const MAX_SUMMARY_LENGTH = 255;

    /**
     * Maximum estimate length matching the model's Varchar.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public const MAX_ESTIMATE_LENGTH = 30;

    /**
     * Bounds free text inputs and protects the comment Text column.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public const MAX_TEXT_LENGTH = 65535;

    /**
     * Largest minute count supported by the model's signed Int column.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private const MAX_ESTIMATE_MINUTES = 2147483647;

    /**
     * Working-time units used by TimeEstimateHelper.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private const ESTIMATE_UNITS = ['w' => 2400, 'd' => 480, 'h' => 60, 'm' => 1];

    /**
     * Stores the integration identity without borrowing the caller's permissions.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public function __construct(private readonly Member $member)
    {
    }

    /**
     * Lists a page of accessible projects, ordered by ID.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public function listProjects(int $limit = 50, int $offset = 0): array
    {
        return $this->asMember(function () use ($limit, $offset): array {
            $this->validatePagination($limit, $offset);
            $projects = TicketAccessPolicy::accessibleProjects($this->member)->sort('ID')->limit($limit, $offset);
            $result = [];
            foreach ($projects as $project) {
                $result[] = ['id' => (int) $project->ID, 'name' => $project->Name, 'key' => $project->Key];
            }
            return $result;
        });
    }

    /**
     * Searches accessible tickets before applying bounded SQL pagination.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public function listTickets(?int $projectId = null, string $search = '', int $limit = 50, int $offset = 0): array
    {
        return $this->asMember(function () use ($projectId, $search, $limit, $offset): array {
            $result = [];
            foreach ($this->filteredTickets($projectId, $search, $limit, $offset) as $ticket) {
                $result[] = $this->ticketData($ticket);
            }
            return $result;
        });
    }

    /**
     * Reads a ticket with a page of comments and enough metadata to retrieve the remainder.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public function getTicket(int $ticketId, int $commentsLimit = 100, int $commentsOffset = 0): array
    {
        return $this->asMember(function () use ($ticketId, $commentsLimit, $commentsOffset): array {
            $this->validatePagination($commentsLimit, $commentsOffset);
            $ticket = $this->accessibleTicket($ticketId);
            $result = $this->ticketData($ticket);
            $result['commentsTotal'] = $ticket->Comments()->count();
            $result['commentsOffset'] = $commentsOffset;
            $result['comments'] = [];
            $comments = $ticket->Comments()->sort(['Created' => 'ASC', 'ID' => 'ASC']);
            foreach ($comments->limit($commentsLimit, $commentsOffset) as $comment) {
                $result['comments'][] = $this->commentData($comment);
            }
            return $result;
        });
    }

    /**
     * Creates a ticket in an accessible project with the integration member as author.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public function createTicket(int $projectId, array $fields): array
    {
        return $this->asMember(function () use ($projectId, $fields): array {
            $this->requireProject($projectId);
            $ticket = Ticket::create(['ProjectID' => $projectId, 'AuthorID' => (int) $this->member->ID]);
            if (!$ticket->canCreate($this->member)) {
                throw $this->accessDenied();
            }
            $this->applyFields($ticket, $fields, true);
            $this->save($ticket);
            return $this->ticketData($ticket);
        });
    }

    /**
     * Updates allowlisted fields without permitting project reassignment.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public function updateTicket(int $ticketId, array $fields): array
    {
        return $this->asMember(function () use ($ticketId, $fields): array {
            $ticket = $this->editableTicket($ticketId);
            $this->applyFields($ticket, $fields);
            $this->save($ticket);
            return $this->ticketData($ticket);
        });
    }

    /**
     * Creates a top-level comment authored by the integration member, internal unless stated otherwise.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public function addComment(int $ticketId, string $comment, bool $customerVisible = false): array
    {
        return $this->asMember(function () use ($ticketId, $comment, $customerVisible): array {
            $ticket = $this->editableTicket($ticketId);
            $this->validateText($comment, self::MAX_TEXT_LENGTH, true);
            $record = TicketComment::create([
                'TicketID' => (int) $ticket->ID, 'AuthorID' => (int) $this->member->ID, 'Comment' => $comment,
                'CustomerVisible' => $customerVisible,
            ]);
            if (!$record->canCreate($this->member, ['Parent' => $ticket])) {
                throw $this->accessDenied();
            }
            $this->save($record);
            return $this->commentData($record);
        });
    }

    /**
     * Assigns a persisted project member, or clears assignment with member ID zero.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public function assignTicket(int $ticketId, int $memberId): array
    {
        return $this->asMember(function () use ($ticketId, $memberId): array {
            if ($memberId < 0) {
                throw $this->invalidInput();
            }
            $ticket = $this->editableTicket($ticketId);
            $this->requireAssignee((int) $ticket->ProjectID, $memberId);
            $ticket->AssigneeID = $memberId;
            $this->save($ticket);
            return $this->ticketData($ticket);
        });
    }

    /**
     * Restores the original caller even when identity, access or model validation fails.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function asMember(callable $operation): array
    {
        $previous = Security::getCurrentUser();
        try {
            Security::setCurrentUser($this->member);
            $this->validateMember();
            return $operation();
        } catch (ValidationException $exception) {
            throw new ToolCallException(
                _t(__CLASS__ . '.VALIDATION_FAILED', 'The submitted ticket data failed model validation.')
                    . ' ' . implode(' ', array_column($exception->getResult()->getMessages(), 'message')),
                0,
                $exception
            );
        } finally {
            Security::setCurrentUser($previous);
        }
    }

    /**
     * Rejects anonymous, unpersisted, administrative and non-ticket identities.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function validateMember(): void
    {
        if (
            !$this->member->isInDB()
            || !Member::get()->byID((int) $this->member->ID)
            || TicketAccessPolicy::isAdministrator($this->member)
            || !Permission::check(TicketPermission::USER, 'any', $this->member)
        ) {
            throw new ToolCallException(_t(
                __CLASS__ . '.INVALID_MEMBER',
                'The integration member must be a persisted, non-administrative ticket user.'
            ));
        }
    }

    /**
     * Validates direct callers as well as schema-validated SDK calls.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function validateListInput(?int $projectId, string $search, int $limit, int $offset): void
    {
        $this->validatePagination($limit, $offset);
        $this->validateText($search, self::MAX_SUMMARY_LENGTH);
        if ($projectId !== null) {
            $this->requireProject($projectId);
        }
    }

    /**
     * Enforces the same bounded pagination for projects, tickets and comments.
     */
    private function validatePagination(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_LIMIT || $offset < 0) {
            throw $this->invalidInput();
        }
    }

    /**
     * Applies access, search and pagination in SQL before materializing records.
     *
     * @return DataList<Ticket>
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function filteredTickets(?int $projectId, string $search, int $limit, int $offset): DataList
    {
        $this->validateListInput($projectId, $search, $limit, $offset);
        $tickets = TicketAccessPolicy::accessibleTickets($this->member);
        if ($projectId !== null) {
            $tickets = $tickets->filter('ProjectID', $projectId);
        }
        if ($search !== '') {
            $tickets = $this->searchTickets($tickets, $search);
        }
        return $tickets->sort('ID')->limit($limit, $offset);
    }

    /**
     * Uses an explicit LIKE escape so percent, underscore and backslash stay literal.
     */
    private function searchTickets(DataList $tickets, string $search): DataList
    {
        $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $clauses = [];
        foreach (self::SEARCH_FIELDS as $field) {
            $column = DataObject::getSchema()->sqlColumnForField(Ticket::class, $field);
            $comparison = DB::get_conn()->comparisonClause($column, null, false, false, null, true);
            $clauses[$comparison . " ESCAPE '!'"] = $pattern;
        }
        return $tickets->whereAny($clauses);
    }

    /**
     * Uses one indistinguishable error for missing and inaccessible projects.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function requireProject(int $projectId): void
    {
        if ($projectId <= 0 || !TicketAccessPolicy::canAccessProject($projectId, $this->member)) {
            throw $this->accessDenied();
        }
    }

    /**
     * Fetches only within the integration member's accessible ticket scope.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function accessibleTicket(int $ticketId): Ticket
    {
        $ticket = $ticketId > 0
            ? TicketAccessPolicy::accessibleTickets($this->member)->byID($ticketId)
            : null;
        if (!$ticket) {
            throw $this->accessDenied();
        }
        return $ticket;
    }

    /**
     * Rejects archived tickets and applies the model's edit policy.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function editableTicket(int $ticketId): Ticket
    {
        $ticket = $this->accessibleTicket($ticketId);
        if ($ticket->isArchived() || !$ticket->canEdit($this->member)) {
            throw $this->accessDenied();
        }
        return $ticket;
    }

    /**
     * Rechecks assignment eligibility even when the submitted assignee is unchanged.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function requireAssignee(int $projectId, int $memberId): void
    {
        if ($memberId === 0) {
            return;
        }
        $assignee = Member::get()->byID($memberId);
        $membership = ProjectMember::get()->filter(['ProjectID' => $projectId, 'MemberID' => $memberId])->exists();
        if (!$assignee || !$membership || !TicketAccessPolicy::canAccessProject($projectId, $assignee)) {
            throw $this->accessDenied();
        }
    }

    /**
     * Validates every supplied field before applying any change.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function applyFields(Ticket $ticket, array $fields, bool $creating = false): void
    {
        if (array_diff(array_keys($fields), self::ALLOWED_FIELDS) || ($creating && !isset($fields['Summary']))) {
            throw $this->invalidInput();
        }
        foreach ($fields as $field => $value) {
            $this->validateField($field, $value);
        }
        $ticket->update($fields);
        if ($ticket->isChanged('Status') && $ticket->Status === TicketStatus::CLOSED && !$ticket->canClose()) {
            throw $this->accessDenied();
        }
    }

    /**
     * Supplements model validation with explicit scalar, enum, length and syntax checks.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function validateField(string $field, mixed $value): void
    {
        if (in_array($field, ['StartDate', 'DueDate'], true)) {
            $this->validateDate($value);
            return;
        }
        if (!is_string($value)) {
            throw $this->invalidInput();
        }
        $maximum = match ($field) {
            'Summary' => self::MAX_SUMMARY_LENGTH,
            'OriginalEstimate' => self::MAX_ESTIMATE_LENGTH,
            default => self::MAX_TEXT_LENGTH,
        };
        $this->validateText($value, $maximum, $field === 'Summary');
        $this->validateFieldValue($field, $value);
    }

    /**
     * Checks enumerated values and the estimate's complete syntax.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function validateFieldValue(string $field, string $value): void
    {
        $options = match ($field) {
            'Status' => TicketStatus::options(),
            'Priority' => TicketPriority::options(),
            'TicketType' => TicketType::options(),
            default => null,
        };
        if ($options !== null && !array_key_exists($value, $options)) {
            throw $this->invalidInput();
        }
        if ($field === 'OriginalEstimate') {
            $this->validateEstimate($value);
        }
    }

    /**
     * Rejects malformed UTF-8, oversize strings and empty required text.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function validateText(string $value, int $maximum, bool $required = false): void
    {
        if (
            !mb_check_encoding($value, 'UTF-8')
            || mb_strlen($value, 'UTF-8') > $maximum
            || ($maximum === self::MAX_TEXT_LENGTH && strlen($value) > $maximum)
            || ($required && trim($value) === '')
        ) {
            throw $this->invalidInput();
        }
    }

    /**
     * Accepts empty dates for clearing, otherwise requires a real ISO calendar date.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function validateDate(mixed $value): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (!is_string($value) || preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts) !== 1) {
            throw $this->invalidInput();
        }
        if (!checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw $this->invalidInput();
        }
    }

    /**
     * Checks the whole input before invoking the deliberately permissive estimate parser.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function validateEstimate(string $value): void
    {
        $value = trim($value);
        if ($value === '') {
            return;
        }
        if (preg_match('/\A(?:\d+\s*[wdhm]\s*)+\z/i', $value) !== 1) {
            throw $this->invalidInput();
        }
        preg_match_all('/(\d+)\s*([wdhm])/i', $value, $parts, PREG_SET_ORDER);
        $minutes = 0.0;
        foreach ($parts as $part) {
            $minutes += (float) $part[1] * self::ESTIMATE_UNITS[strtolower($part[2])];
        }
        if ($minutes > self::MAX_ESTIMATE_MINUTES || TimeEstimateHelper::parseToMinutes($value) < 0) {
            throw $this->invalidInput();
        }
    }

    /**
     * Runs the existing model validation explicitly before persistence.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function save(DataObject $record): void
    {
        $result = $record->validate();
        if (!$result->isValid()) {
            throw new ValidationException($result);
        }
        $record->write();
    }

    /**
     * Serializes only the documented ticket fields, never ORM maps or relations.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function ticketData(Ticket $ticket): array
    {
        $result = [
            'id' => (int) $ticket->ID, 'ticketNumber' => $ticket->TicketNumber,
            'projectId' => (int) $ticket->ProjectID, 'authorId' => (int) $ticket->AuthorID,
            'assigneeId' => (int) $ticket->AssigneeID, 'archivedAt' => $ticket->ArchivedAt,
        ];
        foreach (self::ALLOWED_FIELDS as $field) {
            $result[$field] = $ticket->getField($field);
        }
        return $result;
    }

    /**
     * Serializes only the documented comment fields.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function commentData(TicketComment $comment): array
    {
        return [
            'id' => (int) $comment->ID, 'authorId' => (int) $comment->AuthorID,
            'comment' => $comment->Comment, 'created' => $comment->Created,
            'parentCommentId' => (int) $comment->ParentCommentID,
            'customerVisible' => (bool) $comment->CustomerVisible,
        ];
    }

    /**
     * Avoids disclosing whether inaccessible domain records exist.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function accessDenied(): ToolCallException
    {
        return new ToolCallException(_t(
            __CLASS__ . '.ACCESS_DENIED',
            'The requested record is unavailable or this operation is not permitted.'
        ));
    }

    /**
     * Reports invalid direct service inputs without exposing submitted values.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private function invalidInput(): ToolCallException
    {
        return new ToolCallException(_t(__CLASS__ . '.INVALID_INPUT', 'The supplied tool input is invalid.'));
    }
}
