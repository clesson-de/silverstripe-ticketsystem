<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\Silverstripe\Dashboard\Forms\DashboardField;
use Clesson\TicketSystem\Constant\TicketPermission;
use Clesson\TicketSystem\Form\GridFieldConfig_ActivitiesInConfig;
use Clesson\TicketSystem\Form\GridFieldConfig_ArchivedTickets;
use Clesson\TicketSystem\Form\GridFieldConfig_ProjectsInConfig;
use Clesson\TicketSystem\Form\GridFieldConfig_TicketsInConfig;
use Clesson\TicketSystem\Helper\NotificationServiceRegistry;
use Clesson\TicketSystem\Model\Activity;
use Clesson\TicketSystem\Panel\RecentTicketsPanel;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use Clesson\TicketSystem\Service\TicketReminderStateService;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\NumericField;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\HasManyList;
use SilverStripe\Security\PermissionProvider;
use SilverStripe\Core\Validation\ValidationResult;

/**
 * Singleton configuration record for the ticket system.
 *
 * Holds all projects and ticket types. Managed via SingleRecordAdmin.
 *
 * @property string $Title
 * @property string $NotificationService
 * @property int $InactiveThresholdDays
 * @property int $ReminderCooldownHours
 *
 * @method HasManyList|Project[] Projects()
 *
 * @package Clesson\TicketSystem
 * @subpackage Model
 */
class TicketSystemConfig extends DataObject implements PermissionProvider
{
    /**
     * @inheritdoc
     */
    private static string $table_name = 'TicketSystem_Config';

    /**
     * @inheritdoc
     */
    private static string $default_sort = '"ID" ASC';

    /**
     * @inheritdoc
     */
    private static string $singular_name = 'Ticket system configuration';

    /**
     * @inheritdoc
     */
    private static string $plural_name = 'Ticket system configurations';

    /**
     * @inheritdoc
     */
    private static array $db = [
        'Title'                => 'Varchar(100)',
        'NotificationService'  => 'Varchar(255)',
        'InactiveThresholdDays' => 'Int',
        'ReminderCooldownHours' => 'Int',
    ];

    /**
     * @inheritdoc
     */
    private static array $has_many = [
        'Projects' => Project::class . '.Config',
    ];

    /**
     * @inheritdoc
     */
    public function populateDefaults(): void
    {
        parent::populateDefaults();
        $this->Title = 'Ticket System';
        $this->InactiveThresholdDays = 14;
        $this->ReminderCooldownHours = 24;
    }

    /**
     * Reconciles inactive ticket episodes when the configured threshold changes.
     */
    protected function onAfterWrite(): void
    {
        parent::onAfterWrite();
        if ($this->isChanged('InactiveThresholdDays')) {
            // The framework clears the cache only after this hook. Until then currentRecord() returns the old
            // threshold or, for the first record, nothing, and would create the next record without end.
            $this->flushCache();
            $stateService = new TicketReminderStateService();
            foreach (Ticket::get()->filter('ArchivedAt', null) as $ticket) {
                $stateService->syncTicket($ticket);
            }
        }
    }

    /**
     * Validates the configured cooldown when it has been explicitly supplied.
     *
     * @return ValidationResult
     */
    public function validate(): ValidationResult
    {
        $result = parent::validate();
        if (
            (int) $this->ReminderCooldownHours < 1
            && (!$this->isInDB() || $this->isChanged('ReminderCooldownHours'))
        ) {
            $result->addError(_t(
                __CLASS__ . '.REMINDER_COOLDOWN_INVALID',
                'Reminder cooldown must be at least one hour.'
            ));
        }
        return $result;
    }

    /**
     * Returns the single configuration record, creating one if none exists.
     *
     * @return static
     */
    public static function currentRecord(): static
    {
        $record = static::get()->setUseCache(true)->first();

        if (!$record) {
            $record = static::create();
            $record->write();
        }

        return $record;
    }

    /**
     * Ensures at least one record exists after dev/build.
     *
     * @inheritdoc
     */
    public function requireDefaultRecords(): void
    {
        parent::requireDefaultRecords();

        if (static::get()->count() === 0) {
            $record = static::create();
            $record->write();
            DB::alteration_message('Created default TicketSystemConfig record', 'created');
        }
    }

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Title']                = _t(__CLASS__ . '.TITLE', 'Title');
        $labels['NotificationService']  = _t(__CLASS__ . '.NOTIFICATION_SERVICE', 'Notification service');
        $labels['InactiveThresholdDays'] = _t(__CLASS__ . '.INACTIVE_THRESHOLD_DAYS', 'Inactive ticket reminder after days');
        $labels['ReminderCooldownHours'] = _t(__CLASS__ . '.REMINDER_COOLDOWN_HOURS', 'Reminder cooldown (hours)');
        $labels['Projects']             = _t(__CLASS__ . '.PROJECTS', 'Projects');
        $labels['TicketTypes'] = _t(__CLASS__ . '.TICKET_TYPES', 'Ticket types');
        $labels['ID']          = _t('Clesson\TicketSystem\Common.ID', 'ID');
        $labels['Created']     = _t('Clesson\TicketSystem\Common.CREATED', 'Created');
        $labels['LastEdited']  = _t('Clesson\TicketSystem\Common.LAST_EDITED', 'Last edited');
        return $labels;
    }

    /**
     * @inheritdoc
     */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();

        $fields->removeByName(['Title', 'NotificationService', 'InactiveThresholdDays', 'ReminderCooldownHours', 'Projects']);

        $this->addDashboardTab($fields);
        $this->addTicketsTab($fields);
        $this->addProjectsTab($fields);
        $this->addAdministrationTab($fields);
        $this->addArchiveTab($fields);

        return $fields;
    }

    /**
     * Adds the Dashboard tab with a DashboardField.
     *
     * @param FieldList $fields
     * @return void
     */
    private function addDashboardTab(FieldList $fields): void
    {
        /** @var DashboardField $dashboardField */
        $dashboardField = DashboardField::create('TicketDashboard', 'ticketsystem');
        $dashboardField->setDefaultPanels([
            RecentTicketsPanel::class,
        ]);
        $dashboardField->setAllowedPanels([
            RecentTicketsPanel::class,
        ]);

        $fields->addFieldToTab('Root.Main', $dashboardField);

        $fields->fieldByName('Root.Main')->setTitle(
            _t(__CLASS__ . '.TAB_DASHBOARD', 'Dashboard')
        );
    }

    /**
     * Adds the Tickets tab with an all-tickets GridField and filters.
     *
     * @param FieldList $fields
     * @return void
     */
    private function addTicketsTab(FieldList $fields): void
    {
        /** @var GridField $ticketsField */
        $ticketsField = GridField::create(
            'AllTickets',
            '',
            TicketAccessPolicy::accessibleTickets()->filter('ArchivedAt', null),
            GridFieldConfig_TicketsInConfig::create()
        );
        $ticketsField->setModelClass(Ticket::class);

        $fields->addFieldToTab(
            'Root.' . _t(__CLASS__ . '.TAB_TICKETS', 'Tickets'),
            $ticketsField
        );
    }

    /**
     * Adds the Projects tab with a tickets overview grouped by project.
     *
     * @param FieldList $fields
     * @return void
     */
    private function addProjectsTab(FieldList $fields): void
    {
        /** @var GridField $projectsField */
        $projectsField = GridField::create(
            'Projects',
            '',
            TicketAccessPolicy::accessibleProjects(),
            GridFieldConfig_ProjectsInConfig::create()
        );

        $fields->addFieldToTab(
            'Root.' . _t(__CLASS__ . '.TAB_ADMINISTRATION', 'Administration')
                . '.' . _t(__CLASS__ . '.TAB_PROJECTS', 'Projects'),
            $projectsField
        );
    }

    /**
     * Adds the Administration tab with settings and ticket types.
     *
     * @param FieldList $fields
     * @return void
     */
    private function addAdministrationTab(FieldList $fields): void
    {
        /** @var DropdownField $notificationServiceField */
        $notificationServiceField = DropdownField::create(
            'NotificationService',
            $this->fieldLabel('NotificationService'),
            NotificationServiceRegistry::getAvailableServices()
        )->setEmptyString(_t(__CLASS__ . '.SELECT_NOTIFICATION_SERVICE', '-- Select notification service --'));

        /** @var NumericField $inactiveThresholdDaysField */
        $inactiveThresholdDaysField = NumericField::create(
            'InactiveThresholdDays',
            $this->fieldLabel('InactiveThresholdDays')
        )->setDescription(_t(__CLASS__ . '.INACTIVE_THRESHOLD_DAYS_DESCRIPTION', 'Set to 0 to disable inactive ticket reminders.'));

        /** @var NumericField $reminderCooldownHoursField */
        $reminderCooldownHoursField = NumericField::create(
            'ReminderCooldownHours',
            $this->fieldLabel('ReminderCooldownHours')
        )->setDescription(_t(__CLASS__ . '.REMINDER_COOLDOWN_DESCRIPTION', 'Minimum hours between reminders for the same ticket, recipient, reason, and active episode.'));

        /** @var GridField $activitiesField */
        $activitiesField = GridField::create(
            'Activities',
            '',
            Activity::get(),
            GridFieldConfig_ActivitiesInConfig::create()
        );

        $adminTab = _t(__CLASS__ . '.TAB_ADMINISTRATION', 'Administration');

        $fields->addFieldToTab(
            'Root.' . $adminTab . '.' . _t(__CLASS__ . '.TAB_SETTINGS', 'Settings'),
            $notificationServiceField
        );

        $fields->addFieldToTab(
            'Root.' . $adminTab . '.' . _t(__CLASS__ . '.TAB_SETTINGS', 'Settings'),
            $inactiveThresholdDaysField
        );
        $fields->addFieldToTab(
            'Root.' . $adminTab . '.' . _t(__CLASS__ . '.TAB_SETTINGS', 'Settings'),
            $reminderCooldownHoursField
        );


        $fields->addFieldToTab(
            'Root.' . $adminTab . '.' . _t(__CLASS__ . '.TAB_ACTIVITIES', 'Activities'),
            $activitiesField
        );
    }

    /**
     * Adds the Archive tab with all archived tickets (admin only).
     *
     * @param FieldList $fields
     * @return void
     */
    private function addArchiveTab(FieldList $fields): void
    {
        if (!TicketAccessPolicy::isAdministrator()) {
            return;
        }

        $archivedTickets = Ticket::get()->filter('ArchivedAt:not', null);

        /** @var GridField $archiveField */
        $archiveField = GridField::create(
            'ArchivedTickets',
            '',
            $archivedTickets,
            GridFieldConfig_ArchivedTickets::create()
        );
        $archiveField->setModelClass(Ticket::class);

        $fields->addFieldToTab(
            'Root.' . _t(__CLASS__ . '.TAB_ARCHIVE', 'Archive'),
            $archiveField
        );
    }

    /**
     * Provides custom permission codes for the ticket system.
     *
     * @return array
     */
    public function providePermissions(): array
    {
        return [
            TicketPermission::ADMIN => [
                'name'     => _t(__CLASS__ . '.PERMISSION_ADMIN', 'Ticket system — Administrator'),
                'category' => _t(__CLASS__ . '.PERMISSION_CATEGORY', 'Ticket system'),
            ],
            TicketPermission::USER => [
                'name'     => _t(__CLASS__ . '.PERMISSION_USER', 'Ticket system — User'),
                'category' => _t(__CLASS__ . '.PERMISSION_CATEGORY', 'Ticket system'),
            ],
            TicketPermission::CUSTOMER => [
                'name'     => _t(__CLASS__ . '.PERMISSION_CUSTOMER', 'Ticket system — Customer'),
                'category' => _t(__CLASS__ . '.PERMISSION_CATEGORY', 'Ticket system'),
            ],
        ];
    }

    /**
     * The singleton record must not be deleted.
     *
     * @param mixed $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return false;
    }

    /**
     * Only ticket administrators may edit the configuration.
     *
     * @param mixed $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        return TicketAccessPolicy::isAdministrator($member);
    }

    /**
     * Any ticket user or admin may view the configuration.
     *
     * @param mixed $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        return TicketAccessPolicy::hasTicketPermission($member);
    }

    /**
     * Only ticket administrators may create configurations.
     *
     * @param mixed $member
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        return TicketAccessPolicy::isAdministrator($member);
    }
}



