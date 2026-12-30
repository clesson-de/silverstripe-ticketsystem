<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\TicketSystem\Constant\ProjectRole;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Form\GridFieldConfig_MembersInProject;
use Clesson\TicketSystem\Form\KanbanBoardField;
use Clesson\TicketSystem\Service\TicketReminderStateService;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\NumericField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\TextareaField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\HasManyList;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * A project that groups tickets together.
 *
 * Each project has a unique key (short code) used for generating ticket numbers
 * (e.g. project key "PROJ" → ticket "PROJ-1", "PROJ-2", …).
 *
 * @property string $Name
 * @property string $Key
 * @property string $Description
 * @property int $NextTicketNumber
 * @property int $ConfigID
 * @property int $AuthorID
 *
 * @method TicketSystemConfig Config()
 * @method Member Author()
 * @method HasManyList|Ticket[] Tickets()
 * @method HasManyList|ProjectMember[] Members()
 *
 * @property-read int $TotalEstimateMinutes
 * @property-read int $TotalTimeSpentMinutes
 *
 * @package Clesson\TicketSystem
 * @subpackage Model
 */
class Project extends DataObject
{
    /**
     * @inheritdoc
     */
    private static string $table_name = 'TicketSystem_Project';

    /**
     * @inheritdoc
     */
    private static string $default_sort = '"Name" ASC';

    /**
     * @inheritdoc
     */
    private static string $singular_name = 'Project';

    /**
     * @inheritdoc
     */
    private static string $plural_name = 'Projects';

    /**
     * @inheritdoc
     */
    private static array $db = [
        'Name'             => 'Varchar(150)',
        'Key'              => 'Varchar(10)',
        'Description'      => 'Text',
        'NextTicketNumber' => 'Int',
        'AutoCloseDays'    => 'Int',
        'SlaEscalationDays' => 'Int',
    ];

    /**
     * @inheritdoc
     */
    private static array $has_one = [
        'Config' => TicketSystemConfig::class,
        'Author' => Member::class,
    ];

    /**
     * @inheritdoc
     */
    private static array $has_many = [
        'Tickets' => Ticket::class . '.Project',
        'Members' => ProjectMember::class . '.Project',
    ];

    /**
     * @inheritdoc
     */
    private static array $indexes = [
        'KeyUnique' => ['type' => 'unique', 'columns' => ['Key']],
    ];

    /**
     * @inheritdoc
     */
    private static array $summary_fields = [
        'Key',
        'Name',
    ];

    /**
     * @inheritdoc
     */
    public function populateDefaults(): void
    {
        parent::populateDefaults();
        $this->NextTicketNumber = 1;
        $this->AutoCloseDays = 14;
        $this->SlaEscalationDays = 7;
    }

    /**
     * Sets the author to the current user on first write.
     *
     * @inheritdoc
     */
    public function onBeforeWrite(): void
    {
        parent::onBeforeWrite();

        if ($this->Key) {
            $this->Key = strtoupper((string) $this->Key);
        }

        if (!$this->AuthorID) {
            $currentUser = Security::getCurrentUser();
            // The author becomes project admin. The first ticket of a customer also writes the project.
            if ($currentUser && !TicketAccessPolicy::isCustomerOfProject((int) $this->ID, $currentUser)) {
                $this->AuthorID = $currentUser->ID;
            }
        }
    }

    /**
     * Ensures the author is always a project member with Admin role.
     *
     * @inheritdoc
     */
    public function onAfterWrite(): void
    {
        parent::onAfterWrite();
        $this->syncReminderEpisodes();

        if (!$this->AuthorID) {
            return;
        }

        $existingMembership = ProjectMember::get()->filter([
            'ProjectID' => $this->ID,
            'MemberID'  => $this->AuthorID,
        ])->first();

        if ($existingMembership) {
            if ($existingMembership->Role !== ProjectRole::PROJECT_ADMIN) {
                $existingMembership->Role = ProjectRole::PROJECT_ADMIN;
                $existingMembership->write();
            }
            return;
        }

        $membership = ProjectMember::create();
        $membership->ProjectID = $this->ID;
        $membership->MemberID  = $this->AuthorID;
        $membership->Role      = ProjectRole::PROJECT_ADMIN;
        $membership->write();
    }

    /**
     * Updates ticket episodes when project reminder thresholds change.
     */
    private function syncReminderEpisodes(): void
    {
        if (!$this->isChanged('SlaEscalationDays')) {
            return;
        }
        $stateService = new TicketReminderStateService();
        foreach ($this->Tickets()->filter('ArchivedAt', null) as $ticket) {
            $stateService->syncTicket($ticket);
        }
    }

    /**
     * Returns the total estimated time for all tickets in this project (in minutes).
     *
     * @return int
     */
    public function getTotalEstimateMinutes(): int
    {
        return (int) $this->Tickets()->sum('OriginalEstimateMinutes');
    }

    /**
     * Returns the total time logged across all tickets in this project (in minutes).
     *
     * @return int
     */
    public function getTotalTimeSpentMinutes(): int
    {
        $ticketIds = $this->Tickets()->column('ID');

        if (empty($ticketIds)) {
            return 0;
        }

        return (int) WorkLog::get()->filter('TicketID', $ticketIds)->sum('TimeSpentMinutes');
    }

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Name']             = _t(__CLASS__ . '.NAME', 'Name');
        $labels['Key']              = _t(__CLASS__ . '.KEY', 'Project key');
        $labels['Description']      = _t(__CLASS__ . '.DESCRIPTION', 'Description');
        $labels['NextTicketNumber'] = _t(__CLASS__ . '.NEXT_TICKET_NUMBER', 'Next ticket number');
        $labels['Tickets']          = _t(__CLASS__ . '.TICKETS', 'Tickets');
        $labels['Author']           = _t(__CLASS__ . '.AUTHOR', 'Author');
        $labels['Members']          = _t(__CLASS__ . '.MEMBERS', 'Members');
        $labels['TotalEstimate']    = _t(__CLASS__ . '.TOTAL_ESTIMATE', 'Estimated');
        $labels['TotalTimeSpent']   = _t(__CLASS__ . '.TOTAL_TIME_SPENT', 'Time logged');
        $labels['AutoCloseDays']    = _t(__CLASS__ . '.AUTO_CLOSE_DAYS', 'Auto-close after days in "Done"');
        $labels['SlaEscalationDays'] = _t(__CLASS__ . '.SLA_ESCALATION_DAYS', 'SLA escalation after days without activity');
        $labels['ID']               = _t('Clesson\TicketSystem\Common.ID', 'ID');
        $labels['Created']          = _t('Clesson\TicketSystem\Common.CREATED', 'Created');
        $labels['LastEdited']       = _t('Clesson\TicketSystem\Common.LAST_EDITED', 'Last edited');
        return $labels;
    }

    /**
     * @inheritdoc
     */
    public function validate(): ValidationResult
    {
        $result = parent::validate();

        if (!$this->Name) {
            $result->addError(_t(
                'SilverStripe\Forms\Form.FIELDISREQUIRED',
                '{name} is required',
                ['name' => $this->fieldLabel('Name')]
            ));
        }

        if (!$this->Key) {
            $result->addError(_t(
                'SilverStripe\Forms\Form.FIELDISREQUIRED',
                '{name} is required',
                ['name' => $this->fieldLabel('Key')]
            ));
        } elseif (!preg_match('/^[A-Z0-9]{1,10}$/', (string) $this->Key)) {
            $result->addError(_t(
                __CLASS__ . '.KEY_INVALID',
                'Project key may only contain uppercase letters (A-Z) and digits (0-9), max. 10 characters.'
            ));
        }

        if (!$this->Description) {
            $result->addError(_t(
                'SilverStripe\Forms\Form.FIELDISREQUIRED',
                '{name} is required',
                ['name' => $this->fieldLabel('Description')]
            ));
        }

        return $result;
    }

    /**
     * @inheritdoc
     */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();

        $fields->removeByName(['ConfigID', 'NextTicketNumber', 'Tickets', 'Members', 'AuthorID', 'AutoCloseDays', 'SlaEscalationDays']);

        /** @var TextField $nameField */
        $nameField = TextField::create('Name', $this->fieldLabel('Name'));

        /** @var TextField $keyField */
        $keyField = TextField::create('Key', $this->fieldLabel('Key'))
            ->setMaxLength(10)
            ->setDescription(_t(__CLASS__ . '.KEY_DESCRIPTION', 'Short project identifier, e.g. "PROJ". Used for ticket numbers.'));

        /** @var TextareaField $descriptionField */
        $descriptionField = TextareaField::create('Description', $this->fieldLabel('Description'));

        /** @var ReadonlyField $authorField */
        $authorField = ReadonlyField::create(
            'AuthorName',
            $this->fieldLabel('Author'),
            $this->Author()?->getName() ?? ''
        );

        $fields->addFieldsToTab('Root.Main', [$nameField, $keyField, $descriptionField, $authorField]);

        /** @var NumericField $autoCloseDaysField */
        $autoCloseDaysField = NumericField::create('AutoCloseDays', $this->fieldLabel('AutoCloseDays'));

        /** @var NumericField $slaEscalationDaysField */
        $slaEscalationDaysField = NumericField::create('SlaEscalationDays', $this->fieldLabel('SlaEscalationDays'));

        $fields->addFieldsToTab('Root.Main', [$autoCloseDaysField, $slaEscalationDaysField]);

        if ($this->isInDB()) {
            /** @var KanbanBoardField $kanbanField */
            $kanbanField = KanbanBoardField::create(
                'KanbanBoard',
                null,
                $this->Tickets()->filter('ArchivedAt', null),
                TicketStatus::options()
            );

            $fields->addFieldToTab('Root.KanbanBoard', $kanbanField);

            $fields->fieldByName('Root.KanbanBoard')->setTitle(
                _t(__CLASS__ . '.TAB_KANBAN', 'Kanban Board')
            );

            // Move Kanban tab before Main
            $rootTabSet = $fields->fieldByName('Root');
            $kanbanTab = $rootTabSet->fieldByName('KanbanBoard');
            if ($kanbanTab) {
                $rootTabSet->removeByName('KanbanBoard');
                $rootTabSet->insertBefore('Main', $kanbanTab);
            }

            /** @var GridField $membersField */
            $membersField = GridField::create(
                'Members',
                '',
                $this->Members(),
                GridFieldConfig_MembersInProject::create()
            );

            $fields->addFieldToTab('Root.Main', $membersField);
        }

        $fields->fieldByName('Root.Main')->setTitle(
            _t(__CLASS__ . '.TAB_PROJECT', 'Project')
        );

        return $fields;
    }

    /**
     * Generates the next ticket number and increments the counter.
     *
     * @return string e.g. "PROJ-42"
     */
    public function generateTicketNumber(): string
    {
        $number = $this->NextTicketNumber ?: 1;
        $ticketNumber = $this->Key . '-' . $number;

        $this->NextTicketNumber = $number + 1;
        $this->write();

        return $ticketNumber;
    }

    /**
     * Only ticket administrators may create projects.
     *
     * @param mixed $member
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        return TicketAccessPolicy::isAdministrator($member);
    }

    /**
     * Only ticket administrators may edit projects.
     *
     * @param mixed $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        return TicketAccessPolicy::isAdministrator($member);
    }

    /**
     * Only ticket administrators may delete projects.
     *
     * @param mixed $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return TicketAccessPolicy::isAdministrator($member);
    }

    /**
     * Project members and ticket administrators may view projects. The CMS also asks for new records.
     *
     * @param mixed $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        if (!$this->isInDB()) {
            return $this->canCreate($member);
        }

        return TicketAccessPolicy::canAccessProject($this, $member);
    }
}
