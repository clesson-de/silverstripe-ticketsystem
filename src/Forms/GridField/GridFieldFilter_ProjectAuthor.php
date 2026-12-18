<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form\GridField;

use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\Control\HTTPResponse_Exception;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridField_ActionProvider;
use SilverStripe\Forms\GridField\GridField_DataManipulator;
use SilverStripe\Forms\GridField\GridField_FormAction;
use SilverStripe\Forms\GridField\GridField_HTMLProvider;
use SilverStripe\Model\List\SS_List;
use SilverStripe\Security\Member;

/**
 * Filters projects by author without expanding the accessible project list.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form\GridField
 */
class GridFieldFilter_ProjectAuthor implements GridField_HTMLProvider, GridField_DataManipulator, GridField_ActionProvider
{
    use Injectable;

    /** Stores the applied author independently of search state. */
    public const STATE = 'GridFieldProjectAuthorFilter';
    /** Native action used when the dropdown changes. */
    public const ACTION = 'filterbyprojectauthor';
    /** Grid-relative input name. */
    public const INPUT = 'ProjectAuthor';

    /** Receives the shared toolbar fragment. */
    public function __construct(private string $fragment)
    {
    }

    /** Lists only authors of accessible projects, not the entire CMS member directory. */
    private function options(): array
    {
        $ids = TicketAccessPolicy::accessibleProjects()->columnUnique('AuthorID');
        $options = ['' => _t(__CLASS__ . '.ALL_AUTHORS', 'All authors')];
        // Without accessible projects there are no authors, and the ORM rejects filtering against an empty set.
        if ($ids === []) {
            return $options;
        }
        foreach (Member::get()->filter('ID', $ids)->sort(['Surname' => 'ASC', 'FirstName' => 'ASC']) as $member) {
            $options[$member->ID] = (string) $member->getName();
        }
        return $options;
    }

    /** Rejects malformed IDs while allowing stale selections to produce an empty result. */
    private function validateAuthor(mixed $value): string
    {
        if (!is_string($value) || ($value !== '' && !preg_match('/^[1-9][0-9]*$/D', $value))) {
            throw new HTTPResponse_Exception('Invalid project author filter.', 400);
        }
        return $value;
    }

    /** Declares the dropdown's native action. */
    public function getActions($gridField): array
    {
        return [self::ACTION];
    }

    /** Updates author state without clearing the search and resets pagination. */
    public function handleAction(GridField $gridField, $actionName, $arguments, $data): void
    {
        if ($actionName !== self::ACTION) {
            return;
        }
        $gridField->State->{self::STATE} = $this->validateAuthor($data[$gridField->getName()][self::INPUT] ?? '');
        if (isset($gridField->State->GridFieldPaginator)) {
            $gridField->State->GridFieldPaginator->currentPage = 1;
        }
    }

    /** Renders an accessible dropdown with native CMS submission and shared toolbar arrow styling. */
    public function getHTMLFragments($gridField): array
    {
        $label = _t(Project::class . '.AUTHOR', 'Author');
        $dropdown = DropdownField::create($gridField->getName() . '[' . self::INPUT . ']', '', $this->options());
        $dropdown->setValue($this->validateAuthor($gridField->State->{self::STATE} ?? ''));
        $dropdown->setAttribute('aria-label', $label);
        $dropdown->addExtraClass('no-change-track dropdown');
        $dropdown->setAttribute('style', 'min-width:180px;');
        $dropdown->setAttribute('onchange', 'this.parentElement.querySelector("button").click();');
        $action = GridField_FormAction::create($gridField, self::ACTION, $label, self::ACTION, null);
        $action->setAttribute('style', 'display:none;');
        return [$this->fragment => '<div class="ticketsystem-project-author-filter">'
            . $dropdown->forTemplate() . $action->forTemplate() . '</div>'];
    }

    /** Adds an exact author restriction to the supplied project list. */
    public function getManipulatedData(GridField $gridField, SS_List $dataList): SS_List
    {
        $author = $this->validateAuthor($gridField->State->{self::STATE} ?? '');
        return $author === '' ? $dataList : $dataList->filter('AuthorID', $author);
    }
}
