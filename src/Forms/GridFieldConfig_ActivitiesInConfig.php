<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form;

use Clesson\Silverstripe\Forms\GridField\GridFieldTabLoader;
use Clesson\TicketSystem\Model\Activity;
use SilverStripe\Forms\GridField\GridFieldButtonRow;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDeleteAction;
use SilverStripe\Forms\GridField\GridFieldPaginator;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;
use SilverStripe\Forms\TextField;
use Symbiote\GridFieldExtensions\GridFieldAddNewInlineButton;
use Symbiote\GridFieldExtensions\GridFieldEditableColumns;

/**
 * GridField configuration for managing activities in the Administration tab.
 *
 * Uses inline-editable columns and an add-new-inline button.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form
 */
class GridFieldConfig_ActivitiesInConfig extends GridFieldConfig
{
    /**
     * Sets up all components for the activities GridField.
     */
    public function __construct()
    {
        parent::__construct();
        $this->addComponent(GridFieldTabLoader::create());

        $this->addComponent(GridFieldButtonRow::create('before'));
        $this->addComponent(GridFieldToolbarHeader::create());
        $this->addComponent(GridFieldSortableHeader::create());
        $this->addComponent($this->buildEditableColumns());
        $this->addComponent(GridFieldDeleteAction::create());
        $this->addComponent(GridFieldAddNewInlineButton::create());
        $this->addComponent(GridFieldPaginator::create(25));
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
            'Name' => [
                'title'    => _t(Activity::class . '.NAME', 'Name'),
                'callback' => static function ($record, $column, $grid): TextField {
                    return TextField::create('Name', '');
                },
            ],
        ]);

        return $editableColumns;
    }
}

