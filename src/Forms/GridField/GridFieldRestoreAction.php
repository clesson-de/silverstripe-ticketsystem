<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form\GridField;

use Clesson\TicketSystem\Model\Ticket;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridField_ActionProvider;
use SilverStripe\Forms\GridField\GridField_ColumnProvider;
use SilverStripe\Forms\GridField\GridField_FormAction;

/**
 * GridField action button that restores an archived ticket.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form\GridField
 */
class GridFieldRestoreAction implements GridField_ColumnProvider, GridField_ActionProvider
{
    use Injectable;

    /**
     * @inheritdoc
     */
    public function augmentColumns($gridField, &$columns): void
    {
        if (!in_array('Actions', $columns, true)) {
            $columns[] = 'Actions';
        }
    }

    /**
     * @inheritdoc
     */
    public function getColumnAttributes($gridField, $record, $columnName): array
    {
        return ['class' => 'grid-field__col-compact'];
    }

    /**
     * @inheritdoc
     */
    public function getColumnMetadata($gridField, $columnName): array
    {
        if ($columnName === 'Actions') {
            return ['title' => ''];
        }

        return [];
    }

    /**
     * @inheritdoc
     */
    public function getColumnsHandled($gridField): array
    {
        return ['Actions'];
    }

    /**
     * @inheritdoc
     */
    public function getColumnContent($gridField, $record, $columnName): string
    {
        if (!$record->canRestore()) {
            return '';
        }

        /** @var GridField_FormAction $field */
        $field = GridField_FormAction::create(
            $gridField,
            'RestoreTicket' . $record->ID,
            _t(__CLASS__ . '.RESTORE', 'Restore'),
            'restoreticket',
            ['RecordID' => $record->ID]
        );
        $field->addExtraClass('btn btn-outline-success btn-sm font-icon-back-in-time grid-field__icon-action');
        $field->setAttribute('title', _t(__CLASS__ . '.RESTORE', 'Restore'));

        return (string) $field->forTemplate();
    }

    /**
     * @inheritdoc
     */
    public function getActions($gridField): array
    {
        return ['restoreticket'];
    }

    /**
     * @inheritdoc
     */
    public function handleAction(GridField $gridField, $actionName, $arguments, $data): void
    {
        if ($actionName !== 'restoreticket') {
            return;
        }

        $id = (int) ($arguments['RecordID'] ?? 0);
        $ticket = Ticket::get()->byID($id);

        if ($ticket && $ticket->canRestore()) {
            $ticket->restore();
        }
    }
}
