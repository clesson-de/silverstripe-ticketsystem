<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form;

use Clesson\Silverstripe\Forms\GridField\GridFieldRecordDates;
use Clesson\Silverstripe\Constants\GridFieldToolbarLayout;
use Clesson\Silverstripe\Forms\GridField\GridFieldSearch;
use Clesson\Silverstripe\Forms\GridField\GridFieldTabLoader;
use Clesson\Silverstripe\Forms\GridField\GridFieldToolbar;
use Clesson\TicketSystem\Constant\TicketPriority;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Form\GridField\GridFieldArchiveAction;
use Clesson\TicketSystem\Form\GridField\GridFieldFilter_Project;
use Clesson\TicketSystem\Form\GridField\GridFieldFilter_TicketPriority;
use Clesson\TicketSystem\Form\GridField\GridFieldFilter_TicketStatus;
use Clesson\TicketSystem\Form\GridField\GridFieldFilter_TicketType;
use Clesson\TicketSystem\Helper\TimeEstimateHelper;
use Clesson\TicketSystem\Model\Ticket;
use SilverStripe\Forms\GridField\GridFieldAddNewButton;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\Forms\GridField\GridFieldEditButton;
use SilverStripe\Forms\GridField\GridFieldPaginator;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;
use SilverStripe\ORM\FieldType\DBField;

/**
 * GridField configuration for the all-tickets overview in TicketSystemConfig.
 *
 * Includes filter dropdowns for project and status.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form
 */
class GridFieldConfig_TicketsInConfig extends GridFieldConfig
{
    /**
     * Sets up all components for the tickets GridField.
     */
    public function __construct()
    {
        parent::__construct();

        $this->addToolbar();
        $this->addComponent(GridFieldTabLoader::create());
        $this->addComponent(GridFieldToolbarHeader::create());
        $this->addComponent(GridFieldSortableHeader::create()->setFieldSorting([
            GridFieldRecordDates::COLUMN => 'LastEdited',
            'Created' => 'Created',
        ]));
        $this->addComponent($this->buildDataColumns());
        $this->addComponent(GridFieldRecordDates::create());
        $this->addComponent(GridFieldAddNewButton::create('buttons-before-right'));
        $this->addComponent(GridFieldEditButton::create());
        $this->addComponent(GridFieldArchiveAction::create());
        $this->addComponent(GridFieldDetailForm::create());
        $this->addComponent(GridFieldPaginator::create(25));
    }

    /** Combines existing filters and the shared search before pagination without changing access scope. */
    private function addToolbar(): void
    {
        $toolbar = GridFieldToolbar::install($this);
        foreach ([
            'project' => GridFieldFilter_Project::class, 'status' => GridFieldFilter_TicketStatus::class,
            'type' => GridFieldFilter_TicketType::class, 'priority' => GridFieldFilter_TicketPriority::class,
        ] as $id => $component) {
            $slot = $toolbar->addItem($id, GridFieldToolbarLayout::LEFT, GridFieldToolbarLayout::CONTENT);
            $this->addComponent($id === 'project'
                ? GridFieldFilter_Project::create($slot->getFragment(), true)
                : $component::create($slot->getFragment()));
        }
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
            'Project.Key' => [
                'title'    => _t(Ticket::class . '.PROJECT', 'Project'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->Project()?->Key ?? '');
                },
            ],
            'Summary' => [
                'title'    => _t(Ticket::class . '.SUMMARY', 'Summary'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->Summary);
                },
            ],
            'StatusLabel' => [
                'title'    => _t(Ticket::class . '.STATUS', 'Status'),
                'callback' => static function ($record, $column, $grid) {
                    $status = $record->Status;
                    $label = TicketStatus::label($status);
                    $colorClass = match ($status) {
                        TicketStatus::OPEN        => 'badge-secondary',
                        TicketStatus::IN_PROGRESS => 'badge-primary',
                        TicketStatus::IN_REVIEW   => 'badge-info',
                        TicketStatus::DONE        => 'badge-success',
                        TicketStatus::CLOSED      => 'badge-dark',
                        default                   => 'badge-light',
                    };
                    $html = '<span class="badge ' . $colorClass . '">' . htmlspecialchars($label) . '</span>';
                    return DBField::create_field('HTMLFragment', $html);
                },
            ],
            'PriorityLabel' => [
                'title'    => _t(Ticket::class . '.PRIORITY', 'Priority'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', TicketPriority::label($record->Priority));
                },
            ],
            'Assignee.Name' => [
                'title'    => _t(Ticket::class . '.ASSIGNEE', 'Assignee'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->Assignee()?->getName() ?? '');
                },
            ],
            'Progress' => [
                'title'    => _t(Ticket::class . '.PROGRESS', 'Progress'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field(
                        'HTMLFragment',
                        TimeEstimateHelper::renderProgressBar(
                            (int) $record->OriginalEstimateMinutes,
                            $record->getTotalTimeSpentMinutes()
                        )
                    );
                },
            ],
        ]);

        return $dataColumns;
    }
}
