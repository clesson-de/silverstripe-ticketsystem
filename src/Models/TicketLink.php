<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\TicketSystem\Constant\TicketLinkType;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use Clesson\TicketSystem\Service\NotificationFacade;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\ORM\DataObject;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * A directional link between two tickets with a typed relationship.
 *
 * @property string $LinkType
 * @property int $SourceTicketID
 * @property int $TargetTicketID
 *
 * @method Ticket SourceTicket()
 * @method Ticket TargetTicket()
 *
 * @property-read string $Title
 *
 * @package Clesson\TicketSystem
 * @subpackage Model
 */
class TicketLink extends DataObject
{
    /**
     * @inheritdoc
     */
    private static string $table_name = 'TicketSystem_TicketLink';

    /**
     * @inheritdoc
     */
    private static string $default_sort = '"Created" DESC';

    /**
     * @inheritdoc
     */
    private static string $singular_name = 'Ticket link';

    /**
     * @inheritdoc
     */
    private static string $plural_name = 'Ticket links';

    /**
     * @inheritdoc
     */
    private static array $db = [
        'LinkType' => 'Varchar(30)',
    ];

    /**
     * @inheritdoc
     */
    private static array $has_one = [
        'SourceTicket' => Ticket::class,
        'TargetTicket' => Ticket::class,
    ];

    /**
     * @inheritdoc
     */
    private static array $summary_fields = [
        'LinkTypeLabel',
        'TargetTicket.TicketNumber',
        'TargetTicket.Summary',
    ];

    /**
     * @inheritdoc
     */
    public function populateDefaults(): void
    {
        parent::populateDefaults();
        $this->LinkType = TicketLinkType::RELATES_TO;
    }

    /**
     * Logs the link creation and notifies ticket stakeholders.
     *
     * @inheritdoc
     */
    public function onAfterWrite(): void
    {
        parent::onAfterWrite();

        $sourceTicket = $this->SourceTicket();

        if (
            !$sourceTicket
            || !$sourceTicket->exists()
            || !TicketAccessPolicy::canAccessTicket($sourceTicket)
            || !TicketAccessPolicy::canAccessTicket($this->TargetTicket())
        ) {
            return;
        }

        $targetTicket = $this->TargetTicket();
        $targetNumber = $targetTicket?->TicketNumber ?? '';

        TicketLog::log($sourceTicket, 'LINK_ADDED', [
            'type' => TicketLinkType::label($this->LinkType),
            'ticket' => $targetNumber,
            'targetTicketID' => (int) $this->TargetTicketID,
        ]);

        $this->notifyLinkStakeholders($sourceTicket);
    }

    /**
     * Notifies ticket author, assignee, and watchers about a new link.
     *
     * @param Ticket $ticket
     * @return void
     */
    private function notifyLinkStakeholders(Ticket $ticket): void
    {
        $recipients = [];
        $seen = [];
        $currentUser = Security::getCurrentUser();
        $currentUserID = $currentUser ? (int) $currentUser->ID : 0;

        if ($currentUserID > 0) {
            $seen[$currentUserID] = true;
        }

        $author = $ticket->Author();
        if ($author && $author->exists() && !isset($seen[$author->ID])) {
            if ($this->isMemberNotifiable((int) $author->ID, (int) $ticket->ProjectID)) {
                $recipients[] = $author;
            }
            $seen[$author->ID] = true;
        }

        $assignee = $ticket->Assignee();
        if ($assignee && $assignee->exists() && !isset($seen[$assignee->ID])) {
            if ($this->isMemberNotifiable((int) $assignee->ID, (int) $ticket->ProjectID)) {
                $recipients[] = $assignee;
            }
            $seen[$assignee->ID] = true;
        }

        if (empty($recipients)) {
            return;
        }

        $ticketNumber = $ticket->TicketNumber;
        $summary = $ticket->Summary;
        $linkType = TicketLinkType::label($this->LinkType);
        $targetNumber = $this->TargetTicket()?->TicketNumber ?? '';

        NotificationFacade::create()->sendTicketLocalizedInfo(
            $ticket,
            $recipients,
            'NotifyOnLink',
            function (Member $recipient) use ($ticketNumber, $summary, $linkType, $targetNumber): array {
            $subject = _t(
                Ticket::class . '.LINK_NOTIFICATION_SUBJECT',
                'Ticket linked: {ticket}',
                ['ticket' => $ticketNumber]
            );

            $body = _t(
                Ticket::class . '.LINK_NOTIFICATION_BODY',
                'Hello {firstname}, the ticket {ticket} "{summary}" has been linked ({linkType}) to {targetTicket}.',
                [
                    'firstname'    => $recipient->FirstName,
                    'ticket'       => $ticketNumber,
                    'summary'      => $summary,
                    'linkType'     => $linkType,
                    'targetTicket' => $targetNumber,
                ]
            );

                return [$subject, $body];
            },
            $this->TargetTicket()
        );
    }

    /**
     * Checks if a member has link notifications enabled for the project.
     *
     * @param int $memberID
     * @param int $projectID
     * @return bool
     */
    private function isMemberNotifiable(int $memberID, int $projectID): bool
    {
        if ($projectID <= 0 || $memberID <= 0) {
            return false;
        }

        $membership = ProjectMember::get()->filter([
            'ProjectID' => $projectID,
            'MemberID'  => $memberID,
        ])->first();

        if (!$membership) {
            return false;
        }

        return (bool) $membership->NotifyOnLink;
    }

    /**
     * Returns the display title for this link.
     *
     * @return string
     */
    public function getTitle(): string
    {
        $target = $this->TargetTicket();
        $label = TicketLinkType::label($this->LinkType);

        if ($target && $target->exists() && TicketAccessPolicy::canAccessTicket($target)) {
            return $label . ' ' . $target->TicketNumber;
        }

        return $label;
    }

    /**
     * Returns the translated link type label.
     *
     * @return string
     */
    public function getLinkTypeLabel(): string
    {
        return TicketLinkType::label($this->LinkType);
    }

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['LinkType']      = _t(__CLASS__ . '.LINK_TYPE', 'Link type');
        $labels['LinkTypeLabel'] = _t(__CLASS__ . '.LINK_TYPE', 'Link type');
        $labels['SourceTicket']  = _t(__CLASS__ . '.SOURCE_TICKET', 'Source ticket');
        $labels['TargetTicket']  = _t(__CLASS__ . '.TARGET_TICKET', 'Target ticket');
        $labels['ID']            = _t('Clesson\TicketSystem\Common.ID', 'ID');
        $labels['Created']       = _t('Clesson\TicketSystem\Common.CREATED', 'Created');
        $labels['LastEdited']    = _t('Clesson\TicketSystem\Common.LAST_EDITED', 'Last edited');
        return $labels;
    }

    /**
     * @inheritdoc
     */
    public function validate(): ValidationResult
    {
        $result = parent::validate();

        if (!$this->TargetTicketID) {
            $result->addError(_t(
                'SilverStripe\Forms\Form.FIELDISREQUIRED',
                '{name} is required',
                ['name' => $this->fieldLabel('TargetTicket')]
            ));
        }

        if (!$this->LinkType) {
            $result->addError(_t(
                'SilverStripe\Forms\Form.FIELDISREQUIRED',
                '{name} is required',
                ['name' => $this->fieldLabel('LinkType')]
            ));
        }

        $source = $this->SourceTicket();
        $target = $this->TargetTicket();
        if (
            !$source
            || !$source->exists()
            || !$target
            || !$target->exists()
            || $source->isArchived()
            || $target->isArchived()
            || !TicketAccessPolicy::canAccessTicket($source)
            || !TicketAccessPolicy::canAccessTicket($target)
        ) {
            $result->addError(_t(
                __CLASS__ . '.TICKET_ACCESS_DENIED',
                'You must be able to access both tickets to create or edit a link.'
            ));
        }

        return $result;
    }

    /**
     * @inheritdoc
     */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();

        $fields->removeByName(['SourceTicketID', 'TargetTicketID', 'LinkType']);

        /** @var DropdownField $linkTypeField */
        $linkTypeField = DropdownField::create('LinkType', $this->fieldLabel('LinkType'), TicketLinkType::options());

        /** @var DropdownField $targetTicketField */
        $targetTicketField = DropdownField::create(
            'TargetTicketID',
            $this->fieldLabel('TargetTicket'),
            TicketAccessPolicy::accessibleTickets()->map('ID', 'Title')
        )->setEmptyString(_t(__CLASS__ . '.SELECT_TICKET', '-- Select ticket --'));

        $fields->addFieldsToTab('Root.Main', [$linkTypeField, $targetTicketField]);

        return $fields;
    }

    /**
     * Ticket users and ticket admins may create links.
     * Authorizes the source before the target is selected in the add form.
     * Final source and target relations are checked by validate().
     *
     * @param mixed $member
     * @param array $context
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        $source = $context['Parent'] ?? $this->SourceTicket();
        $target = $this->TargetTicket();

        return $source instanceof Ticket && $source->exists()
            && !$source->isArchived()
            && TicketAccessPolicy::canAccessTicket($source, $member)
            && (!$this->TargetTicketID || (
                $target && $target->exists()
                && !$target->isArchived()
                && TicketAccessPolicy::canAccessTicket($target, $member)
            ));
    }

    /**
     * Ticket users and ticket admins may edit links.
     *
     * @param mixed $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        if (!$this->isInDB()) {
            return $this->canCreate($member);
        }

        return TicketAccessPolicy::canAccessTicket($this->SourceTicket(), $member)
            && TicketAccessPolicy::canAccessTicket($this->TargetTicket(), $member);
    }

    /**
     * Ticket users and ticket admins may delete links.
     *
     * @param mixed $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return TicketAccessPolicy::canAccessTicket($this->SourceTicket(), $member)
            && TicketAccessPolicy::canAccessTicket($this->TargetTicket(), $member);
    }

    /**
     * Any ticket user or admin may view links.
     *
     * @param mixed $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        if (!$this->isInDB()) {
            return $this->canCreate($member);
        }

        return TicketAccessPolicy::canAccessTicket($this->SourceTicket(), $member)
            && TicketAccessPolicy::canAccessTicket($this->TargetTicket(), $member);
    }
}
