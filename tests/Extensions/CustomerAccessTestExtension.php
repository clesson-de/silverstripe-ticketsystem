<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Tests\Extensions;

use SilverStripe\Core\Extension;
use SilverStripe\Dev\TestOnly;
use SilverStripe\Security\Member;

/**
 * Answers for one project instead of the project role, like the customer management of a website.
 *
 * @package Clesson\TicketSystem
 * @subpackage Tests
 */
class CustomerAccessTestExtension extends Extension implements TestOnly
{
    /** Project the extension answers for. */
    public static int $projectID = 0;

    /**
     * Actions by the ID of the customer.
     *
     * @var array<int, list<string>>
     */
    public static array $customers = [];

    /**
     * @param array<int> $projectIDs
     */
    protected function updateProjectIDs(array &$projectIDs, Member $member): void
    {
        $projectIDs = array_diff($projectIDs, [self::$projectID]);
        if (isset(self::$customers[(int) $member->ID])) {
            $projectIDs[] = self::$projectID;
        }
    }

    /**
     * @param array<int> $memberIDs
     */
    protected function updateMemberIDs(array &$memberIDs, int $projectID): void
    {
        if ($projectID === self::$projectID) {
            $memberIDs = array_keys(self::$customers);
        }
    }

    protected function updateAllows(bool &$isAllowed, string $action, int $projectID, Member $member): void
    {
        if ($projectID === self::$projectID) {
            $isAllowed = in_array($action, self::$customers[(int) $member->ID] ?? [], true);
        }
    }
}
