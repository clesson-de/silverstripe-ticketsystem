<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form;

use Clesson\Silverstripe\Forms\GridField\GridFieldTabLoader;
use Clesson\TicketSystem\Constant\TicketLinkType;
use Clesson\TicketSystem\Model\TicketLink;
use SilverStripe\Forms\GridField\GridFieldAddNewButton;
use SilverStripe\Forms\GridField\GridFieldButtonRow;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldDeleteAction;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\Forms\GridField\GridFieldEditButton;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;
use SilverStripe\ORM\FieldType\DBField;

/**
 * GridField configuration for managing linked tickets in a Ticket.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form
 */
class GridFieldConfig_LinksInTicket extends GridFieldConfig
{
    /**
     * Sets up all components for the ticket links GridField.
     */
    public function __construct()
    {
        parent::__construct();
        $this->addComponent(GridFieldTabLoader::create());

        $this->addComponent(GridFieldButtonRow::create('before'));
        $this->addComponent(GridFieldToolbarHeader::create());
        $this->addComponent(GridFieldSortableHeader::create());
        $this->addComponent($this->buildDataColumns());
        $this->addComponent(GridFieldAddNewButton::create('toolbar-header-right'));
        $this->addComponent(GridFieldEditButton::create());
        $this->addComponent(GridFieldDeleteAction::create());
        $this->addComponent(GridFieldDetailForm::create());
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
            'LinkTypeLabel' => [
                'title'    => _t(TicketLink::class . '.LINK_TYPE', 'Link type'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', TicketLinkType::label($record->LinkType));
                },
            ],
            'TargetTicket.TicketNumber' => [
                'title'    => _t(TicketLink::class . '.TARGET_TICKET', 'Target ticket'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->TargetTicket()?->TicketNumber ?? '');
                },
            ],
            'TargetTicket.Summary' => [
                'title'    => _t('Clesson\TicketSystem\Model\Ticket.SUMMARY', 'Summary'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->TargetTicket()?->Summary ?? '');
                },
            ],
        ]);

        return $dataColumns;
    }
}

