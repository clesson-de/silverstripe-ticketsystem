<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\TicketSystem\Constant\CommentVisibility;
use Clesson\TicketSystem\Constant\ProjectRole;
use Clesson\TicketSystem\Service\CustomerTicketPolicy;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use Clesson\TicketSystem\Service\TicketAttachmentProtectionService;
use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Service\NotificationFacade;
use SilverStripe\Core\Validation\ValidationResult;
use Clesson\TicketSystem\Form\GridFieldConfig_RepliesInComment;
use SilverStripe\AssetAdmin\Forms\UploadField;
use SilverStripe\Assets\File;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\FormField;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\OptionsetField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\Validation\CompositeValidator;
use SilverStripe\Forms\Validation\RequiredFieldsValidator;
use SilverStripe\Forms\TextareaField;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\HasManyList;
use SilverStripe\ORM\ManyManyList;
use SilverStripe\ORM\Relation;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * A comment on a ticket with optional threading (parent/replies).
 *
 * Comments form a tree structure via the self-referencing ParentComment relation.
 * Top-level comments have ParentCommentID = 0.
 *
 * A comment is internal unless CustomerVisible is set. Existing comments and comments of the team
 * therefore never reach a customer by accident. Replies to an internal comment are always internal.
 * In the CMS the team has to choose who reads a new comment, nothing is preselected.
 *
 * @property string $Comment
 * @property bool $CustomerVisible
 * @property int $TicketID
 * @property int $AuthorID
 * @property int $ParentCommentID
 *
 * @method Ticket Ticket()
 * @method Member Author()
 * @method TicketComment ParentComment()
 * @method HasManyList|TicketComment[] Replies()
 * @method ManyManyList|File[] Attachments()
 *
 * @property-read string $Title
 * @property-read string|null $Visibility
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
        'Comment'         => 'Text',
        'CustomerVisible' => 'Boolean',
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
    private static array $many_many = [
        'Attachments' => File::class,
    ];

    /**
     * @inheritdoc
     */
    private static array $owns = [
        'Attachments',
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
     * Whether this is a new record being written for the first time.
     */
    private bool $isNewRecord = false;

    /**
     * Protects selected files as soon as they are attached to a comment.
     *
     * @return Relation<File>
     */
    public function Attachments(): Relation
    {
        return (new TicketAttachmentProtectionService())->protectOnAdd($this->getManyManyComponents('Attachments'));
    }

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
        $labels['CustomerVisible'] = _t(__CLASS__ . '.CUSTOMER_VISIBLE', 'Visible to the customer');
        $labels['Visibility']     = _t(__CLASS__ . '.VISIBILITY', 'Who may read this comment?');
        $labels['Attachments']    = _t(__CLASS__ . '.ATTACHMENTS', 'Attachments');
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
        if (!$ticket || !$ticket->exists() || $ticket->isArchived() || !TicketAccessPolicy::canViewTicket($ticket)) {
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
                || !TicketAccessPolicy::canViewTicket($parent->Ticket())
                || ($this->TicketID > 0 && (int) $parent->TicketID !== (int) $this->TicketID)
            ) {
                $result->addError(_t(
                    __CLASS__ . '.PARENT_TICKET_MISMATCH',
                    'A reply must belong to the same ticket as its parent comment.'
                ));
            }
        }

        if (TicketAccessPolicy::isCustomerOfTicket($ticket) && !CustomerTicketPolicy::allowsCommentWrite($this)) {
            $result->addError(_t(
                Ticket::class . '.CUSTOMER_CHANGE_NOT_ALLOWED',
                'Customers are not allowed to make this change.'
            ));
        }

        return $result;
    }

    /**
     * Sets the author, inherits TicketID from the parent comment and settles the visibility.
     *
     * @inheritdoc
     */
    public function onBeforeWrite(): void
    {
        parent::onBeforeWrite();
        $this->isNewRecord = !$this->isInDB();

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

        if (TicketAccessPolicy::isCustomerOfTicket($this->Ticket())) {
            $this->CustomerVisible = true;
        } elseif ($this->ParentCommentID && !$this->ParentComment()->CustomerVisible) {
            $this->CustomerVisible = false;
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
        $this->protectAttachments();
        $this->hideReplies();

        // An edited comment is not a new one
        if (!$this->TicketID || !$this->isNewRecord) {
            return;
        }

        $ticket = $this->Ticket();

        if ($ticket && $ticket->exists()) {
            TicketLog::log($ticket, 'COMMENT_ADDED');
        }

        $this->notifyStakeholders();
    }

    /**
     * Protects existing-file selections and uploaded attachments after relation writes.
     *
     * @return void
     */
    private function protectAttachments(): void
    {
        $protection = new TicketAttachmentProtectionService();
        foreach ($this->Attachments() as $file) {
            $protection->protect($file);
        }
    }

    /**
     * Makes the replies internal together with their parent; each reply passes it on.
     *
     * @return void
     */
    private function hideReplies(): void
    {
        if ($this->CustomerVisible) {
            return;
        }

        foreach ($this->Replies()->filter('CustomerVisible', true) as $reply) {
            $reply->CustomerVisible = false;
            $reply->write();
        }
    }

    /**
     * Returns the project leads if a customer wrote on a ticket nobody is assigned to.
     *
     * @param Ticket $ticket
     * @return array<Member>
     */
    private function getLeadsForUnassignedTicket(Ticket $ticket): array
    {
        if ((int) $ticket->AssigneeID > 0 || !TicketAccessPolicy::isCustomerOfTicket($ticket, $this->Author())) {
            return [];
        }

        $leadIDs = ProjectMember::get()->filter([
            'ProjectID' => $ticket->ProjectID,
            'Role'      => [ProjectRole::PROJECT_ADMIN, ProjectRole::PROJECT_LEAD],
        ])->column('MemberID');

        return $leadIDs ? Member::get()->filter('ID', $leadIDs)->toArray() : [];
    }

    /**
     * Sends a notification to ticket author, assignee, and watchers about a new comment.
     * The comment author is excluded from recipients, customers also from internal comments.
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

        foreach ($this->getLeadsForUnassignedTicket($ticket) as $lead) {
            if (!isset($seen[$lead->ID])) {
                $recipients[] = $lead;
                $seen[$lead->ID] = true;
            }
        }

        $recipients = array_filter($recipients, fn(Member $recipient): bool => $this->canView($recipient));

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

        $fields->removeByName(['TicketID', 'AuthorID', 'ParentCommentID', 'Replies', 'CustomerVisible', 'Attachments']);

        /** @var ReadonlyField $authorField */
        $authorField = ReadonlyField::create(
            'AuthorName',
            $this->fieldLabel('Author'),
            $this->Author()?->getName() ?? ''
        );

        /** @var TextareaField $commentField */
        $commentField = TextareaField::create('Comment', $this->fieldLabel('Comment'))
            ->setRows(6);

        $fields->addFieldsToTab('Root.Main', [$authorField, $commentField, $this->createVisibilityField()]);

        if ($this->isInDB()) {
            /** @var UploadField $attachmentsField */
            $attachmentsField = UploadField::create('Attachments', $this->fieldLabel('Attachments'));
            $attachmentsField->setFolderName('TicketSystem/Attachments/' . $this->Ticket()->TicketNumber);
            $fields->addFieldToTab('Root.Main', $attachmentsField);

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
     * A reply to an internal comment offers no choice, because it stays internal anyway.
     *
     * @return FormField
     */
    private function createVisibilityField(): FormField
    {
        $label = $this->fieldLabel('Visibility');
        if ($this->ParentCommentID && !$this->ParentComment()->CustomerVisible) {
            return ReadonlyField::create('VisibilityInfo', $label, CommentVisibility::label(CommentVisibility::INTERNAL))
                ->setDescription(_t(__CLASS__ . '.VISIBILITY_PARENT', 'Replies to an internal comment are always internal.'));
        }

        return OptionsetField::create('Visibility', $label, CommentVisibility::options());
    }

    /**
     * Returns who may read the comment, or null for a new comment, so that the form preselects nothing.
     *
     * @return string|null
     */
    public function getVisibility(): ?string
    {
        return match (true) {
            !$this->isInDB() => null,
            (bool) $this->CustomerVisible => CommentVisibility::CUSTOMER,
            default => CommentVisibility::INTERNAL,
        };
    }

    /**
     * Stores the choice made in the form, called by the form itself.
     *
     * @param mixed $value
     * @return void
     */
    public function saveVisibility(mixed $value): void
    {
        $this->CustomerVisible = $value === CommentVisibility::CUSTOMER;
    }

    /**
     * @inheritdoc
     */
    public function getCMSCompositeValidator(): CompositeValidator
    {
        return parent::getCMSCompositeValidator()
            ->addValidator(RequiredFieldsValidator::create(['Comment', 'Visibility']));
    }

    /**
     * The project team and customers of the project may create comments.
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
            && TicketAccessPolicy::canViewTicket($ticket, $member);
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
        if (!$ticket || !$ticket->exists() || !$this->canView($currentUser)) {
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
     * The project team may view all comments, customers only those released to them.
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
        return TicketAccessPolicy::canAccessTicket($ticket, $member)
            || ($this->CustomerVisible && TicketAccessPolicy::isCustomerOfTicket($ticket, $member));
    }
}
