<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form;

use Clesson\TicketSystem\Constant\ProjectRole;
use Clesson\TicketSystem\Model\ProjectMember;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\Forms\GridField\GridFieldEditButton;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;
use SilverStripe\ORM\FieldType\DBField;
use Symbiote\GridFieldExtensions\GridFieldEditableColumns;

/**
 * GridField configuration for managing project notification settings from the Member profile.
 *
 * Shows project name, role (read-only), and editable notification checkboxes.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form
 */
class GridFieldConfig_ProjectSettingsInMember extends GridFieldConfig
{
    /**
     * Sets up all components for the project settings GridField.
     */
    public function __construct()
    {
        parent::__construct();

        $this->addComponent(GridFieldToolbarHeader::create());
        $this->addComponent(GridFieldSortableHeader::create());
        $this->addComponent($this->buildDataColumns());
        $this->addComponent($this->buildEditableColumns());
        $this->addComponent(GridFieldEditButton::create());
        $this->addComponent(GridFieldDetailForm::create());
    }

    /**
     * Builds read-only data columns for project name and role.
     *
     * @return GridFieldDataColumns
     */
    private function buildDataColumns(): GridFieldDataColumns
    {
        $dataColumns = GridFieldDataColumns::create();
        $dataColumns->setDisplayFields([
            'Project.Name' => [
                'title'    => _t(ProjectMember::class . '.PROJECT', 'Project'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->Project()?->Name ?? '');
                },
            ],
            'RoleLabel' => [
                'title'    => _t(ProjectMember::class . '.ROLE', 'Role'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', ProjectRole::label($record->Role));
                },
            ],
        ]);

        return $dataColumns;
    }

    /**
     * Builds editable columns for notification settings.
     *
     * @return GridFieldEditableColumns
     */
    private function buildEditableColumns(): GridFieldEditableColumns
    {
        $editableColumns = GridFieldEditableColumns::create();
        $editableColumns->setDisplayFields([
            'NotifyOnOwnTicketStatusChange' => [
                'title'    => _t(ProjectMember::class . '.NOTIFY_ON_OWN_TICKET_STATUS_CHANGE', 'Status change'),
                'callback' => static function ($record, $column, $grid): CheckboxField {
                    return CheckboxField::create('NotifyOnOwnTicketStatusChange', '');
                },
            ],
            'NotifyOnAssigned' => [
                'title'    => _t(ProjectMember::class . '.NOTIFY_ON_ASSIGNED', 'Assigned'),
                'callback' => static function ($record, $column, $grid): CheckboxField {
                    return CheckboxField::create('NotifyOnAssigned', '');
                },
            ],
            'NotifyOnComment' => [
                'title'    => _t(ProjectMember::class . '.NOTIFY_ON_COMMENT', 'Comments'),
                'callback' => static function ($record, $column, $grid): CheckboxField {
                    return CheckboxField::create('NotifyOnComment', '');
                },
            ],
            'NotifyOnOverdue' => [
                'title'    => _t(ProjectMember::class . '.NOTIFY_ON_OVERDUE', 'Overdue'),
                'callback' => static function ($record, $column, $grid): CheckboxField {
                    return CheckboxField::create('NotifyOnOverdue', '');
                },
            ],
            'NotifyOnSlaEscalation' => [
                'title'    => _t(ProjectMember::class . '.NOTIFY_ON_SLA_ESCALATION', 'SLA'),
                'callback' => static function ($record, $column, $grid): CheckboxField {
                    return CheckboxField::create('NotifyOnSlaEscalation', '');
                },
            ],
            'NotifyOnWorklogReminder' => [
                'title'    => _t(ProjectMember::class . '.NOTIFY_ON_WORKLOG_REMINDER', 'Worklog'),
                'callback' => static function ($record, $column, $grid): CheckboxField {
                    return CheckboxField::create('NotifyOnWorklogReminder', '');
                },
            ],
            'NotifyOnNewTicket' => [
                'title'    => _t(ProjectMember::class . '.NOTIFY_ON_NEW_TICKET', 'New ticket'),
                'callback' => static function ($record, $column, $grid): CheckboxField {
                    return CheckboxField::create('NotifyOnNewTicket', '');
                },
            ],
            'NotifyOnLink' => [
                'title'    => _t(ProjectMember::class . '.NOTIFY_ON_LINK', 'Links'),
                'callback' => static function ($record, $column, $grid): CheckboxField {
                    return CheckboxField::create('NotifyOnLink', '');
                },
            ],
            'NotifyOnWorkLog' => [
                'title'    => _t(ProjectMember::class . '.NOTIFY_ON_WORK_LOG', 'Work log'),
                'callback' => static function ($record, $column, $grid): CheckboxField {
                    return CheckboxField::create('NotifyOnWorkLog', '');
                },
            ],
        ]);

        return $editableColumns;
    }
}

