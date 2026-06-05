<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form;

use Clesson\TicketSystem\Helper\TimeEstimateHelper;
use Clesson\TicketSystem\Model\Project;
use SilverStripe\Forms\GridField\GridFieldAddNewButton;
use SilverStripe\Forms\GridField\GridFieldButtonRow;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldDeleteAction;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\Forms\GridField\GridFieldEditButton;
use SilverStripe\Forms\GridField\GridFieldPaginator;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;
use SilverStripe\ORM\FieldType\DBField;

/**
 * GridField configuration for managing projects in TicketSystemConfig.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form
 */
class GridFieldConfig_ProjectsInConfig extends GridFieldConfig
{
    /**
     * Sets up all components for the projects GridField.
     */
    public function __construct()
    {
        parent::__construct();

        $this->addComponent(GridFieldButtonRow::create('before'));
        $this->addComponent(GridFieldToolbarHeader::create());
        $this->addComponent(GridFieldSortableHeader::create());
        $this->addComponent($this->buildDataColumns());
        $this->addComponent(GridFieldAddNewButton::create('toolbar-header-right'));
        $this->addComponent(GridFieldEditButton::create());
        $this->addComponent(GridFieldDeleteAction::create());
        $this->addComponent(GridFieldDetailForm::create());
        $this->addComponent(GridFieldPaginator::create(20));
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
            'Key' => [
                'title'    => _t(Project::class . '.KEY', 'Project key'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->Key);
                },
            ],
            'Name' => [
                'title'    => _t(Project::class . '.NAME', 'Name'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->Name);
                },
            ],
            'Author.Name' => [
                'title'    => _t(Project::class . '.AUTHOR', 'Author'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->Author()?->getName() ?? '');
                },
            ],
            'Members.Count' => [
                'title'    => _t(Project::class . '.MEMBERS', 'Members'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Int', $record->Members()->count());
                },
            ],
            'TotalEstimate' => [
                'title'    => _t(Project::class . '.TOTAL_ESTIMATE', 'Estimated'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', TimeEstimateHelper::formatFromMinutes($record->getTotalEstimateMinutes()) ?: '—');
                },
            ],
            'TotalTimeSpent' => [
                'title'    => _t(Project::class . '.TOTAL_TIME_SPENT', 'Time logged'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', TimeEstimateHelper::formatFromMinutes($record->getTotalTimeSpentMinutes()) ?: '—');
                },
            ],
            'Progress' => [
                'title'    => _t(Project::class . '.PROGRESS', 'Progress'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field(
                        'HTMLFragment',
                        TimeEstimateHelper::renderProgressBar(
                            $record->getTotalEstimateMinutes(),
                            $record->getTotalTimeSpentMinutes()
                        )
                    );
                },
            ],
        ]);

        return $dataColumns;
    }
}

