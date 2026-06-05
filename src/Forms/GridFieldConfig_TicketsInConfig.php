<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form;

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
use SilverStripe\Forms\GridField\GridFieldButtonRow;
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

        $this->addComponent(GridFieldButtonRow::create('before'));
        $this->addComponent(GridFieldToolbarHeader::create());
        $this->addComponent(GridFieldSortableHeader::create());
        $this->addComponent(GridFieldFilter_Project::create());
        $this->addComponent(GridFieldFilter_TicketStatus::create());
        $this->addComponent(GridFieldFilter_TicketType::create());
        $this->addComponent(GridFieldFilter_TicketPriority::create());
        $this->addComponent($this->buildDataColumns());
        $this->addComponent(GridFieldAddNewButton::create('toolbar-header-right'));
        $this->addComponent(GridFieldEditButton::create());
        $this->addComponent(GridFieldArchiveAction::create());
        $this->addComponent(GridFieldDetailForm::create());
        $this->addComponent(GridFieldPaginator::create(25));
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
            'Created' => [
                'title'    => _t('Clesson\TicketSystem\Common.CREATED', 'Created'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('DBDatetime', $record->Created);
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

