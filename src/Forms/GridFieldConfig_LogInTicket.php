<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form;

use Clesson\Silverstripe\Forms\GridField\GridFieldTabLoader;
use Clesson\TicketSystem\Model\TicketLog;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldPaginator;
use SilverStripe\ORM\FieldType\DBField;

/**
 * GridField configuration for the ticket activity log.
 *
 * Displays a single column with a rendered HTML block showing
 * the member name, message, and timestamp.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form
 */
class GridFieldConfig_LogInTicket extends GridFieldConfig
{
    /**
     * Sets up the log GridField with a single rendered column.
     */
    public function __construct()
    {
        parent::__construct();
        $this->addComponent(GridFieldTabLoader::create());

        $this->addComponent($this->buildDataColumns());
        $this->addComponent(GridFieldPaginator::create(20));
    }

    /**
     * Builds the data columns component with a single untitled column.
     *
     * @return GridFieldDataColumns
     */
    private function buildDataColumns(): GridFieldDataColumns
    {
        $dataColumns = GridFieldDataColumns::create();
        $dataColumns->setDisplayFields([
            'LogDisplay' => [
                'title'    => '',
                'callback' => static function ($record, $column, $grid) {
                    /** @var TicketLog $record */
                    $memberName = htmlspecialchars($record->Member()?->getName() ?? '', ENT_QUOTES, 'UTF-8');
                    $message = htmlspecialchars($record->getMessage(), ENT_QUOTES, 'UTF-8');
                    $created = htmlspecialchars($record->obj('Created')->Nice(), ENT_QUOTES, 'UTF-8');

                    $html = '<div style="padding:4px 0;">'
                        . '<div><strong>' . $memberName . '</strong> ' . $message . '</div>'
                        . '<div style="font-size:0.8em;color:#888;">' . $created . '</div>'
                        . '</div>';

                    return DBField::create_field('HTMLFragment', $html);
                },
            ],
        ]);

        return $dataColumns;
    }
}


