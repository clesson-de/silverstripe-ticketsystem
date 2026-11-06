<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form\GridField;

use Clesson\TicketSystem\Constant\TicketPriority;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridField_ActionProvider;
use SilverStripe\Forms\GridField\GridField_DataManipulator;
use SilverStripe\Forms\GridField\GridField_FormAction;
use SilverStripe\Forms\GridField\GridField_HTMLProvider;
use SilverStripe\Model\List\SS_List;

/**
 * GridField component that renders a ticket priority dropdown filter in the toolbar.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form\GridField
 */
class GridFieldFilter_TicketPriority implements GridField_HTMLProvider, GridField_DataManipulator, GridField_ActionProvider
{
    use Injectable;

    /** Retains standalone placement while supporting a shared toolbar slot. */
    public function __construct(private string $fragment = 'before')
    {
    }

    /**
     * State key used to store the selected priority value.
     */
    private const STATE_KEY = 'GridFieldTicketPriorityFilter';

    /**
     * Returns the action names handled by this component.
     *
     * @param GridField $gridField
     * @return array<string>
     */
    public function getActions($gridField): array
    {
        return ['filterbyticketpriority'];
    }

    /**
     * Handles the filter action by storing the selected priority in GridField state.
     *
     * @param GridField $gridField
     * @param string $actionName
     * @param array $arguments
     * @param array $data
     * @return void
     */
    public function handleAction(GridField $gridField, $actionName, $arguments, $data): void
    {
        if ($actionName !== 'filterbyticketpriority') {
            return;
        }

        $state = $gridField->State;
        $fieldName = static::STATE_KEY;
        $state->$fieldName = $data['gridfield_ticketpriority_filter'] ?? '';

        if (isset($state->GridFieldPaginator)) {
            $state->GridFieldPaginator->currentPage = 1;
        }
    }

    /**
     * Returns the HTML dropdown rendered in the before fragment.
     *
     * @param GridField $gridField
     * @return array<string, string>
     */
    public function getHTMLFragments($gridField): array
    {
        $priorities = TicketPriority::options();
        $selected = $this->getSelectedPriority($gridField);

        $allLabel = _t(__CLASS__ . '.ALL_PRIORITIES', 'All priorities');
        $options = ['' => $allLabel] + $priorities;

        /** @var DropdownField $dropdownField */
        $dropdownField = DropdownField::create('gridfield_ticketpriority_filter', '', $options);
        $dropdownField->setValue($selected);
        $dropdownField->setAttribute('aria-label', _t(__CLASS__ . '.LABEL', 'Priority'));
        $dropdownField->addExtraClass('no-change-track dropdown');
        $dropdownField->setAttribute('style', 'min-width:180px;'
            . ($this->fragment === 'before' ? 'appearance:auto;-webkit-appearance:menulist;' : ''));

        /** @var GridField_FormAction $actionField */
        $actionField = GridField_FormAction::create(
            $gridField,
            'filterbyticketpriority',
            _t(__CLASS__ . '.LABEL', 'Priority'),
            'filterbyticketpriority',
            null
        );
        $actionField->setAttribute('style', 'display:none;');
        $actionField->addExtraClass('grid-field__ticketpriority-filter-action');

        $dropdownField->setAttribute(
            'onchange',
            'this.closest(\'.grid-field\').querySelector(\'.grid-field__ticketpriority-filter-action\').click();'
        );

        $html = '<div class="ticketsystem-priority-filter" style="display:inline-flex;align-items:center;gap:8px;'
            . ($this->fragment === 'before' ? 'padding:4px 0 8px;margin-left:16px;' : '') . '">'
            . $dropdownField->forTemplate()
            . $actionField->forTemplate()
            . '</div>';

        return [$this->fragment => $html];
    }

    /**
     * Applies the priority filter to the DataList.
     *
     * @param GridField $gridField
     * @param SS_List $dataList
     * @return SS_List
     */
    public function getManipulatedData(GridField $gridField, SS_List $dataList): SS_List
    {
        $selected = $this->getSelectedPriority($gridField);

        if ($selected === '') {
            return $dataList;
        }

        return $dataList->filter('Priority', $selected);
    }

    /**
     * Reads the selected priority from GridField state.
     *
     * @param GridField $gridField
     * @return string
     */
    private function getSelectedPriority(GridField $gridField): string
    {
        $state = $gridField->State;
        $fieldName = static::STATE_KEY;

        return (string) ($state->$fieldName ?? '');
    }
}
