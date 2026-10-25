<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\TicketPermission;
use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Model\Ticket;
use SilverStripe\ORM\DataList;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;

/**
 * Applies the ticket system's global permission and project membership boundary.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
class TicketAccessPolicy
{
    /**
     * Returns the member supplied for an authorization check, or the current member.
     *
     * @param mixed $member
     * @return Member|null
     */
    private static function resolveMember(mixed $member): ?Member
    {
        if ($member instanceof Member) {
            return $member;
        }

        return $member === null ? Security::getCurrentUser() : null;
    }

    /**
     * Determines whether the member has global ticket-system access.
     *
     * @param mixed $member
     * @return bool
     */
    public static function hasTicketPermission(mixed $member = null): bool
    {
        $member = self::resolveMember($member);

        return $member !== null && Permission::check(
            ['ADMIN', TicketPermission::ADMIN, TicketPermission::USER],
            'any',
            $member
        );
    }

    /**
     * Determines whether the member has all-project administrative access.
     *
     * @param mixed $member
     * @return bool
     */
    public static function isAdministrator(mixed $member = null): bool
    {
        $member = self::resolveMember($member);

        return $member !== null && Permission::check(
            ['ADMIN', TicketPermission::ADMIN],
            'any',
            $member
        );
    }

    /**
     * Checks project access; ordinary users require a persisted project membership.
     *
     * @param Project|int|null $project
     * @param mixed $member
     * @return bool
     */
    public static function canAccessProject(Project|int|null $project, mixed $member = null): bool
    {
        $member = self::resolveMember($member);
        if ($member === null || !self::hasTicketPermission($member)) {
            return false;
        }

        $projectID = $project instanceof Project ? (int) $project->ID : (int) $project;
        if ($projectID <= 0 || !Project::get()->byID($projectID)) {
            return false;
        }

        if (self::isAdministrator($member)) {
            return true;
        }

        return ProjectMember::get()->filter([
            'ProjectID' => $projectID,
            'MemberID' => $member->ID,
        ])->exists();
    }

    /**
     * Checks ticket access; projectless legacy records are administrator-only.
     *
     * @param Ticket $ticket
     * @param mixed $member
     * @return bool
     */
    public static function canAccessTicket(?Ticket $ticket, mixed $member = null): bool
    {
        if ($ticket === null || !$ticket->exists()) {
            return false;
        }

        $member = self::resolveMember($member);
        if ($member === null || !self::hasTicketPermission($member)) {
            return false;
        }

        if (self::isAdministrator($member)) {
            return true;
        }

        return self::canAccessProject((int) $ticket->ProjectID, $member);
    }

    /**
     * Authorizes edits against the persisted source, not a submitted destination.
     *
     * Kept separate from current-data access checks used during onAfterWrite notifications.
     *
     * @param Ticket $ticket
     * @param mixed $member
     * @return bool
     */
    public static function canEditTicket(Ticket $ticket, mixed $member = null): bool
    {
        $persisted = $ticket->isInDB() ? Ticket::get()->byID((int) $ticket->ID) : null;

        return self::canAccessTicket($persisted, $member);
    }

    /**
     * Returns projects visible to the member without membership join duplication.
     *
     * @param mixed $member
     * @return DataList<Project>
     */
    public static function accessibleProjects(mixed $member = null): DataList
    {
        $member = self::resolveMember($member);
        if ($member === null || !self::hasTicketPermission($member)) {
            return Project::get()->filter('ID', 0);
        }

        if (self::isAdministrator($member)) {
            return Project::get();
        }

        $projectIDs = ProjectMember::get()->filter('MemberID', $member->ID)->column('ProjectID');

        return $projectIDs ? Project::get()->filter('ID', $projectIDs) : Project::get()->filter('ID', 0);
    }

    /**
     * Returns tickets visible to the member before callers apply limits or aggregation.
     *
     * @param mixed $member
     * @return DataList<Ticket>
     */
    public static function accessibleTickets(mixed $member = null): DataList
    {
        $member = self::resolveMember($member);
        if ($member === null || !self::hasTicketPermission($member)) {
            return Ticket::get()->filter('ID', 0);
        }

        if (self::isAdministrator($member)) {
            return Ticket::get();
        }

        $projectIDs = self::accessibleProjects($member)->column('ID');

        return $projectIDs ? Ticket::get()->filter('ProjectID', $projectIDs) : Ticket::get()->filter('ID', 0);
    }

    /**
     * Checks that an explicit notification recipient may access the ticket's project.
     *
     * @param Ticket $ticket
     * @param Member $recipient
     * @return bool
     */
    public static function canNotify(Ticket $ticket, Member $recipient): bool
    {
        return self::canAccessTicket($ticket, $recipient);
    }
}
