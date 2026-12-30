<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\CustomerAction;
use Clesson\TicketSystem\Constant\ProjectRole;
use Clesson\TicketSystem\Model\ProjectMember;
use SilverStripe\Core\Extensible;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Security\Member;

/**
 * Answers who is a customer of which project and what they may do there.
 *
 * Without an extension the project role "client" decides, and every customer may do everything. A website
 * with its own customer management answers through an extension on this class instead:
 *
 * - updateProjectIDs(array &$projectIDs, Member $member)
 * - updateMemberIDs(array &$memberIDs, int $projectID)
 * - updateAllows(bool &$isAllowed, string $action, int $projectID, Member $member)
 *
 * The first two answer the same question from both sides and must agree. The permission to use tickets as a
 * customer is always checked in addition, see {@see TicketAccessPolicy::customerProjects()}.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
class CustomerAccess
{
    use Extensible;
    use Injectable;

    /**
     * Returns the projects in which the member is a customer. Whoever works on a project is none there.
     *
     * @param Member $member
     * @return list<int>
     */
    public function getProjectIDs(Member $member): array
    {
        $memberships = ProjectMember::get()->filter('MemberID', $member->ID);
        $clientIDs = $this->ids($memberships->filter('Role', ProjectRole::CLIENT)->column('ProjectID'));
        // The role "client" outweighs any other role in the same project
        $teamIDs = array_diff($this->ids($memberships->exclude('Role', ProjectRole::CLIENT)->column('ProjectID')), $clientIDs);

        $projectIDs = $clientIDs;
        $this->extend('updateProjectIDs', $projectIDs, $member);

        return array_values(array_diff($this->ids($projectIDs), $teamIDs));
    }

    /**
     * Returns the accounts of all customers of a project, whether or not they may use tickets at the moment.
     *
     * @param int $projectID
     * @return list<int>
     */
    public function getMemberIDs(int $projectID): array
    {
        $memberIDs = $this->ids(ProjectMember::get()
            ->filter(['ProjectID' => $projectID, 'Role' => ProjectRole::CLIENT])
            ->column('MemberID'));
        $this->extend('updateMemberIDs', $memberIDs, $projectID);

        return $this->ids($memberIDs);
    }

    /**
     * Determines whether the customer may do this in the project. Call it only for customers of the project.
     *
     * @param string $action One of {@see CustomerAction}
     * @param int $projectID
     * @param Member $member
     * @return bool
     */
    public function allows(string $action, int $projectID, Member $member): bool
    {
        $isAllowed = isset(CustomerAction::options()[$action]);
        $this->extend('updateAllows', $isAllowed, $action, $projectID, $member);

        return $isAllowed;
    }

    /**
     * Returns each valid ID once.
     *
     * @param array<int|string|null> $ids
     * @return list<int>
     */
    private function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map(intval(...), $ids))));
    }
}
