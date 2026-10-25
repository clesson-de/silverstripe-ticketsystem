<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Extension;

use Clesson\TicketSystem\Form\GridFieldConfig_ProjectSettingsInMember;
use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Security\Security;

/**
 * Extends the Member model with a tab showing project memberships and their settings.
 *
 * @package Clesson\TicketSystem
 * @subpackage Extension
 */
class MemberProjectSettingsExtension extends Extension
{
    /**
     * Adds translated labels for relations contributed by this extension.
     *
     * @param array $labels
     * @return void
     */
    public function updateFieldLabels(&$labels): void
    {
        $labels['TicketSystem_ProjectMemberships'] = _t(__CLASS__ . '.PROJECT_MEMBERSHIPS', 'Project settings');
    }

    /**
     * Adds a "Ticket Projects" tab with a GridField to manage project membership settings.
     *
     * @param FieldList $fields
     * @return void
     */
    public function updateCMSFields(FieldList $fields): void
    {
        $owner = $this->getOwner();

        if (!$owner->exists()) {
            return;
        }

        $currentUser = Security::getCurrentUser();
        if (
            !$currentUser
            || (
                (int) $currentUser->ID !== (int) $owner->ID
                && !TicketAccessPolicy::isAdministrator($currentUser)
            )
            || !TicketAccessPolicy::hasTicketPermission($currentUser)
        ) {
            return;
        }

        $memberships = ProjectMember::get()->filter('MemberID', $owner->ID);

        /** @var GridField $projectSettingsField */
        $projectSettingsField = GridField::create(
            'TicketSystem_ProjectMemberships',
            '',
            $memberships,
            GridFieldConfig_ProjectSettingsInMember::create()
        );

        $fields->addFieldToTab(
            'Root.' . _t(__CLASS__ . '.TAB_TICKET_PROJECTS', 'Ticket Projects'),
            $projectSettingsField
        );
    }
}
