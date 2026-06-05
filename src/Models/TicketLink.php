<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\TicketSystem\Constant\TicketLinkType;
use Clesson\TicketSystem\Constant\TicketPermission;
use Clesson\TicketSystem\Service\NotificationFacade;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\ORM\DataObject;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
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

        if (!$sourceTicket || !$sourceTicket->exists()) {
            return;
        }

        $targetTicket = $this->TargetTicket();
        $targetNumber = $targetTicket?->TicketNumber ?? '';

        TicketLog::log($sourceTicket, 'LINK_ADDED', [
            'type'   => TicketLinkType::label($this->LinkType),
            'ticket' => $targetNumber,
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

        NotificationFacade::create()->sendLocalizedInfo($recipients, function (Member $recipient) use ($ticketNumber, $summary, $linkType, $targetNumber): array {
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
        });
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
            return true;
        }

        $membership = ProjectMember::get()->filter([
            'ProjectID' => $projectID,
            'MemberID'  => $memberID,
        ])->first();

        if (!$membership) {
            return true;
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

        if ($target && $target->exists()) {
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
            Ticket::get()->map('ID', 'Title')
        )->setEmptyString(_t(__CLASS__ . '.SELECT_TICKET', '-- Select ticket --'));

        $fields->addFieldsToTab('Root.Main', [$linkTypeField, $targetTicketField]);

        return $fields;
    }

    /**
     * Ticket users and ticket admins may create links.
     * Cannot create links on archived tickets.
     *
     * @param mixed $member
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        if ($this->SourceTicketID) {
            $ticket = $this->SourceTicket();
            if ($ticket && $ticket->isArchived()) {
                return false;
            }
        }

        return Permission::check([TicketPermission::ADMIN, TicketPermission::USER], 'any', $member);
    }

    /**
     * Ticket users and ticket admins may edit links.
     *
     * @param mixed $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        return Permission::check([TicketPermission::ADMIN, TicketPermission::USER], 'any', $member);
    }

    /**
     * Ticket users and ticket admins may delete links.
     *
     * @param mixed $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return Permission::check([TicketPermission::ADMIN, TicketPermission::USER], 'any', $member);
    }

    /**
     * Any ticket user or admin may view links.
     *
     * @param mixed $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        return Permission::check([TicketPermission::ADMIN, TicketPermission::USER], 'any', $member);
    }
}



