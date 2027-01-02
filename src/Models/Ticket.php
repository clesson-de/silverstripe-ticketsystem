<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\TicketSystem\Constant\ProjectRole;
use Clesson\TicketSystem\Constant\TicketPriority;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Constant\TicketType;
use Clesson\TicketSystem\Helper\TimeEstimateHelper;
use Clesson\TicketSystem\Service\CustomerTicketPolicy;
use Clesson\TicketSystem\Service\NotificationFacade;
use Clesson\TicketSystem\Service\TicketReminderStateService;
use Clesson\TicketSystem\Service\TicketAttachmentProtectionService;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\AssetAdmin\Forms\UploadField;
use SilverStripe\Assets\File;
use SilverStripe\Forms\DateField;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use Clesson\TicketSystem\Form\GridFieldConfig_CommentsInTicket;
use Clesson\TicketSystem\Form\GridFieldConfig_LinksInTicket;
use Clesson\TicketSystem\Form\GridFieldConfig_LogInTicket;
use Clesson\TicketSystem\Form\GridFieldConfig_WorkLogsInTicket;
use SilverStripe\Forms\HTMLEditor\HTMLEditorField;
use SilverStripe\Forms\ListboxField;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\ORM\HasManyList;
use SilverStripe\ORM\ManyManyList;
use SilverStripe\ORM\Relation;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;
use RuntimeException;

/**
 * A ticket (issue/Vorgang) within a project.
 *
 * @property string $TicketNumber
 * @property string $Summary
 * @property string $Description
 * @property string $Priority
 * @property string $Status
 * @property string $TicketType
 * @property string $StartDate
 * @property string $DueDate
 * @property string $OrderNumber
 * @property string $OriginalEstimate
 * @property int $OriginalEstimateMinutes
 * @property string $ArchivedAt
 * @property int $ProjectID
 * @property int $AssigneeID
 * @property int $AuthorID
 *
 * @method Project Project()
 * @method Member Assignee()
 * @method Member Author()
 * @method HasManyList|TicketLink[] Links()
 * @method HasManyList|TicketComment[] Comments()
 * @method HasManyList|TicketLog[] LogEntries()
 * @method HasManyList|WorkLog[] WorkLogs()
 * @method Relation<File>|File[] Attachments()
 * @method ManyManyList|Member[] Watchers()
 *
 * @property-read string $Title
 * @property-read int $TotalTimeSpentMinutes
 *
 * @package Clesson\TicketSystem
 * @subpackage Model
 */
class Ticket extends DataObject
{
    /**
     * @inheritdoc
     */
    private static string $table_name = 'TicketSystem_Ticket';

    /**
     * @inheritdoc
     */
    private static string $default_sort = '"Created" DESC';

    /**
     * @inheritdoc
     */
    private static string $singular_name = 'Ticket';

    /**
     * @inheritdoc
     */
    private static string $plural_name = 'Tickets';

    /**
     * @inheritdoc
     */
    private static array $db = [
        'TicketNumber'            => 'Varchar(20)',
        'Summary'                 => 'Varchar(255)',
        'Description'             => 'HTMLText',
        'Priority'                => 'Varchar(20)',
        'Status'                  => 'Varchar(20)',
        'TicketType'              => 'Varchar(20)',
        'StartDate'               => 'Date',
        'DueDate'                 => 'Date',
        'OrderNumber'             => 'Varchar(50)',
        'OriginalEstimate'        => 'Varchar(30)',
        'OriginalEstimateMinutes' => 'Int',
        'ArchivedAt'              => 'DBDatetime',
    ];

    /**
     * @inheritdoc
     */
    private static array $has_one = [
        'Project'    => Project::class,
        'Assignee'   => Member::class,
        'Author'     => Member::class,
    ];

    /**
     * @inheritdoc
     */
    private static array $has_many = [
        'Links'      => TicketLink::class . '.SourceTicket',
        'Comments'   => TicketComment::class . '.Ticket',
        'LogEntries' => TicketLog::class . '.Ticket',
        'WorkLogs'   => WorkLog::class . '.Ticket',
    ];

    /**
     * @inheritdoc
     */
    private static array $many_many = [
        'Attachments' => File::class,
        'Watchers'    => Member::class,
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
    private static array $indexes = [
        'TicketNumberUnique' => ['type' => 'unique', 'columns' => ['TicketNumber']],
    ];

    /**
     * Fields tracked for activity log changes.
     */
    private const TRACKED_FIELDS = [
        'Summary',
        'Description',
        'Priority',
        'Status',
        'StartDate',
        'DueDate',
        'OrderNumber',
        'OriginalEstimate',
        'ProjectID',
        'TicketType',
        'AssigneeID',
    ];

    /**
     * Stores field names that changed before write, for use in onAfterWrite.
     *
     * @var array<string>
     */
    private array $changedFieldNames = [];

    /**
     * Whether this is a new record being written for the first time.
     */
    private bool $isNewRecord = false;

    /**
     * Whether the assignee was changed during this write cycle.
     */
    private bool $assigneeChanged = false;

    /**
     * Previous status value before write (for detailed logging).
     */
    private ?string $previousStatus = null;

    /**
     * Previous priority value before write (for detailed logging).
     */
    private ?string $previousPriority = null;

    /**
     * Previous assignee ID before write (for detailed logging).
     */
    private int $previousAssigneeID = 0;

    /**
     * @inheritdoc
     */
    private static array $summary_fields = [
        'TicketNumber',
        'Summary',
        'Priority',
        'Status',
        'Assignee.Name',
    ];

    /**
     * @inheritdoc
     */
    public function populateDefaults(): void
    {
        parent::populateDefaults();
        $this->Priority = TicketPriority::NORMAL;
        $this->Status   = TicketStatus::OPEN;
    }

    /**
     * Returns the ticket number and summary as title.
     *
     * @return string
     */
    public function getTitle(): string
    {
        return trim($this->TicketNumber . ' ' . $this->Summary);
    }

    /**
     * Returns the total time logged across all work logs in minutes.
     *
     * @return int
     */
    public function getTotalTimeSpentMinutes(): int
    {
        return (int) $this->WorkLogs()->sum('TimeSpentMinutes');
    }

    /**
     * Protects selected files as soon as they are attached to a ticket.
     *
     * @return Relation<File>
     */
    public function Attachments(): Relation
    {
        return (new TicketAttachmentProtectionService())->protectOnAdd($this->getManyManyComponents('Attachments'));
    }

    /**
     * Returns all comments in tree order (parent followed by its replies, recursively).
     *
     * The result stays a relation: without the ticket the CMS would refuse to add a comment.
     *
     * @return HasManyList<TicketComment>
     */
    public function getTreeOrderedComments(): HasManyList
    {
        $comments = $this->Comments();
        $ids = $this->sortAsTree($comments->sort(['Created' => 'ASC', 'ID' => 'ASC'])->map('ID', 'ParentCommentID')->toArray());
        if (!$ids) {
            return $comments;
        }

        $column = DataObject::getSchema()->sqlColumnForField(TicketComment::class, 'ID');
        $cases = array_map(static fn (int $position, int $id): string => "WHEN $id THEN $position", array_keys($ids), $ids);

        return $comments->orderBy("CASE $column " . implode(' ', $cases) . ' ELSE ' . count($ids) . ' END');
    }

    /**
     * Puts every comment directly behind its parent.
     *
     * @param array<int, int|string> $parents Parent ID by comment ID, oldest first
     * @param int $parentID
     * @return list<int>
     */
    private function sortAsTree(array $parents, int $parentID = 0): array
    {
        $ids = [];
        foreach (array_keys(array_map('intval', $parents), $parentID, true) as $id) {
            array_push($ids, $id, ...$this->sortAsTree($parents, $id));
        }

        return $ids;
    }

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['TicketNumber']            = _t(__CLASS__ . '.TICKET_NUMBER', 'Ticket number');
        $labels['Summary']                 = _t(__CLASS__ . '.SUMMARY', 'Summary');
        $labels['Description']             = _t(__CLASS__ . '.DESCRIPTION', 'Description');
        $labels['Priority']                = _t(__CLASS__ . '.PRIORITY', 'Priority');
        $labels['Status']                  = _t(__CLASS__ . '.STATUS', 'Status');
        $labels['StartDate']               = _t(__CLASS__ . '.START_DATE', 'Start date');
        $labels['DueDate']                 = _t(__CLASS__ . '.DUE_DATE', 'Due date');
        $labels['OrderNumber']             = _t(__CLASS__ . '.ORDER_NUMBER', 'Order number');
        $labels['OriginalEstimate']        = _t(__CLASS__ . '.ORIGINAL_ESTIMATE', 'Original estimate');
        $labels['OriginalEstimateMinutes'] = _t(__CLASS__ . '.ORIGINAL_ESTIMATE_MINUTES', 'Estimate (minutes)');
        $labels['Project']                 = _t(__CLASS__ . '.PROJECT', 'Project');
        $labels['TicketType']              = _t(__CLASS__ . '.TICKET_TYPE', 'Type');
        $labels['Assignee']                = _t(__CLASS__ . '.ASSIGNEE', 'Assignee');
        $labels['Author']                  = _t(__CLASS__ . '.AUTHOR', 'Author');
        $labels['Links']                   = _t(__CLASS__ . '.LINKS', 'Linked tickets');
        $labels['Comments']                = _t(__CLASS__ . '.COMMENTS', 'Comments');
        $labels['LogEntries']              = _t(__CLASS__ . '.LOG_ENTRIES', 'Activity log');
        $labels['WorkLogs']                = _t(__CLASS__ . '.WORK_LOGS', 'Work logs');
        $labels['Attachments']             = _t(__CLASS__ . '.ATTACHMENTS', 'Attachments');
        $labels['Watchers']                = _t(__CLASS__ . '.WATCHERS', 'Watchers');
        $labels['ArchivedAt']              = _t(__CLASS__ . '.ARCHIVED_AT', 'Archived at');
        $labels['ID']                      = _t('Clesson\TicketSystem\Common.ID', 'ID');
        $labels['Created']                 = _t('Clesson\TicketSystem\Common.CREATED', 'Created');
        $labels['LastEdited']              = _t('Clesson\TicketSystem\Common.LAST_EDITED', 'Last edited');
        return $labels;
    }

    /**
     * @inheritdoc
     */
    public function validate(): ValidationResult
    {
        $result = parent::validate();
        $isCustomer = CustomerTicketPolicy::isCustomerWrite($this);

        if (!$this->Summary) {
            $result->addError(_t(
                'SilverStripe\Forms\Form.FIELDISREQUIRED',
                '{name} is required',
                ['name' => $this->fieldLabel('Summary')]
            ));
        }

        if (!$this->ProjectID) {
            $result->addError(_t(
                'SilverStripe\Forms\Form.FIELDISREQUIRED',
                '{name} is required',
                ['name' => $this->fieldLabel('Project')]
            ));
        } elseif (!Project::get()->byID((int) $this->ProjectID)) {
            $result->addError(_t(
                __CLASS__ . '.PROJECT_INVALID',
                'The selected project does not exist.'
            ));
        } elseif (!$isCustomer && !TicketAccessPolicy::canAccessProject((int) $this->ProjectID)) {
            $result->addError(_t(
                __CLASS__ . '.PROJECT_ACCESS_DENIED',
                'You must be a member of the selected project to create or move tickets there.'
            ));
        }

        if (
            $this->AssigneeID
            && $this->ProjectID
            && (
                !$this->isInDB()
                || $this->isChanged('AssigneeID')
                || $this->isChanged('ProjectID')
            )
        ) {
            $assignee = $this->Assignee();
            $membership = ProjectMember::get()->filter([
                'ProjectID' => $this->ProjectID,
                'MemberID' => $this->AssigneeID,
            ])->first();
            if (
                !$membership
                || !$assignee
                || !TicketAccessPolicy::canAccessProject((int) $this->ProjectID, $assignee)
            ) {
                $result->addError(_t(
                    __CLASS__ . '.ASSIGNEE_PROJECT_ACCESS_DENIED',
                    'The assignee must have ticket access to the selected project.'
                ));
            }
        }

        if ($this->isInDB() && $this->isChanged('ProjectID') && !TicketAccessPolicy::isAdministrator()) {
            $result->addError(_t(
                __CLASS__ . '.PROJECT_CHANGE_ADMIN_ONLY',
                'Only ticket administrators may change a ticket project.'
            ));
        }

        if ($isCustomer && !CustomerTicketPolicy::allowsTicketWrite($this)) {
            $result->addError(_t(
                __CLASS__ . '.CUSTOMER_CHANGE_NOT_ALLOWED',
                'Customers are not allowed to make this change.'
            ));
        }

        if ($this->isInDB() && !$isCustomer && !TicketAccessPolicy::canEditTicket($this)) {
            $result->addError(_t(
                __CLASS__ . '.SOURCE_PROJECT_ACCESS_DENIED',
                'You must have access to the ticket\'s existing project to edit it.'
            ));
        }

        if ($this->isChanged('Status') && $this->Status === TicketStatus::CLOSED) {
            if (!$this->canClose()) {
                $result->addError(_t(
                    __CLASS__ . '.CLOSE_NOT_ALLOWED',
                    'Only the ticket author, a project admin, or a project lead may close this ticket.'
                ));
            }
        }

        return $result;
    }

    /**
     * Generates the ticket number before first write.
     *
     * @inheritdoc
     */
    public function onBeforeWrite(): void
    {
        parent::onBeforeWrite();

        $this->isNewRecord = !$this->isInDB();
        $this->changedFieldNames = $this->detectChangedFields();
        $this->assigneeChanged = $this->isChanged('AssigneeID') && (int) $this->AssigneeID > 0;

        if ($this->isChanged('Status')) {
            $changed = $this->getChangedFields(['Status']);
            $this->previousStatus = $changed['Status']['before'] ?? null;
        }

        if ($this->isChanged('Priority')) {
            $changed = $this->getChangedFields(['Priority']);
            $this->previousPriority = $changed['Priority']['before'] ?? null;
        }

        if ($this->isChanged('AssigneeID')) {
            $changed = $this->getChangedFields(['AssigneeID']);
            $this->previousAssigneeID = (int) ($changed['AssigneeID']['before'] ?? 0);
        }

        if (!$this->AuthorID) {
            $currentUser = Security::getCurrentUser();
            if ($currentUser) {
                $this->AuthorID = $currentUser->ID;
            }
        }

        if (!$this->TicketNumber && $this->ProjectID) {
            $project = $this->Project();
            if ($project && $project->exists()) {
                $this->TicketNumber = $project->generateTicketNumber();
            }
        }

        if ($this->isChanged('OriginalEstimate')) {
            $this->OriginalEstimateMinutes = TimeEstimateHelper::parseToMinutes((string) $this->OriginalEstimate);
        }
    }

    /**
     * Logs activity after write — creation or field changes.
     *
     * @inheritdoc
     */
    public function onAfterWrite(): void
    {
        parent::onAfterWrite();
        (new TicketReminderStateService())->syncTicket($this);
        $this->protectAttachments();

        if ($this->isNewRecord) {
            TicketLog::log($this, 'CREATED');
            $this->notifyProjectLeads();
            return;
        }

        if (empty($this->changedFieldNames)) {
            return;
        }

        $this->logDetailedChanges();

        if ($this->assigneeChanged) {
            $this->notifyAssignee();
        }

        if (in_array('Status', $this->changedFieldNames, true)) {
            $this->notifyAuthorOnStatusChange();
        }
    }

    /**
     * Removes technical reminder history only after permanent ticket deletion.
     */
    protected function onAfterDelete(): void
    {
        parent::onAfterDelete();

        TicketReminderState::get()->filter('TicketID', $this->ID)->removeAll();
        TicketReminderDelivery::get()->filter('TicketID', $this->ID)->removeAll();
    }

    /**
     * Protects existing-file selections and uploaded attachments after relation writes.
     */
    private function protectAttachments(): void
    {
        $protection = new TicketAttachmentProtectionService();
        foreach ($this->Attachments() as $file) {
            $protection->protect($file);
        }
    }

    /**
     * Logs detailed change entries for specific fields, plus a generic entry for remaining fields.
     *
     * @return void
     */
    private function logDetailedChanges(): void
    {
        $remaining = $this->changedFieldNames;

        if ($this->previousStatus !== null && in_array('Status', $remaining, true)) {
            TicketLog::log($this, 'STATUS_CHANGED', [
                'old' => TicketStatus::label($this->previousStatus),
                'new' => TicketStatus::label($this->Status),
            ]);
            $remaining = array_diff($remaining, ['Status']);
        }

        if ($this->previousPriority !== null && in_array('Priority', $remaining, true)) {
            TicketLog::log($this, 'PRIORITY_CHANGED', [
                'old' => TicketPriority::label($this->previousPriority),
                'new' => TicketPriority::label($this->Priority),
            ]);
            $remaining = array_diff($remaining, ['Priority']);
        }

        if (in_array('AssigneeID', $remaining, true) && (int) $this->AssigneeID > 0) {
            $assigneeName = $this->Assignee()?->getName() ?? '';
            TicketLog::log($this, 'ASSIGNEE_CHANGED', [
                'name' => $assigneeName,
            ]);
            $remaining = array_diff($remaining, ['AssigneeID']);
        }

        if (!empty($remaining)) {
            $labels = array_map(fn(string $field): string => $this->fieldLabel($field), $remaining);
            TicketLog::log($this, 'FIELDS_CHANGED', [
                'fields' => implode(', ', $labels),
            ]);
        }
    }

    /**
     * Sends an info notification to the newly assigned member.
     *
     * @return void
     */
    private function notifyAssignee(): void
    {
        $assignee = $this->Assignee();

        if (!$assignee || !$assignee->exists()) {
            return;
        }

        if (!$this->isMemberNotifiable((int) $assignee->ID, 'NotifyOnAssigned')) {
            return;
        }

        $ticketNumber = $this->TicketNumber;
        $summary = $this->Summary;

        NotificationFacade::create()->sendTicketLocalizedInfo($this, [$assignee], 'NotifyOnAssigned', function (Member $recipient) use ($ticketNumber, $summary): array {
            $subject = _t(
                Ticket::class . '.ASSIGNED_SUBJECT',
                'Ticket assigned: {ticket}',
                ['ticket' => $ticketNumber]
            );

            $body = _t(
                Ticket::class . '.ASSIGNED_BODY',
                'Hello {firstname}, the ticket {ticket} "{summary}" has been assigned to you.',
                [
                    'firstname' => $recipient->FirstName,
                    'ticket'    => $ticketNumber,
                    'summary'   => $summary,
                ]
            );

            return [$subject, $body];
        });
    }

    /**
     * Notifies the ticket author when the status changes, if they opted in via ProjectMember settings.
     *
     * @return void
     */
    private function notifyAuthorOnStatusChange(): void
    {
        if (!$this->AuthorID || !$this->ProjectID) {
            return;
        }

        $author = $this->Author();

        if (!$author || !$author->exists()) {
            return;
        }

        // Don't notify if the author is the one making the change
        $currentUser = Security::getCurrentUser();
        if ($currentUser && (int) $currentUser->ID === (int) $this->AuthorID) {
            return;
        }

        $membership = ProjectMember::get()->filter([
            'ProjectID' => $this->ProjectID,
            'MemberID'  => $this->AuthorID,
        ])->first();

        if (!$membership || !$membership->NotifyOnOwnTicketStatusChange) {
            return;
        }

        $ticketNumber = $this->TicketNumber;
        $summary = $this->Summary;
        $newStatus = TicketStatus::label($this->Status);

        NotificationFacade::create()->sendTicketLocalizedInfo($this, [$author], 'NotifyOnOwnTicketStatusChange', function (Member $recipient) use ($ticketNumber, $summary, $newStatus): array {
            $subject = _t(
                Ticket::class . '.STATUS_CHANGED_SUBJECT',
                'Status changed: {ticket}',
                ['ticket' => $ticketNumber]
            );

            $body = _t(
                Ticket::class . '.STATUS_CHANGED_BODY',
                'Hello {firstname}, the status of ticket {ticket} "{summary}" has been changed to "{status}".',
                [
                    'firstname' => $recipient->FirstName,
                    'ticket'    => $ticketNumber,
                    'summary'   => $summary,
                    'status'    => $newStatus,
                ]
            );

            return [$subject, $body];
        });
    }

    /**
     * Notifies project leads about a newly created ticket.
     *
     * The ticket author is excluded from the notification recipients.
     *
     * @return void
     */
    private function notifyProjectLeads(): void
    {
        if (!$this->ProjectID) {
            return;
        }

        $leadMemberships = ProjectMember::get()->filter([
            'ProjectID' => $this->ProjectID,
            'Role'      => [ProjectRole::PROJECT_ADMIN, ProjectRole::PROJECT_LEAD],
        ]);

        $recipients = [];

        foreach ($leadMemberships as $membership) {
            $member = $membership->Member();

            if (!$member || !$member->exists()) {
                continue;
            }

            // Do not notify the ticket author
            if ((int) $member->ID === (int) $this->AuthorID) {
                continue;
            }

            if (!$membership->NotifyOnNewTicket) {
                continue;
            }

            $recipients[] = $member;
        }

        if (empty($recipients)) {
            return;
        }

        $ticketNumber = $this->TicketNumber;
        $summary = $this->Summary;

        NotificationFacade::create()->sendTicketLocalizedInfo($this, $recipients, 'NotifyOnNewTicket', function (Member $recipient) use ($ticketNumber, $summary): array {
            $subject = _t(
                Ticket::class . '.CREATED_SUBJECT',
                'New ticket: {ticket}',
                ['ticket' => $ticketNumber]
            );

            $body = _t(
                Ticket::class . '.CREATED_BODY',
                'Hello {firstname}, a new ticket {ticket} "{summary}" has been created in your project.',
                [
                    'firstname' => $recipient->FirstName,
                    'ticket'    => $ticketNumber,
                    'summary'   => $summary,
                ]
            );

            return [$subject, $body];
        });
    }

    /**
     * Checks if a member has the given notification setting enabled for this ticket's project.
     *
     * @param int $memberID
     * @param string $settingField
     * @return bool
     */
    private function isMemberNotifiable(int $memberID, string $settingField): bool
    {
        if (!$this->ProjectID || $memberID <= 0) {
            return true;
        }

        $membership = ProjectMember::get()->filter([
            'ProjectID' => $this->ProjectID,
            'MemberID'  => $memberID,
        ])->first();

        if (!$membership) {
            return true;
        }

        return (bool) $membership->$settingField;
    }

    /**
     * Detects which tracked fields have been changed.
     *
     * @return array<string>
     */
    private function detectChangedFields(): array
    {
        $changed = [];

        foreach (self::TRACKED_FIELDS as $field) {
            if ($this->isChanged($field)) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    /**
     * @inheritdoc
     */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();

        $fields->removeByName([
            'TicketNumber',
            'Summary',
            'Description',
            'TicketType',
            'Status',
            'StartDate',
            'DueDate',
            'OrderNumber',
            'OriginalEstimate',
            'OriginalEstimateMinutes',
            'Links',
            'Comments',
            'LogEntries',
            'WorkLogs',
            'Attachments',
            'Watchers',
            'ProjectID',
            'AssigneeID',
            'AuthorID',
            'ArchivedAt',
        ]);

        /** @var TextField $ticketNumberField */
        $ticketNumberField = TextField::create('TicketNumber', $this->fieldLabel('TicketNumber'))
            ->setReadonly(true);

        /** @var ReadonlyField $authorField */
        $authorField = ReadonlyField::create(
            'AuthorName',
            $this->fieldLabel('Author'),
            $this->Author()?->getName() ?? ''
        );

        /** @var DropdownField $projectField */
        $projectField = DropdownField::create(
            'ProjectID',
            $this->fieldLabel('Project'),
            TicketAccessPolicy::accessibleProjects()->map('ID', 'Name')
        )->setEmptyString(_t(__CLASS__ . '.SELECT_PROJECT', '-- Select project --'));
        if ($this->isInDB() && !TicketAccessPolicy::isAdministrator()) {
            $projectField->setDisabled(true);
        }

        /** @var DropdownField $ticketTypeField */
        $ticketTypeField = DropdownField::create(
            'TicketType',
            $this->fieldLabel('TicketType'),
            TicketType::options()
        )->setEmptyString(_t(__CLASS__ . '.SELECT_TYPE', '-- Select type --'));

        /** @var TextField $summaryField */
        $summaryField = TextField::create('Summary', $this->fieldLabel('Summary'));

        /** @var DropdownField $priorityField */
        $priorityField = DropdownField::create('Priority', $this->fieldLabel('Priority'), TicketPriority::options());

        /** @var DropdownField $statusField */
        $statusField = DropdownField::create('Status', $this->fieldLabel('Status'), TicketStatus::options());

        /** @var DropdownField $assigneeField */
        $assigneeField = DropdownField::create(
            'AssigneeID',
            $this->fieldLabel('Assignee'),
            ProjectMember::get()
                ->filter('ProjectID', $this->ProjectID)
                ->exclude('Role', ProjectRole::CLIENT)
                ->map('MemberID', 'Member.Name')
        )->setEmptyString(_t(__CLASS__ . '.SELECT_ASSIGNEE', '-- Select assignee --'));

        /** @var DateField $startDateField */
        $startDateField = DateField::create('StartDate', $this->fieldLabel('StartDate'));

        /** @var DateField $dueDateField */
        $dueDateField = DateField::create('DueDate', $this->fieldLabel('DueDate'));

        /** @var TextField $orderNumberField */
        $orderNumberField = TextField::create('OrderNumber', $this->fieldLabel('OrderNumber'));

        /** @var TextField $originalEstimateField */
        $originalEstimateField = TextField::create('OriginalEstimate', $this->fieldLabel('OriginalEstimate'))
            ->setDescription(_t(__CLASS__ . '.ESTIMATE_DESCRIPTION', 'e.g. 4d, 5h 30m, 2w 3d'));

        /** @var HTMLEditorField $descriptionField */
        $descriptionField = HTMLEditorField::create('Description', $this->fieldLabel('Description'));
        $descriptionField->setEditorConfig('Ticket_Description_EditorConfig');

        $fields->addFieldsToTab('Root.Main', [
            $projectField,
            $ticketTypeField,
            $summaryField,
            $ticketNumberField,
            $authorField,
            $priorityField,
        ]);

        if ($this->isInDB() && $this->Summary) {
            $duplicateWarning = $this->buildDuplicateWarning();
            if ($duplicateWarning !== null) {
                $fields->addFieldToTab('Root.Main', $duplicateWarning, 'Priority');
            }
        }

        if ($this->isInDB()) {
            $fields->addFieldToTab('Root.Main', $statusField);
        }

        $fields->addFieldsToTab('Root.Main', [
            $assigneeField,
            $startDateField,
            $dueDateField,
            $orderNumberField,
            $originalEstimateField,
        ]);

        if ($this->isInDB()) {
            /** @var ReadonlyField $totalTimeSpentField */
            $totalTimeSpentField = ReadonlyField::create(
                'TotalTimeSpentDisplay',
                _t(__CLASS__ . '.TOTAL_TIME_SPENT', 'Time logged'),
                TimeEstimateHelper::formatFromMinutes($this->getTotalTimeSpentMinutes()) ?: '—'
            );

            $fields->addFieldToTab('Root.Main', $totalTimeSpentField);
        }

        /** @var HTMLEditorField $descriptionField */
        $descriptionField = HTMLEditorField::create('Description', $this->fieldLabel('Description'));
        $descriptionField->setEditorConfig('Ticket_Description_EditorConfig');

        $fields->addFieldToTab('Root.Main', $descriptionField);

        if ($this->isInDB()) {
            /** @var GridField $commentsField */
            $commentsField = GridField::create(
                'Comments',
                '',
                $this->getTreeOrderedComments(),
                GridFieldConfig_CommentsInTicket::create()
            );
            $commentsField->setModelClass(TicketComment::class);

            $fields->addFieldToTab(
                'Root.' . _t(__CLASS__ . '.TAB_COMMENTS', 'Comments'),
                $commentsField
            );

            /** @var UploadField $attachmentsField */
            $attachmentsField = UploadField::create('Attachments', $this->fieldLabel('Attachments'));
            $attachmentsField->setFolderName('TicketSystem/Attachments/' . $this->TicketNumber);
            $attachmentsField->setDescription(_t(
                __CLASS__ . '.ATTACHMENTS_DESCRIPTION',
                'Customers of the project can see these files. Attach internal files to an internal comment.'
            ));

            $fields->addFieldToTab(
                'Root.' . _t(__CLASS__ . '.TAB_ATTACHMENTS', 'Attachments'),
                $attachmentsField
            );

            /** @var GridField $linksField */
            $visibleLinks = $this->Links();
            $accessibleTicketIDs = TicketAccessPolicy::accessibleTickets()->column('ID');
            $visibleLinks = $accessibleTicketIDs
                ? $visibleLinks->filter('TargetTicketID', $accessibleTicketIDs)
                : $visibleLinks->filter('ID', 0);
            $linksField = GridField::create(
                'Links',
                '',
                $visibleLinks,
                GridFieldConfig_LinksInTicket::create()
            );

            $fields->addFieldToTab(
                'Root.' . _t(__CLASS__ . '.TAB_LINKS', 'Linked tickets'),
                $linksField
            );

            /** @var GridField $workLogsField */
            $workLogsField = GridField::create(
                'WorkLogs',
                '',
                $this->WorkLogs(),
                GridFieldConfig_WorkLogsInTicket::create()
            );

            $fields->addFieldToTab(
                'Root.' . _t(__CLASS__ . '.TAB_WORK_LOGS', 'Work logs'),
                $workLogsField
            );

            /** @var GridField $logField */
            $logField = GridField::create(
                'LogEntries',
                $this->fieldLabel('LogEntries'),
                $this->LogEntries(),
                GridFieldConfig_LogInTicket::create()
            );

            $fields->addFieldToTab(
                'Root.' . _t(__CLASS__ . '.TAB_LOG', 'Activity log'),
                $logField
            );

            /** @var ListboxField $watchersField */
            $watchersField = ListboxField::create(
                'Watchers',
                $this->fieldLabel('Watchers'),
                ProjectMember::get()
                    ->filter('ProjectID', $this->ProjectID)
                    ->map('MemberID', 'Member.Name')
                    ->toArray()
            );

            $fields->addFieldToTab('Root.Main', $watchersField);
        }

        return $fields;
    }

    /**
     * Checks for similar open tickets and builds a warning LiteralField.
     *
     * @return LiteralField|null
     */
    private function buildDuplicateWarning(): ?LiteralField
    {
        $words = array_filter(explode(' ', $this->Summary), fn(string $w): bool => mb_strlen($w) >= 4);

        if (empty($words)) {
            return null;
        }

        $similar = TicketAccessPolicy::accessibleTickets()
            ->filterAny(['Summary:PartialMatch' => array_values($words)])
            ->filter('Status:not', TicketStatus::CLOSED)
            ->exclude('ID', $this->ID)
            ->limit(5);

        if ($similar->count() === 0) {
            return null;
        }

        $items = [];
        foreach ($similar as $ticket) {
            $items[] = htmlspecialchars($ticket->TicketNumber . ' — ' . $ticket->Summary);
        }

        $label = _t(__CLASS__ . '.DUPLICATE_WARNING', 'Possible duplicates found:');
        $html = '<div class="alert alert-warning" style="margin:8px 0;">'
            . '<strong>' . $label . '</strong><ul><li>'
            . implode('</li><li>', $items)
            . '</li></ul></div>';

        return LiteralField::create('DuplicateWarning', $html);
    }

    /**
     * Ticket users and ticket admins may create tickets. Customers use CustomerTicketService.
     *
     * @param mixed $member
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        return TicketAccessPolicy::hasTicketPermission($member);
    }

    /**
     * Ticket users may edit tickets in their persisted source project; admins have global access.
     * Archived tickets cannot be edited. Customers use CustomerTicketService. New tickets follow canCreate();
     * validate() checks their project.
     *
     * @param mixed $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        if ($this->isArchived()) {
            return false;
        }

        if (!$this->isInDB()) {
            return $this->canCreate($member);
        }

        return TicketAccessPolicy::canEditTicket($this, $member);
    }

    /**
     * Only ticket administrators may delete already-archived tickets.
     * Non-archived tickets cannot be deleted directly — they must be archived first.
     *
     * @param mixed $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        if (!$this->isArchived()) {
            return false;
        }
        return TicketAccessPolicy::isAdministrator($member)
            && TicketAccessPolicy::canAccessTicket($this, $member);
    }

    /**
     * Only administrators may restore archived tickets.
     *
     * @param mixed $member
     * @return bool
     */
    public function canRestore($member = null): bool
    {
        return $this->isArchived()
            && TicketAccessPolicy::isAdministrator($member)
            && TicketAccessPolicy::canAccessTicket($this, $member);
    }

    /**
     * The project team, ticket administrators and customers of the project may view tickets. New tickets
     * follow canCreate().
     *
     * @param mixed $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        if (!$this->isInDB()) {
            return $this->canCreate($member);
        }

        return TicketAccessPolicy::canViewTicket($this, $member);
    }

    /**
     * Checks whether the current user is allowed to close this ticket.
     *
     * Allowed: ticket author, ticket admin (system permission), or project lead/admin (project role).
     *
     * @return bool
     */
    public function canClose(): bool
    {
        $currentUser = Security::getCurrentUser();

        if (!$currentUser) {
            return false;
        }

        if (!TicketAccessPolicy::canViewTicket($this, $currentUser)) {
            return false;
        }

        if (TicketAccessPolicy::isAdministrator($currentUser)) {
            return true;
        }

        if ($this->AuthorID === $currentUser->ID) {
            return true;
        }

        if (!$this->ProjectID) {
            return false;
        }

        $membership = ProjectMember::get()->filter([
            'ProjectID' => $this->ProjectID,
            'MemberID'  => $currentUser->ID,
        ])->first();

        if (!$membership) {
            return false;
        }

        return $membership->Role === ProjectRole::PROJECT_ADMIN
            || $membership->Role === ProjectRole::PROJECT_LEAD;
    }

    /**
     * Checks whether this ticket is archived (soft-deleted).
     *
     * @return bool
     */
    public function isArchived(): bool
    {
        return (bool) $this->ArchivedAt;
    }

    /**
     * Archives this ticket (soft-delete). Sets ArchivedAt to the current timestamp.
     *
     * @return void
     */
    public function archive(): void
    {
        if (!$this->canEdit()) {
            throw new RuntimeException('Only a ticket editor may archive this ticket.');
        }
        $this->ArchivedAt = DBDatetime::now()->getValue();
        $this->write();
        TicketLog::log($this, 'ARCHIVED');
    }

    /**
     * Restores an archived ticket.
     *
     * @return void
     */
    public function restore(): void
    {
        if (!$this->canRestore()) {
            throw new RuntimeException('Only a ticket administrator may restore this ticket.');
        }
        $this->ArchivedAt = null;
        $this->write();
        TicketLog::log($this, 'RESTORED');
    }
}
