<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\TicketSystem\Service\TicketAccessPolicy;
use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Service\NotificationFacade;
use SilverStripe\Core\Validation\ValidationResult;
use Clesson\TicketSystem\Form\GridFieldConfig_RepliesInComment;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\TextareaField;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\HasManyList;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * A comment on a ticket with optional threading (parent/replies).
 *
 * Comments form a tree structure via the self-referencing ParentComment relation.
 * Top-level comments have ParentCommentID = 0.
 *
 * @property string $Comment
 * @property int $TicketID
 * @property int $AuthorID
 * @property int $ParentCommentID
 *
 * @method Ticket Ticket()
 * @method Member Author()
 * @method TicketComment ParentComment()
 * @method HasManyList|TicketComment[] Replies()
 *
 * @property-read string $Title
 *
 * @package Clesson\TicketSystem
 * @subpackage Model
 */
class TicketComment extends DataObject
{
    /**
     * @inheritdoc
     */
    private static string $table_name = 'TicketSystem_TicketComment';

    /**
     * @inheritdoc
     */
    private static string $default_sort = '"Created" ASC';

    /**
     * @inheritdoc
     */
    private static string $singular_name = 'Comment';

    /**
     * @inheritdoc
     */
    private static string $plural_name = 'Comments';

    /**
     * @inheritdoc
     */
    private static array $db = [
        'Comment' => 'Text',
    ];

    /**
     * @inheritdoc
     */
    private static array $has_one = [
        'Ticket'        => Ticket::class,
        'Author'        => Member::class,
        'ParentComment' => TicketComment::class,
    ];

    /**
     * @inheritdoc
     */
    private static array $has_many = [
        'Replies' => TicketComment::class . '.ParentComment',
    ];

    /**
     * @inheritdoc
     */
    private static array $cascade_deletes = [
        'Replies',
    ];

    /**
     * @inheritdoc
     */
    private static array $summary_fields = [
        'Author.Name',
        'CommentExcerpt',
        'Replies.Count',
        'Created',
    ];

    /**
     * Returns a truncated excerpt of the comment text.
     *
     * @return string
     */
    public function getCommentExcerpt(): string
    {
        $text = strip_tags((string) $this->Comment);

        if (mb_strlen($text) > 80) {
            return mb_substr($text, 0, 80) . '…';
        }

        return $text;
    }

    /**
     * Returns the nesting depth of this comment (0 = top-level).
     *
     * @return int
     */
    public function getNestingLevel(): int
    {
        $level = 0;
        $comment = $this;

        while ($comment->ParentCommentID > 0 && $level < 10) {
            $comment = $comment->ParentComment();
            if (!$comment || !$comment->exists()) {
                break;
            }
            $level++;
        }

        return $level;
    }

    /**
     * Returns a display title for the comment.
     *
     * @return string
     */
    public function getTitle(): string
    {
        $author = $this->Author()?->getName() ?? _t(__CLASS__ . '.UNKNOWN_AUTHOR', 'Unknown');
        return $author . ' — ' . $this->getCommentExcerpt();
    }

    /**
     * @inheritdoc
     */
    public function populateDefaults(): void
    {
        parent::populateDefaults();

        $currentUser = Security::getCurrentUser();
        if ($currentUser) {
            $this->AuthorID = $currentUser->ID;
        }
    }

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Comment']        = _t(__CLASS__ . '.COMMENT', 'Comment');
        $labels['CommentExcerpt'] = _t(__CLASS__ . '.COMMENT', 'Comment');
        $labels['Author']         = _t(__CLASS__ . '.AUTHOR', 'Author');
        $labels['Author.Name']    = _t(__CLASS__ . '.AUTHOR', 'Author');
        $labels['ParentComment']  = _t(__CLASS__ . '.PARENT_COMMENT', 'Reply to');
        $labels['Replies']        = _t(__CLASS__ . '.REPLIES', 'Replies');
        $labels['Replies.Count']  = _t(__CLASS__ . '.REPLIES_COUNT', 'Replies');
        $labels['Ticket']         = _t(__CLASS__ . '.TICKET', 'Ticket');
        $labels['ID']             = _t('Clesson\TicketSystem\Common.ID', 'ID');
        $labels['Created']        = _t('Clesson\TicketSystem\Common.CREATED', 'Created');
        $labels['LastEdited']     = _t('Clesson\TicketSystem\Common.LAST_EDITED', 'Last edited');
        return $labels;
    }

    /**
     * @inheritdoc
     */
    public function validate(): ValidationResult
    {
        $result = parent::validate();

        if (!$this->Comment) {
            $result->addError(_t(
                'SilverStripe\Forms\Form.FIELDISREQUIRED',
                '{name} is required',
                ['name' => $this->fieldLabel('Comment')]
            ));
        }

        $ticket = $this->TicketID ? $this->Ticket() : $this->ParentComment()?->Ticket();
        if (!$ticket || !$ticket->exists() || $ticket->isArchived() || !TicketAccessPolicy::canAccessTicket($ticket)) {
            $result->addError(_t(
                __CLASS__ . '.TICKET_ACCESS_DENIED',
                'You do not have access to the selected ticket.'
            ));
        }

        if ($this->ParentCommentID) {
            $parent = $this->ParentComment();
            if (
                !$parent
                || !$parent->exists()
                || !TicketAccessPolicy::canAccessTicket($parent->Ticket())
                || ($this->TicketID > 0 && (int) $parent->TicketID !== (int) $this->TicketID)
            ) {
                $result->addError(_t(
                    __CLASS__ . '.PARENT_TICKET_MISMATCH',
                    'A reply must belong to the same ticket as its parent comment.'
                ));
            }
        }

        return $result;
    }

    /**
     * Sets the author and inherits TicketID from the parent comment.
     *
     * @inheritdoc
     */
    public function onBeforeWrite(): void
    {
        parent::onBeforeWrite();

        if (!$this->AuthorID) {
            $currentUser = Security::getCurrentUser();
            if ($currentUser) {
                $this->AuthorID = $currentUser->ID;
            }
        }

        if (!$this->TicketID && $this->ParentCommentID) {
            $parent = $this->ParentComment();
            if ($parent && $parent->exists()) {
                $this->TicketID = $parent->TicketID;
            }
        }
    }

    /**
     * Notifies ticket stakeholders (author, assignee, watchers) about a new comment.
     *
     * @inheritdoc
     */
    public function onAfterWrite(): void
    {
        parent::onAfterWrite();

        if (!$this->TicketID) {
            return;
        }

        $ticket = $this->Ticket();

        if ($ticket && $ticket->exists()) {
            TicketLog::log($ticket, 'COMMENT_ADDED');
        }

        $this->notifyStakeholders();
    }

    /**
     * Sends a notification to ticket author, assignee, and watchers about a new comment.
     * The comment author is excluded from recipients.
     *
     * @return void
     */
    private function notifyStakeholders(): void
    {
        $ticket = $this->Ticket();

        if (!$ticket || !$ticket->exists()) {
            return;
        }

        $recipients = [];
        $seen = [];
        $commentAuthorID = (int) $this->AuthorID;

        // Exclude the comment author from notifications
        $seen[$commentAuthorID] = true;

        $ticketAuthor = $ticket->Author();
        if ($ticketAuthor && $ticketAuthor->exists() && !isset($seen[$ticketAuthor->ID])) {
            if ($this->isMemberNotifiable((int) $ticketAuthor->ID, (int) $ticket->ProjectID)) {
                $recipients[] = $ticketAuthor;
            }
            $seen[$ticketAuthor->ID] = true;
        }

        $assignee = $ticket->Assignee();
        if ($assignee && $assignee->exists() && !isset($seen[$assignee->ID])) {
            if ($this->isMemberNotifiable((int) $assignee->ID, (int) $ticket->ProjectID)) {
                $recipients[] = $assignee;
            }
            $seen[$assignee->ID] = true;
        }

        foreach ($ticket->Watchers() as $watcher) {
            if (!isset($seen[$watcher->ID])) {
                if ($this->isMemberNotifiable((int) $watcher->ID, (int) $ticket->ProjectID)) {
                    $recipients[] = $watcher;
                }
                $seen[$watcher->ID] = true;
            }
        }

        if (empty($recipients)) {
            return;
        }

        $ticketNumber = $ticket->TicketNumber;
        $summary = $ticket->Summary;
        $commentExcerpt = $this->getCommentExcerpt();

        NotificationFacade::create()->sendTicketLocalizedInfo($ticket, $recipients, 'NotifyOnComment', function (Member $recipient) use ($ticketNumber, $summary, $commentExcerpt): array {
            $subject = _t(
                Ticket::class . '.COMMENT_NOTIFICATION_SUBJECT',
                'New comment on {ticket}',
                ['ticket' => $ticketNumber]
            );

            $body = _t(
                Ticket::class . '.COMMENT_NOTIFICATION_BODY',
                'Hello {firstname}, a new comment was added to ticket {ticket} "{summary}": {comment}',
                [
                    'firstname' => $recipient->FirstName,
                    'ticket'    => $ticketNumber,
                    'summary'   => $summary,
                    'comment'   => $commentExcerpt,
                ]
            );

            return [$subject, $body];
        });
    }

    /**
     * Checks if a member has comment notifications enabled for the given project.
     *
     * @param int $memberID
     * @param int $projectID
     * @return bool
     */
    private function isMemberNotifiable(int $memberID, int $projectID): bool
    {
        if ($projectID <= 0 || $memberID <= 0) {
            return true;
        }

        $membership = ProjectMember::get()->filter([
            'ProjectID' => $projectID,
            'MemberID'  => $memberID,
        ])->first();

        if (!$membership) {
            return true;
        }

        return (bool) $membership->NotifyOnComment;
    }

    /**
     * @inheritdoc
     */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();

        $fields->removeByName(['TicketID', 'AuthorID', 'ParentCommentID', 'Replies']);

        /** @var ReadonlyField $authorField */
        $authorField = ReadonlyField::create(
            'AuthorName',
            $this->fieldLabel('Author'),
            $this->Author()?->getName() ?? ''
        );

        /** @var TextareaField $commentField */
        $commentField = TextareaField::create('Comment', $this->fieldLabel('Comment'))
            ->setRows(6);

        $fields->addFieldsToTab('Root.Main', [$authorField, $commentField]);

        if ($this->isInDB()) {
            /** @var GridField $repliesField */
            $repliesField = GridField::create(
                'Replies',
                $this->fieldLabel('Replies'),
                $this->Replies()->filter('TicketID', $this->TicketID),
                GridFieldConfig_RepliesInComment::create()
            );

            $fields->addFieldToTab(
                'Root.' . _t(__CLASS__ . '.TAB_REPLIES', 'Replies'),
                $repliesField
            );
        }

        return $fields;
    }

    /**
     * Ticket users and ticket admins may create comments.
     * Cannot create comments on archived tickets.
     *
     * @param mixed $member
     * @param array $context
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        $parent = $context['Parent'] ?? null;
        $ticket = match (true) {
            $parent instanceof Ticket => $parent,
            $parent instanceof self => $parent->exists() ? $parent->Ticket() : null,
            default => $this->TicketID ? $this->Ticket() : $this->ParentComment()?->Ticket(),
        };

        return $ticket instanceof Ticket
            && !$ticket->isArchived()
            && TicketAccessPolicy::canAccessTicket($ticket, $member);
    }

    /**
     * Only the author or a ticket admin may edit the comment.
     *
     * @param mixed $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        if (!$this->isInDB()) {
            return $this->canCreate($member);
        }

        $currentUser = $member ?: Security::getCurrentUser();
        $ticket = $this->Ticket();
        if (!$ticket || !$ticket->exists() || !TicketAccessPolicy::canAccessTicket($ticket, $currentUser)) {
            return false;
        }

        if (TicketAccessPolicy::isAdministrator($currentUser)) {
            return true;
        }

        return $currentUser && $currentUser->ID === $this->AuthorID;
    }

    /**
     * Only ticket administrators may delete comments.
     *
     * @param mixed $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return TicketAccessPolicy::isAdministrator($member)
            && TicketAccessPolicy::canAccessTicket($this->Ticket(), $member);
    }

    /**
     * Any ticket user or admin may view comments.
     *
     * @param mixed $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        if (!$this->isInDB()) {
            return $this->canCreate($member);
        }

        $ticket = $this->Ticket();
        return $ticket && $ticket->exists() && TicketAccessPolicy::canAccessTicket($ticket, $member);
    }
}
