<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\TicketSystem\Controller\TicketboardPageController;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;

/**
 * A page type that renders the Ticketboard frontend component.
 *
 * @package Clesson\TicketSystem
 * @subpackage Model
 *
 * @property int $ProjectID
 * @method Project Project()
 */
class TicketboardPage extends SiteTree
{
    /**
     * @var string
     */
    private static string $controller_name = TicketboardPageController::class;

    /**
     * @var string
     */
    private static string $table_name = 'TicketSystem_TicketboardPage';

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
    private static string $description = 'Displays a Kanban-style ticketboard in the frontend.';

    /**
     * @var string
     */
    private static string $icon_class = 'font-icon-block-layout';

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

        /** @var DropdownField $projectField */
        $projectField = DropdownField::create(
            'ProjectID',
            $this->fieldLabel('Project'),
            TicketAccessPolicy::accessibleProjects()->map('ID', 'Name')->toArray()
        );
        $projectField->setEmptyString(_t(__CLASS__ . '.SELECT_PROJECT', '-- All projects --'));

        $fields->addFieldToTab('Root.Main', $projectField, 'Content');

        return $fields;
    }
}
