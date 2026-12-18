<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Extension;

use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketComment;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use Clesson\TicketSystem\Service\TicketAttachmentProtectionService;
use SilverStripe\Assets\File;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\FieldList;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\Queries\SQLSelect;
use SilverStripe\Security\Member;

/**
 * Marks assets that have ever been attached to tickets and applies ticket access to them.
 *
 * @property bool $TicketProtected
 * @package Clesson\TicketSystem
 * @subpackage Extension
 */
class TicketAttachmentExtension extends Extension
{
    private static array $db = [
        'TicketProtected' => 'Boolean',
    ];

    /**
     * Adds the internal protection marker label.
     *
     * @param array $labels
     * @return void
     */
    public function updateFieldLabels(&$labels): void
    {
        $labels['TicketProtected'] = _t(__CLASS__ . '.TICKET_PROTECTED', 'Ticket attachment protection');
    }

    /**
     * Keeps the protection marker out of editable file forms.
     *
     * @param FieldList $fields
     * @return void
     */
    public function updateCMSFields(FieldList $fields): void
    {
        $fields->removeByName('TicketProtected');
    }

    /**
     * Re-applies protection to every stage after publication as a defence in depth.
     *
     * @param DataObject|null $original
     * @return void
     */
    public function onAfterPublish(?DataObject $original = null): void
    {
        $file = $this->getOwner();
        if ($file instanceof File && $file->TicketProtected) {
            (new TicketAttachmentProtectionService())->protect($file);
        }
    }

    /**
     * Restricts ticket-protected File records to any visible owning ticket or an administrator.
     *
     * @param Member|null $member
     * @return bool|null
     */
    public function canView(?Member $member = null): ?bool
    {
        $file = $this->getOwner();
        if (!$file instanceof File || !$file->TicketProtected) {
            return null;
        }
        return $this->canAccessTicketAttachment($member);
    }

    /**
     * Allows an authorized ticket member to view a protected attachment's draft version.
     *
     * @param Member|null $member
     * @return bool|null
     */
    public function canViewNonLive(?Member $member = null): ?bool
    {
        $file = $this->getOwner();
        if (!$file instanceof File || !$file->TicketProtected) {
            return null;
        }
        return $this->canAccessTicketAttachment($member);
    }

    /**
     * Checks ticket access for this file regardless of the stage its marker was read from.
     * Administrators may always access protected files, including detached ones without a ticket.
     * Customers cannot access files that are only attached to internal comments.
     *
     * @param Member|null $member
     * @return bool
     */
    public function canAccessTicketAttachment(?Member $member = null): bool
    {
        $file = $this->getOwner();
        if (!$file instanceof File || !$file->isInDB()) {
            return false;
        }
        if (TicketAccessPolicy::isAdministrator($member)) {
            return true;
        }
        $ticketIDs = $this->getAttachedIDs(Ticket::class, (int) $file->ID);
        $comments = TicketComment::get()->filter('ID', $this->getAttachedIDs(TicketComment::class, (int) $file->ID) ?: 0);

        return $this->containsAny(
            TicketAccessPolicy::accessibleTickets($member),
            array_merge($ticketIDs, $comments->column('TicketID'))
        ) || $this->containsAny(
            TicketAccessPolicy::customerTickets($member),
            array_merge($ticketIDs, $comments->filter('CustomerVisible', true)->column('TicketID'))
        );
    }

    /**
     * Determines whether the list contains at least one of the tickets.
     *
     * @param DataList<Ticket> $tickets
     * @param array<int> $ticketIDs
     * @return bool
     */
    private function containsAny(DataList $tickets, array $ticketIDs): bool
    {
        return $ticketIDs && $tickets->filter('ID', $ticketIDs)->exists();
    }

    /**
     * Reads the owners from the join table so the ambient File reading stage cannot hide them.
     *
     * @param class-string<DataObject> $ownerClass
     * @param int $fileID
     * @return list<int>
     */
    private function getAttachedIDs(string $ownerClass, int $fileID): array
    {
        $component = DataObject::getSchema()->manyManyComponent($ownerClass, 'Attachments');
        $ids = SQLSelect::create(
            sprintf('"%s"', $component['parentField']),
            sprintf('"%s"', $component['join']),
            [sprintf('"%s" = ?', $component['childField']) => $fileID]
        )->execute()->column();

        return array_values(array_unique(array_map('intval', $ids)));
    }
}
