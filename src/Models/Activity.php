<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\TicketSystem\Constant\TicketPermission;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\HasManyList;
use SilverStripe\Security\Permission;

/**
 * An activity type used to categorise work log entries.
 *
 * Examples: "HTML Development", "Concept & Proposal", "Testing".
 *
 * @property string $Name
 *
 * @method HasManyList|WorkLog[] WorkLogs()
 *
 * @property-read string $Title
 *
 * @package Clesson\TicketSystem
 * @subpackage Model
 */
class Activity extends DataObject
{
    /**
     * @inheritdoc
     */
    private static string $table_name = 'TicketSystem_Activity';

    /**
     * @inheritdoc
     */
    private static string $default_sort = '"Name" ASC';

    /**
     * @inheritdoc
     */
    private static string $singular_name = 'Activity';

    /**
     * @inheritdoc
     */
    private static string $plural_name = 'Activities';

    /**
     * @inheritdoc
     */
    private static array $db = [
        'Name' => 'Varchar(100)',
    ];

    /**
     * @inheritdoc
     */
    private static array $has_many = [
        'WorkLogs' => WorkLog::class . '.Activity',
    ];

    /**
     * @inheritdoc
     */
    private static array $indexes = [
        'NameUnique' => ['type' => 'unique', 'columns' => ['Name']],
    ];

    /**
     * @inheritdoc
     */
    private static array $summary_fields = [
        'Name',
    ];

    /**
     * Returns the activity name as title.
     *
     * @return string
     */
    public function getTitle(): string
    {
        return (string) $this->Name;
    }

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Name']       = _t(__CLASS__ . '.NAME', 'Name');
        $labels['WorkLogs']   = _t(__CLASS__ . '.WORK_LOGS', 'Work logs');
        $labels['ID']         = _t('Clesson\TicketSystem\Common.ID', 'ID');
        $labels['Created']    = _t('Clesson\TicketSystem\Common.CREATED', 'Created');
        $labels['LastEdited'] = _t('Clesson\TicketSystem\Common.LAST_EDITED', 'Last edited');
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

        return $result;
    }

    /**
     * @inheritdoc
     */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();

        $fields->removeByName(['WorkLogs']);

        /** @var TextField $nameField */
        $nameField = TextField::create('Name', $this->fieldLabel('Name'));

        $fields->addFieldToTab('Root.Main', $nameField);

        return $fields;
    }

    /**
     * Only ticket administrators may create activities.
     *
     * @param mixed $member
     * @param array $context
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        return Permission::check(TicketPermission::ADMIN, 'any', $member);
    }

    /**
     * Only ticket administrators may edit activities.
     *
     * @param mixed $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        return Permission::check(TicketPermission::ADMIN, 'any', $member);
    }

    /**
     * Only ticket administrators may delete activities.
     *
     * @param mixed $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return Permission::check(TicketPermission::ADMIN, 'any', $member);
    }

    /**
     * Any ticket user or admin may view activities.
     *
     * @param mixed $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        return Permission::check([TicketPermission::ADMIN, TicketPermission::USER], 'any', $member);
    }
}

