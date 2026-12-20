<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form;

use Clesson\Silverstripe\Forms\GridField\GridFieldTabLoader;
use Clesson\TicketSystem\Model\Activity;
use Clesson\TicketSystem\Model\WorkLog;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\GridField\GridFieldButtonRow;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldDeleteAction;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\Forms\GridField\GridFieldEditButton;
use SilverStripe\Forms\GridField\GridFieldPaginator;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\FieldType\DBField;
use Symbiote\GridFieldExtensions\GridFieldAddNewInlineButton;
use Symbiote\GridFieldExtensions\GridFieldEditableColumns;

/**
 * GridField configuration for managing work logs in a Ticket.
 *
 * Uses inline-editable columns and an add-new-inline button.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form
 */
class GridFieldConfig_WorkLogsInTicket extends GridFieldConfig
{
    /**
     * Sets up all components for the work logs GridField.
     */
    public function __construct()
    {
        parent::__construct();
        $this->addComponent(GridFieldTabLoader::create());

        $this->addComponent(GridFieldButtonRow::create('before'));
        $this->addComponent(GridFieldToolbarHeader::create());
        $this->addComponent(GridFieldSortableHeader::create());
        $this->addComponent($this->buildEditableColumns());
        $this->addComponent($this->buildReadonlyColumns());
        $this->addComponent(GridFieldEditButton::create());
        $this->addComponent(GridFieldDeleteAction::create());
        $this->addComponent(GridFieldDetailForm::create());
        $this->addComponent(GridFieldAddNewInlineButton::create());
        $this->addComponent(GridFieldPaginator::create(20));
    }

    /**
     * Builds read-only data columns for Author and Created.
     *
     * @return GridFieldDataColumns
     */
    private function buildReadonlyColumns(): GridFieldDataColumns
    {
        $dataColumns = GridFieldDataColumns::create();
        $dataColumns->setDisplayFields([
            'Author.Name' => [
                'title'    => _t(WorkLog::class . '.AUTHOR', 'Author'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->Author()?->getName() ?? '');
                },
            ],
            'Created' => [
                'title'    => _t('Clesson\TicketSystem\Common.CREATED', 'Created'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('DBDatetime', $record->Created);
                },
            ],
        ]);

        return $dataColumns;
    }

    /**
     * Builds the editable columns component for inline editing.
     *
     * @return GridFieldEditableColumns
     */
    private function buildEditableColumns(): GridFieldEditableColumns
    {
        $editableColumns = GridFieldEditableColumns::create();
        $editableColumns->setDisplayFields([
            'ActivityID' => [
                'title'    => _t(WorkLog::class . '.ACTIVITY', 'Activity'),
                'callback' => static function ($record, $column, $grid): DropdownField {
                    return DropdownField::create('ActivityID', '')
                        ->setSource(Activity::get()->map('ID', 'Name')->toArray())
                        ->setEmptyString(_t(WorkLog::class . '.SELECT_ACTIVITY', '-- Select activity --'));
                },
            ],
            'TimeSpent' => [
                'title'    => _t(WorkLog::class . '.TIME_SPENT', 'Time spent'),
                'callback' => static function ($record, $column, $grid): TextField {
                    return TextField::create('TimeSpent', '');
                },
            ],
            'Comment' => [
                'title'    => _t(WorkLog::class . '.COMMENT', 'Comment'),
                'callback' => static function ($record, $column, $grid): TextField {
                    return TextField::create('Comment', '');
                },
            ],
        ]);

        return $editableColumns;
    }
}

