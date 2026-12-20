<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form;

use Clesson\Silverstripe\Forms\GridField\GridFieldTabLoader;
use Clesson\TicketSystem\Constant\ProjectRole;
use Clesson\TicketSystem\Model\ProjectMember;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\GridField\GridFieldButtonRow;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldDeleteAction;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\Security\Member;
use Symbiote\GridFieldExtensions\GridFieldAddNewInlineButton;
use Symbiote\GridFieldExtensions\GridFieldEditableColumns;

/**
 * GridField configuration for managing members in a Project.
 *
 * Uses editable columns for inline editing of Role and Member.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form
 */
class GridFieldConfig_MembersInProject extends GridFieldConfig
{
    /**
     * Sets up all components for the project members GridField.
     */
    public function __construct()
    {
        parent::__construct();
        $this->addComponent(GridFieldTabLoader::create());

        $this->addComponent(GridFieldButtonRow::create('before'));
        $this->addComponent(GridFieldToolbarHeader::create());
        $this->addComponent(GridFieldSortableHeader::create());
        $this->addComponent($this->buildEditableColumns());
        $this->addComponent($this->buildDataColumns());
        $this->addComponent(GridFieldAddNewInlineButton::create());
        $this->addComponent(GridFieldDeleteAction::create());
        $this->addComponent(GridFieldDetailForm::create());
    }

    /**
     * Builds the editable columns for Role and Member inline editing.
     *
     * @return GridFieldEditableColumns
     */
    private function buildEditableColumns(): GridFieldEditableColumns
    {
        $editableColumns = GridFieldEditableColumns::create();
        $editableColumns->setDisplayFields([
            'Role' => [
                'title'    => _t(ProjectMember::class . '.ROLE', 'Role'),
                'callback' => static function ($record, $column, $grid): DropdownField {
                    return DropdownField::create('Role', '', ProjectRole::options());
                },
            ],
            'MemberID' => [
                'title'    => _t(ProjectMember::class . '.MEMBER', 'Member'),
                'callback' => static function ($record, $column, $grid): DropdownField {
                    return DropdownField::create('MemberID', '', Member::get()->map('ID', 'Name')->toArray())
                        ->setEmptyString(_t(ProjectMember::class . '.SELECT_MEMBER', '-- Select member --'));
                },
            ],
        ]);

        return $editableColumns;
    }

    /**
     * Builds a read-only data column for the Created date.
     *
     * @return GridFieldDataColumns
     */
    private function buildDataColumns(): GridFieldDataColumns
    {
        $dataColumns = GridFieldDataColumns::create();
        $dataColumns->setDisplayFields([
            'Created' => [
                'title'    => _t(ProjectMember::class . '.ADDED_AT', 'Added at'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('DBDatetime', $record->Created);
                },
            ],
        ]);

        return $dataColumns;
    }
}

