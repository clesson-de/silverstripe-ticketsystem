<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\CustomerAction;
use Clesson\TicketSystem\Constant\ProjectRole;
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
 * Two boundaries exist. The "access" methods describe the team: board, CMS, MCP, work logs, links and
 * the activity log use them, and members with the role "client" never pass them. Customers only pass
 * the methods that name them. New features are therefore closed to customers until they are opened.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
class TicketAccessPolicy
{
    /**
     * Notification settings whose messages customers may receive; all others stay within the team.
     *
     * @var list<string>
     */
    private const CUSTOMER_NOTIFICATIONS = ['NotifyOnComment', 'NotifyOnOwnTicketStatusChange'];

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
     * Checks the team's project access; ordinary users require a membership other than "client".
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

        return self::teamMemberships($member)->filter('ProjectID', $projectID)->exists();
    }

    /**
     * Returns the member's team memberships. A "client" membership outweighs any other in its project.
     *
     * @param Member $member
     * @return DataList<ProjectMember>
     */
    private static function teamMemberships(Member $member): DataList
    {
        $memberships = ProjectMember::get()->filter('MemberID', $member->ID);
        $clientProjectIDs = self::clientMemberships($member)->column('ProjectID');

        return $clientProjectIDs ? $memberships->exclude('ProjectID', $clientProjectIDs) : $memberships;
    }

    /**
     * Returns the memberships with the role "client".
     *
     * @param Member $member
     * @return DataList<ProjectMember>
     */
    private static function clientMemberships(Member $member): DataList
    {
        return ProjectMember::get()->filter(['MemberID' => $member->ID, 'Role' => ProjectRole::CLIENT]);
    }

    /**
     * Returns the projects in which the member is a customer, see {@see CustomerAccess}.
     *
     * @param mixed $member
     * @return DataList<Project>
     */
    public static function customerProjects(mixed $member = null): DataList
    {
        $member = self::resolveMember($member);
        $hasPermission = $member !== null
            && Permission::check([TicketPermission::CUSTOMER, TicketPermission::USER], 'any', $member);
        if (!$hasPermission || self::isAdministrator($member)) {
            return Project::get()->filter('ID', 0);
        }

        return Project::get()->filter('ID', CustomerAccess::singleton()->getProjectIDs($member) ?: 0);
    }

    /**
     * Returns the tickets a customer may see. Archived tickets count as deleted for them.
     *
     * @param mixed $member
     * @return DataList<Ticket>
     */
    public static function customerTickets(mixed $member = null): DataList
    {
        $projectIDs = self::customerProjects($member)->column('ID');

        return $projectIDs
            ? Ticket::get()->filter(['ProjectID' => $projectIDs, 'ArchivedAt' => null])
            : Ticket::get()->filter('ID', 0);
    }

    /**
     * Determines whether the member is a customer in the project.
     *
     * @param int $projectID
     * @param mixed $member
     * @return bool
     */
    public static function isCustomerOfProject(int $projectID, mixed $member = null): bool
    {
        return $projectID > 0 && self::customerProjects($member)->filter('ID', $projectID)->exists();
    }

    /**
     * Determines whether the member is a customer in the project and may do this there.
     *
     * @param string $action One of {@see CustomerAction}
     * @param int $projectID
     * @param mixed $member
     * @return bool
     */
    public static function customerMay(string $action, int $projectID, mixed $member = null): bool
    {
        $member = self::resolveMember($member);

        return $member !== null
            && self::isCustomerOfProject($projectID, $member)
            && CustomerAccess::singleton()->allows($action, $projectID, $member);
    }

    /**
     * Determines whether the member sees the stored ticket as a customer.
     *
     * @param Ticket|null $ticket
     * @param mixed $member
     * @return bool
     */
    public static function isCustomerOfTicket(?Ticket $ticket, mixed $member = null): bool
    {
        return $ticket !== null
            && $ticket->exists()
            && self::customerTickets($member)->filter('ID', $ticket->ID)->exists();
    }

    /**
     * Determines whether the member may read the ticket, as part of the team or as a customer.
     *
     * Customers must not see everything on it: see TicketComment::canView() and TicketLog::canView().
     *
     * @param Ticket|null $ticket
     * @param mixed $member
     * @return bool
     */
    public static function canViewTicket(?Ticket $ticket, mixed $member = null): bool
    {
        return self::canAccessTicket($ticket, $member) || self::isCustomerOfTicket($ticket, $member);
    }

    /**
     * Checks the team's ticket access; projectless legacy records are administrator-only.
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
     * Returns projects the member works on, without membership join duplication.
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

        $projectIDs = self::teamMemberships($member)->column('ProjectID');

        return $projectIDs ? Project::get()->filter('ID', $projectIDs) : Project::get()->filter('ID', 0);
    }

    /**
     * Returns tickets the member works on, before callers apply limits or aggregation.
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
     * Checks that an explicit notification recipient may receive this kind of message.
     *
     * @param Ticket $ticket
     * @param Member $recipient
     * @param string|null $preference
     * @return bool
     */
    public static function canNotify(Ticket $ticket, Member $recipient, ?string $preference = null): bool
    {
        return self::canAccessTicket($ticket, $recipient)
            || (in_array($preference, self::CUSTOMER_NOTIFICATIONS, true)
                && self::isCustomerOfTicket($ticket, $recipient));
    }
}
