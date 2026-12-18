<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Element;

use DNADesign\Elemental\Models\BaseElement;

// Only declare this class if the Elemental module is installed.
if (!class_exists(BaseElement::class)) {
    return;
}

use Clesson\TicketSystem\Helper\TicketboardLabels;
use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\Control\Director;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\i18n\i18n;
use SilverStripe\Security\Permission;
use SilverStripe\View\Requirements;

/**
 * An Elemental content element that renders the Ticketboard frontend component.
 *
 * @package Clesson\TicketSystem
 * @subpackage Element
 *
 * @property int $ProjectID
 * @method Project Project()
 * @property-read string $TicketboardApiUrl
 * @property-read int $TicketboardProjectId
 * @property-read string $TicketboardLabels
 * @property-read string $TicketboardLocale
 */
class ElementTicketboard extends BaseElement
{
    /**
     * @var string
     */
    private static string $table_name = 'TicketSystem_ElementTicketboard';

    /**
     * @var string
     */
    private static string $singular_name = 'Ticketboard';

    /**
     * @var string
     */
    private static string $plural_name = 'Ticketboards';

    /**
     * @var string
     */
    private static string $class_description = 'Displays a Kanban-style ticketboard for a project.';

    /**
     * Whether the element can be edited inline in the Elemental area.
     *
     * @var bool
     */
    private static bool $inline_editable = true;

    /**
     * @var string
     */
    private static string $icon = 'font-icon-block-layout';

    /**
     * @var array<string, string>
     */
    private static array $has_one = [
        'Project' => Project::class,
    ];

    /**
     * Returns translated field labels.
     *
     * @param bool $includerelations
     * @return array<string, string>
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Project'] = _t(__CLASS__ . '.PROJECT', 'Project');
        $labels['ProjectID'] = _t(__CLASS__ . '.PROJECT', 'Project');

        return $labels;
    }

    /**
     * Returns the CMS edit form fields.
     *
     * @return FieldList
     */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();

        $fields->removeByName(['ProjectID']);

        /** @var DropdownField $projectField */
        $projectField = DropdownField::create(
            'ProjectID',
            $this->fieldLabel('Project'),
            TicketAccessPolicy::accessibleProjects()->map('ID', 'Name')->toArray()
        );
        $projectField->setEmptyString(_t(__CLASS__ . '.SELECT_PROJECT', '-- All projects --'));

        $fields->addFieldToTab('Root.Main', $projectField);

        return $fields;
    }

    /**
     * Returns a short summary text shown in the Elemental overview.
     *
     * @return string
     */
    public function getSummary(): string
    {
        $project = $this->Project();

        if ($project && $project->exists()) {
            return $project->Name;
        }

        return _t(__CLASS__ . '.ALL_PROJECTS_SUMMARY', 'All projects');
    }

    /**
     * Returns the element type label shown in the CMS.
     *
     * @return string
     */
    public function getType(): string
    {
        return _t(__CLASS__ . '.TYPE', 'Ticketboard');
    }

    /**
     * Returns the API URL for the ticketboard component.
     *
     * @return string
     */
    public function getTicketboardApiUrl(): string
    {
        return Director::absoluteURL('ticketboard-api');
    }

    /**
     * Returns the translated texts of the ticketboard as JSON.
     *
     * @return string
     */
    public function getTicketboardLabels(): string
    {
        return TicketboardLabels::toJson();
    }

    /**
     * Returns the current locale, so the API answers in the language of the page.
     *
     * @return string
     */
    public function getTicketboardLocale(): string
    {
        return i18n::get_locale();
    }

    /**
     * Returns the project ID for the ticketboard filter.
     *
     * @return int
     */
    public function getTicketboardProjectId(): int
    {
        return (int) $this->ProjectID;
    }

    /**
     * Loads frontend requirements when the element is rendered.
     *
     * @param bool $holder
     * @return string
     */
    public function forTemplate($holder = true): string
    {
        Requirements::css('clesson-de/silverstripe-ticketsystem:client/ticketboard/dist/ticketboard.css');
        Requirements::javascript('clesson-de/silverstripe-ticketsystem:client/ticketboard/dist/ticketboard.js');

        return parent::forTemplate($holder);
    }

    /**
     * Only administrators may create this element.
     *
     * @param mixed $member
     * @param array $context
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /**
     * Only administrators may edit this element.
     *
     * @param mixed $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /**
     * Only administrators may delete this element.
     *
     * @param mixed $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /**
     * All logged-in members may view this element.
     *
     * @param mixed $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        return TicketAccessPolicy::hasTicketPermission($member);
    }
}




