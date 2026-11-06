<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form\GridField;

use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridField_ActionProvider;
use SilverStripe\Forms\GridField\GridField_DataManipulator;
use SilverStripe\Forms\GridField\GridField_FormAction;
use SilverStripe\Forms\GridField\GridField_HTMLProvider;
use SilverStripe\Model\List\SS_List;

/**
 * GridField component that renders a project dropdown filter in the toolbar.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form\GridField
 */
class GridFieldFilter_Project implements GridField_HTMLProvider, GridField_DataManipulator, GridField_ActionProvider
{
    use Injectable;

    /** Retains standalone placement while supporting a shared toolbar slot. */
    public function __construct(private string $fragment = 'before', private bool $searchable = false)
    {
    }

    /**
     * State key used to store the selected project ID.
     */
    private const STATE_KEY = 'GridFieldProjectFilter';

    /**
     * Returns the action names handled by this component.
     *
     * @param GridField $gridField
     * @return array<string>
     */
    public function getActions($gridField): array
    {
        return ['filterbyproject'];
    }

    /**
     * Handles the filter action by storing the selected project in GridField state.
     *
     * @param GridField $gridField
     * @param string $actionName
     * @param array $arguments
     * @param array $data
     * @return void
     */
    public function handleAction(GridField $gridField, $actionName, $arguments, $data): void
    {
        if ($actionName !== 'filterbyproject') {
            return;
        }

        $state = $gridField->State;
        $fieldName = static::STATE_KEY;
        $state->$fieldName = $data['gridfield_project_filter'] ?? '';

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
        $projects = $this->buildAvailableProjects();
        $selected = $this->getSelectedProject($gridField);

        $allLabel = _t(__CLASS__ . '.ALL_PROJECTS', 'All projects');
        $options = ['' => $allLabel] + $projects;

        /** @var DropdownField $dropdownField */
        $dropdownField = DropdownField::create('gridfield_project_filter', '', $options);
        $dropdownField->setValue($selected);
        $dropdownField->setAttribute('aria-label', _t(__CLASS__ . '.LABEL', 'Project'));
        $dropdownField->addExtraClass('no-change-track dropdown');
        if ($this->searchable) {
            $dropdownField->addExtraClass('no-chosen gridfield-searchable-dropdown');
        }
        $dropdownField->setAttribute('style', 'min-width:180px;'
            . ($this->fragment === 'before' ? 'appearance:auto;-webkit-appearance:menulist;' : ''));

        /** @var GridField_FormAction $actionField */
        $actionField = GridField_FormAction::create(
            $gridField,
            'filterbyproject',
            _t(__CLASS__ . '.LABEL', 'Project'),
            'filterbyproject',
            null
        );
        $actionField->setAttribute('style', 'display:none;');
        $actionField->addExtraClass('grid-field__project-filter-action');

        $dropdownField->setAttribute(
            'onchange',
            'this.closest(\'.grid-field\').querySelector(\'.grid-field__project-filter-action\').click();'
        );

        $html = '<div class="ticketsystem-project-filter'
            . ($this->searchable ? ' field dropdown' : '') . '" style="display:inline-flex;align-items:center;gap:8px;'
            . ($this->searchable ? 'width:18rem;max-width:100%;margin:0;' : '')
            . ($this->fragment === 'before' ? 'padding:4px 0 8px;margin-left:16px;' : '') . '">'
            . $dropdownField->forTemplate()
            . $actionField->forTemplate()
            . '</div>';

        return [$this->fragment => $html];
    }

    /**
     * Applies the project filter to the DataList.
     *
     * @param GridField $gridField
     * @param SS_List $dataList
     * @return SS_List
     */
    public function getManipulatedData(GridField $gridField, SS_List $dataList): SS_List
    {
        $selected = $this->getSelectedProject($gridField);

        if ($selected === '') {
            return $dataList;
        }

        $projectId = (int) $selected;

        if ($projectId <= 0) {
            return $dataList;
        }

        return $dataList->filter('ProjectID', $projectId);
    }

    /**
     * Reads the selected project ID from GridField state.
     *
     * @param GridField $gridField
     * @return string
     */
    private function getSelectedProject(GridField $gridField): string
    {
        $state = $gridField->State;
        $fieldName = static::STATE_KEY;

        return (string) ($state->$fieldName ?? '');
    }

    /**
     * Returns an associative array of Project ID => Name.
     *
     * @return array<string, string>
     */
    private function buildAvailableProjects(): array
    {
        $projects = TicketAccessPolicy::accessibleProjects()->sort('Name', 'ASC');
        $result = [];

        foreach ($projects as $project) {
            $result[(string) $project->ID] = $project->Key . ' — ' . $project->Name;
        }

        return $result;
    }
}
