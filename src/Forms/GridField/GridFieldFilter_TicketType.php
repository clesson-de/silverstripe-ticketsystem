<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form\GridField;

use Clesson\TicketSystem\Constant\TicketType;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridField_ActionProvider;
use SilverStripe\Forms\GridField\GridField_DataManipulator;
use SilverStripe\Forms\GridField\GridField_FormAction;
use SilverStripe\Forms\GridField\GridField_HTMLProvider;
use SilverStripe\Model\List\SS_List;

/**
 * GridField component that renders a ticket type dropdown filter in the toolbar.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form\GridField
 */
class GridFieldFilter_TicketType implements GridField_HTMLProvider, GridField_DataManipulator, GridField_ActionProvider
{
    use Injectable;

    /** Retains standalone placement while supporting a shared toolbar slot. */
    public function __construct(private string $fragment = 'before')
    {
    }

    /**
     * State key used to store the selected ticket type value.
     */
    private const STATE_KEY = 'GridFieldTicketTypeFilter';

    /**
     * Returns the action names handled by this component.
     *
     * @param GridField $gridField
     * @return array<string>
     */
    public function getActions($gridField): array
    {
        return ['filterbytickettype'];
    }

    /**
     * Handles the filter action by storing the selected type in GridField state.
     *
     * @param GridField $gridField
     * @param string $actionName
     * @param array $arguments
     * @param array $data
     * @return void
     */
    public function handleAction(GridField $gridField, $actionName, $arguments, $data): void
    {
        if ($actionName !== 'filterbytickettype') {
            return;
        }

        $state = $gridField->State;
        $fieldName = static::STATE_KEY;
        $state->$fieldName = $data['gridfield_tickettype_filter'] ?? '';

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
        $types = TicketType::options();
        $selected = $this->getSelectedType($gridField);

        $allLabel = _t(__CLASS__ . '.ALL_TYPES', 'All types');
        $options = ['' => $allLabel] + $types;

        /** @var DropdownField $dropdownField */
        $dropdownField = DropdownField::create('gridfield_tickettype_filter', '', $options);
        $dropdownField->setValue($selected);
        $dropdownField->setAttribute('aria-label', _t(__CLASS__ . '.LABEL', 'Type'));
        $dropdownField->addExtraClass('no-change-track dropdown');
        $dropdownField->setAttribute('style', 'min-width:180px;'
            . ($this->fragment === 'before' ? 'appearance:auto;-webkit-appearance:menulist;' : ''));

        /** @var GridField_FormAction $actionField */
        $actionField = GridField_FormAction::create(
            $gridField,
            'filterbytickettype',
            _t(__CLASS__ . '.LABEL', 'Type'),
            'filterbytickettype',
            null
        );
        $actionField->setAttribute('style', 'display:none;');
        $actionField->addExtraClass('grid-field__tickettype-filter-action');

        $dropdownField->setAttribute(
            'onchange',
            'this.closest(\'.grid-field\').querySelector(\'.grid-field__tickettype-filter-action\').click();'
        );

        $html = '<div class="ticketsystem-type-filter" style="display:inline-flex;align-items:center;gap:8px;'
            . ($this->fragment === 'before' ? 'padding:4px 0 8px;margin-left:16px;' : '') . '">'
            . $dropdownField->forTemplate()
            . $actionField->forTemplate()
            . '</div>';

        return [$this->fragment => $html];
    }

    /**
     * Applies the ticket type filter to the DataList.
     *
     * @param GridField $gridField
     * @param SS_List $dataList
     * @return SS_List
     */
    public function getManipulatedData(GridField $gridField, SS_List $dataList): SS_List
    {
        $selected = $this->getSelectedType($gridField);

        if ($selected === '') {
            return $dataList;
        }

        return $dataList->filter('TicketType', $selected);
    }

    /**
     * Reads the selected ticket type from GridField state.
     *
     * @param GridField $gridField
     * @return string
     */
    private function getSelectedType(GridField $gridField): string
    {
        $state = $gridField->State;
        $fieldName = static::STATE_KEY;

        return (string) ($state->$fieldName ?? '');
    }
}
