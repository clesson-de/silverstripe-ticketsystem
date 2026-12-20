<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form;

use Clesson\Silverstripe\Constants\GridFieldToolbarLayout;
use Clesson\Silverstripe\Forms\GridField\GridFieldSearch;
use Clesson\Silverstripe\Forms\GridField\GridFieldTabLoader;
use Clesson\Silverstripe\Forms\GridField\GridFieldToolbar;
use Clesson\TicketSystem\Form\GridField\GridFieldRestoreAction;
use Clesson\TicketSystem\Model\Ticket;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldDeleteAction;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\Forms\GridField\GridFieldPaginator;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;
use SilverStripe\ORM\FieldType\DBField;

/**
 * GridField configuration for viewing archived (soft-deleted) tickets.
 *
 * Provides columns showing ticket info and archive date, plus a delete action
 * for permanent removal.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form
 */
class GridFieldConfig_ArchivedTickets extends GridFieldConfig
{
    /**
     * Sets up all components for the archived tickets GridField.
     */
    public function __construct()
    {
        parent::__construct();

        $this->addToolbar();
        $this->addComponent(GridFieldTabLoader::create());
        $this->addComponent(GridFieldToolbarHeader::create());
        $this->addComponent(GridFieldSortableHeader::create());
        $this->addComponent($this->buildDataColumns());
        $this->addComponent(GridFieldRestoreAction::create());
        $this->addComponent(GridFieldDeleteAction::create());
        $this->addComponent(GridFieldDetailForm::create());
        $this->addComponent(GridFieldPaginator::create(25));
    }

    /** Uses the same ticket search scope while retaining archive restore/delete actions. */
    private function addToolbar(): void
    {
        $toolbar = GridFieldToolbar::install($this);
        $search = $toolbar->addItem('search', GridFieldToolbarLayout::LEFT, GridFieldToolbarLayout::CONTENT);
        $this->addComponent(GridFieldSearch::create(['TicketNumber', 'Summary', 'Description'], $search->getFragment()));
    }

    /**
     * Builds the data columns component.
     *
     * @return GridFieldDataColumns
     */
    private function buildDataColumns(): GridFieldDataColumns
    {
        $dataColumns = GridFieldDataColumns::create();
        $dataColumns->setDisplayFields([
            'TicketNumber' => [
                'title'    => _t(Ticket::class . '.TICKET_NUMBER', 'Ticket number'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->TicketNumber);
                },
            ],
            'Summary' => [
                'title'    => _t(Ticket::class . '.SUMMARY', 'Summary'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->Summary);
                },
            ],
            'Project.Key' => [
                'title'    => _t(Ticket::class . '.PROJECT', 'Project'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->Project()?->Key ?? '');
                },
            ],
            'ArchivedAt' => [
                'title'    => _t(Ticket::class . '.ARCHIVED_AT', 'Archived at'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('DBDatetime', $record->ArchivedAt);
                },
            ],
        ]);

        return $dataColumns;
    }
}


