<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Tests\Services;

use Clesson\TicketSystem\Constant\TicketReminderOutcome;
use Clesson\TicketSystem\Constant\TicketReminderReason;
use Clesson\TicketSystem\Constant\TicketReminderStatus;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketComment;
use Clesson\TicketSystem\Model\TicketLink;
use Clesson\TicketSystem\Model\TicketReminderDelivery;
use Clesson\TicketSystem\Model\TicketReminderState;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use Clesson\TicketSystem\Service\TicketReminderDeliveryRepository;
use Clesson\TicketSystem\Service\TicketReminderService;
use Clesson\TicketSystem\Service\TicketReminderStateService;
use Clesson\TicketSystem\Service\TicketNotificationPolicy;
use DateTimeImmutable;
use SilverStripe\Assets\File;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Regression tests for project access and reminder delivery episodes.
 *
 * @package Clesson\TicketSystem
 * @subpackage Tests
 */
class TicketAccessAndReminderStateTest extends SapphireTest
{
    protected $usesDatabase = true;

    private Member $admin;
    private Member $projectUser;
    private Member $nonMember;
    private Project $project;
    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        // Create configuration before ticket hooks run and never dispatch real notifications.
        $config = TicketSystemConfig::currentRecord();
        $config->NotificationService = '';
        $config->write();
        $suffix = bin2hex(random_bytes(4));

        $adminGroup = Group::create(['Title' => 'Ticket administrators ' . $suffix]);
        $adminGroup->write();
        Permission::grant((int) $adminGroup->ID, 'TICKET_ADMIN');

        $userGroup = Group::create(['Title' => 'Ticket users ' . $suffix]);
        $userGroup->write();
        Permission::grant((int) $userGroup->ID, 'TICKET_USER');
        $this->admin = $this->createMember('ticket-admin-' . $suffix . '@example.test', $adminGroup);
        $this->projectUser = $this->createMember('project-user-' . $suffix . '@example.test', $userGroup);
        $this->nonMember = $this->createMember('non-member-' . $suffix . '@example.test', $userGroup);
        Permission::reset();
        Security::setCurrentUser($this->admin);

        $this->project = Project::create([
            'Name' => 'Policy test project ' . $suffix,
            'Key' => 'P' . strtoupper($suffix),
            'Description' => 'Project used by authorization tests.',
        ]);
        $this->project->write();

        $membership = ProjectMember::create([
            'ProjectID' => $this->project->ID,
            'MemberID' => $this->projectUser->ID,
        ]);
        $membership->write();

        $this->ticket = Ticket::create([
            'ProjectID' => $this->project->ID,
            'Summary' => 'Reminder episode test',
            'DueDate' => (new DateTimeImmutable('-2 days'))->format('Y-m-d'),
            'Status' => TicketStatus::OPEN,
            'AuthorID' => $this->admin->ID,
        ]);
        $this->ticket->write();
    }

    protected function tearDown(): void
    {
        Security::setCurrentUser(null);
        parent::tearDown();
    }

    public function testTicketUsersNeedProjectMembershipAndAdministratorsAreGlobal(): void
    {
        $this->assertTrue(TicketAccessPolicy::canAccessProject($this->project, $this->projectUser));
        $this->assertTrue(TicketAccessPolicy::canAccessTicket($this->ticket, $this->projectUser));
        $this->assertFalse(TicketAccessPolicy::canAccessProject($this->project, $this->nonMember));
        $this->assertFalse(TicketAccessPolicy::canAccessTicket($this->ticket, $this->nonMember));
        $this->assertTrue(TicketAccessPolicy::canAccessProject($this->project, $this->admin));
        $this->assertTrue(TicketAccessPolicy::canAccessTicket($this->ticket, $this->admin));
    }

    public function testProjectChangeChecksThePersistedSourceProject(): void
    {
        $destination = Project::create([
            'Name' => 'Unshared destination',
            'Key' => 'D' . strtoupper(bin2hex(random_bytes(4))),
            'Description' => 'Not accessible to the project user.',
        ]);
        $destination->write();

        $this->ticket->ProjectID = $destination->ID;
        Security::setCurrentUser($this->projectUser);

        $this->assertTrue(TicketAccessPolicy::canEditTicket($this->ticket, $this->projectUser));
        $this->assertFalse(TicketAccessPolicy::canAccessTicket($this->ticket, $this->projectUser));
        $this->assertFalse($this->ticket->validate()->isValid());
    }

    /**
     * ADMIN remains global, including projectless repair, without a ticket-specific grant.
     */
    public function testSiteAdministratorCanAccessEveryProjectAndRepairProjectlessTickets(): void
    {
        $this->logInWithPermission('ADMIN');
        $siteAdministrator = Security::getCurrentUser();
        $this->assertTrue(Permission::check('ADMIN', 'any', $siteAdministrator));
        $this->assertTrue(TicketAccessPolicy::isAdministrator($siteAdministrator));
        $this->assertTrue(TicketAccessPolicy::canAccessProject($this->project, $siteAdministrator));
        $this->assertTrue(TicketAccessPolicy::canAccessTicket($this->ticket, $siteAdministrator));
        $this->ticket->ProjectID = 0;
        $this->assertTrue($this->ticket->canView($siteAdministrator));
        $this->assertTrue($this->ticket->canEdit($siteAdministrator));
        $this->assertFalse($this->ticket->canView($this->projectUser));
    }

    /**
     * Project membership and authorship do not replace the global ticket permission.
     */
    public function testMembershipAndAuthorshipAloneDoNotGrantTicketAccess(): void
    {
        $group = Group::create(['Title' => 'Members without ticket permission']);
        $group->write();
        $member = $this->createMember('no-ticket-permission@example.test', $group);
        ProjectMember::create([
            'ProjectID' => $this->project->ID,
            'MemberID' => $member->ID,
        ])->write();
        $this->ticket->AuthorID = $member->ID;
        Permission::reset();
        $this->assertFalse(TicketAccessPolicy::hasTicketPermission($member));
        $this->assertFalse(TicketAccessPolicy::canAccessTicket($this->ticket, $member));
        $this->assertFalse(TicketAccessPolicy::canAccessProject($this->project, $member));
        $this->assertSame(0, TicketAccessPolicy::accessibleTickets($member)->count());
        $this->assertSame([], TicketNotificationPolicy::eligibleRecipients($this->ticket, [$member]));
    }

    public function testAssigneeMustHaveAccessToTheTicketProject(): void
    {
        $this->ticket->AssigneeID = $this->nonMember->ID;
        $this->assertFalse($this->ticket->validate()->isValid());

        $this->ticket->AssigneeID = $this->projectUser->ID;
        $this->assertTrue($this->ticket->validate()->isValid());
    }

    public function testCommentRepliesCannotCrossTicketBoundaries(): void
    {
        $parent = TicketComment::create([
            'TicketID' => $this->ticket->ID,
            'AuthorID' => $this->admin->ID,
            'Comment' => 'Parent comment',
        ]);
        $parent->write();

        $destination = Project::create([
            'Name' => 'Comment destination',
            'Key' => 'C' . strtoupper(bin2hex(random_bytes(4))),
            'Description' => 'Project for parent validation.',
        ]);
        $destination->write();
        $otherTicket = Ticket::create([
            'ProjectID' => $destination->ID,
            'Summary' => 'Other comment ticket',
            'AuthorID' => $this->admin->ID,
        ]);
        $otherTicket->write();

        $reply = TicketComment::create([
            'TicketID' => $otherTicket->ID,
            'ParentCommentID' => $parent->ID,
            'Comment' => 'Cross-ticket reply',
        ]);
        $this->assertFalse($reply->validate()->isValid());
        $this->assertTrue($parent->canView($this->projectUser));
        $this->assertFalse($parent->canView($this->nonMember));
    }

    public function testArchiveAndRestoreActionsEnforceTheirSeparatePermissions(): void
    {
        $this->ticket->archive();
        $this->assertTrue($this->ticket->isArchived());
        $this->assertFalse($this->ticket->canEdit($this->admin));
        $this->assertTrue($this->ticket->canDelete($this->admin));
        $this->assertTrue($this->ticket->canRestore($this->admin));
        $this->assertFalse($this->ticket->canRestore($this->projectUser));

        $this->ticket->restore();
        $this->assertFalse($this->ticket->isArchived());
        $this->assertTrue($this->ticket->canEdit($this->projectUser));
    }

    public function testNotificationRecipientsMustStillHaveProjectAccess(): void
    {
        $this->assertSame(
            [$this->projectUser],
            TicketNotificationPolicy::eligibleRecipients($this->ticket, [$this->projectUser])
        );
        $this->assertSame(
            [],
            TicketNotificationPolicy::eligibleRecipients($this->ticket, [$this->nonMember])
        );

        ProjectMember::get()->filter([
            'ProjectID' => $this->project->ID,
            'MemberID' => $this->projectUser->ID,
        ])->first()->delete();

        $this->assertSame(
            [],
            TicketNotificationPolicy::eligibleRecipients($this->ticket, [$this->projectUser])
        );
    }

    public function testLinkAndLinkNotificationsRequireAccessToBothTickets(): void
    {
        $destination = Project::create([
            'Name' => 'Private destination',
            'Key' => 'X' . strtoupper(bin2hex(random_bytes(4))),
            'Description' => 'Project unavailable to the ticket user.',
        ]);
        $destination->write();
        $target = Ticket::create([
            'ProjectID' => $destination->ID,
            'Summary' => 'Private linked ticket',
            'Status' => TicketStatus::OPEN,
            'AuthorID' => $this->admin->ID,
        ]);
        $target->write();

        $link = TicketLink::create([
            'SourceTicketID' => $this->ticket->ID,
            'TargetTicketID' => $target->ID,
        ]);

        $this->assertFalse($link->canView($this->projectUser));
        $this->assertTrue($link->canView($this->admin));
        $this->assertNull(TicketAccessPolicy::accessibleTickets($this->projectUser)->byID($target->ID));
        $this->assertSame(
            [],
            TicketNotificationPolicy::eligibleRecipients($this->ticket, [$this->projectUser], null, $target)
        );
        $this->assertSame(
            [$this->admin],
            TicketNotificationPolicy::eligibleRecipients($this->ticket, [$this->admin], null, $target)
        );
    }

    public function testTicketAttachmentVisibilityUsesItsOwningTickets(): void
    {
        $file = File::create([
            'Name' => 'policy-test.txt',
            'Filename' => 'assets/policy-test.txt',
        ]);
        $file->write();
        $this->ticket->Attachments()->add($file);
        $file = File::get()->byID($file->ID);

        $this->assertTrue((bool) $file->TicketProtected);
        $owners = Ticket::get()->filter('Attachments.ID', $file->ID);
        $this->assertSame(1, $owners->count());
        $this->assertTrue(TicketAccessPolicy::canAccessTicket($this->ticket, $this->projectUser));
        $this->assertTrue(TicketAccessPolicy::canAccessTicket($owners->first(), $this->projectUser));
        $this->assertTrue($file->canView($this->projectUser));
        $this->assertFalse($file->canView($this->nonMember));
        $this->assertTrue($file->canView($this->admin));
    }

    public function testNewTicketAttachmentsAreProtectedWhenTheTicketIsSaved(): void
    {
        $file = File::create([
            'Name' => 'new-ticket-policy-test.txt',
            'Filename' => 'assets/new-ticket-policy-test.txt',
        ]);
        $file->write();

        $ticket = Ticket::create([
            'ProjectID' => $this->project->ID,
            'Summary' => 'New ticket attachment test',
            'AuthorID' => $this->admin->ID,
        ]);
        $ticket->Attachments()->add($file);
        $ticket->write();

        $protectedFile = File::get()->byID($file->ID);
        $this->assertTrue((bool) $protectedFile->TicketProtected);
        $this->assertTrue($protectedFile->canView($this->projectUser));
        $this->assertFalse($protectedFile->canView($this->nonMember));
    }

    public function testEndingAndReenteringReminderReasonStartsNewEpisode(): void
    {
        $states = new TicketReminderStateService();
        $firstEpisode = $states->activeEpisode($this->ticket, TicketReminderReason::OVERDUE);
        $this->assertNotNull($firstEpisode);

        $this->ticket->Status = TicketStatus::CLOSED;
        $this->ticket->write();
        $this->assertNull($states->activeEpisode($this->ticket, TicketReminderReason::OVERDUE));

        $this->ticket->Status = TicketStatus::OPEN;
        $this->ticket->write();
        $secondEpisode = $states->activeEpisode($this->ticket, TicketReminderReason::OVERDUE);

        $this->assertNotNull($secondEpisode);
        $this->assertNotSame($firstEpisode, $secondEpisode);
        $this->assertSame(
            1,
            TicketReminderState::get()->filter([
                'TicketID' => $this->ticket->ID,
                'Reason' => TicketReminderReason::OVERDUE,
            ])->count()
        );
    }

    public function testReminderDeliveryClaimHonorsCooldownAndRetriesKnownFailure(): void
    {
        $repository = new TicketReminderDeliveryRepository();
        $now = new DateTimeImmutable();
        $claim = $repository->claim(
            $this->ticket,
            $this->projectUser,
            TicketReminderReason::OVERDUE,
            'test-episode',
            $now,
            24,
            15
        );
        $this->assertNotNull($claim);
        $this->assertNull($repository->claim(
            $this->ticket,
            $this->projectUser,
            TicketReminderReason::OVERDUE,
            'test-episode',
            $now,
            24,
            15
        ));

        $this->assertTrue($repository->finish($claim, TicketReminderOutcome::SENT, '', $now, 24));
        $this->assertNull($repository->claim(
            $this->ticket,
            $this->projectUser,
            TicketReminderReason::OVERDUE,
            'test-episode',
            $now->modify('+23 hours'),
            24,
            15
        ));

        $retry = $repository->claim(
            $this->ticket,
            $this->projectUser,
            TicketReminderReason::OVERDUE,
            'test-episode',
            $now->modify('+24 hours'),
            24,
            15
        );
        $this->assertNotNull($retry);
        $uncertainAt = $now->modify('+24 hours');
        $this->assertTrue($repository->finish(
            $retry,
            TicketReminderOutcome::UNKNOWN,
            'uncertain handoff',
            $uncertainAt,
            24
        ));
        $this->assertNull($repository->claim(
            $this->ticket,
            $this->projectUser,
            TicketReminderReason::OVERDUE,
            'test-episode',
            $now->modify('+47 hours'),
            24,
            15
        ));

        $afterUncertainCooldown = $repository->claim(
            $this->ticket,
            $this->projectUser,
            TicketReminderReason::OVERDUE,
            'test-episode',
            $now->modify('+48 hours'),
            24,
            15
        );
        $this->assertNotNull($afterUncertainCooldown);
        $this->assertTrue($repository->finish(
            $afterUncertainCooldown,
            TicketReminderOutcome::FAILED,
            'known pretransport failure',
            $now->modify('+48 hours'),
            24
        ));
        $this->assertNotNull($repository->claim(
            $this->ticket,
            $this->projectUser,
            TicketReminderReason::OVERDUE,
            'test-episode',
            $now->modify('+49 hours'),
            24,
            15
        ));
    }

    public function testWorklogDigestClaimFailsSafelyWithoutProviderAndPreservesTicketLastEdited(): void
    {
        $config = TicketSystemConfig::currentRecord();
        $previousProvider = $config->NotificationService;
        $config->NotificationService = '';
        $config->write();

        $this->ticket->Status = TicketStatus::IN_PROGRESS;
        $this->ticket->DueDate = null;
        $this->ticket->AssigneeID = $this->projectUser->ID;
        $this->ticket->write();
        $lastEdited = $this->ticket->LastEdited;
        try {
            $output = new BufferedOutput();
            $successful = (new TicketReminderService())->run(new ArrayInput([]), $output);

            $this->assertFalse($successful, $output->fetch());
            $delivery = TicketReminderDelivery::get()->filter([
                'TicketID' => $this->ticket->ID,
                'MemberID' => $this->projectUser->ID,
                'Reason' => TicketReminderReason::WORKLOG,
            ])->first();
            $this->assertNotNull($delivery);
            $this->assertSame(TicketReminderStatus::FAILED, $delivery->Status);
            $this->assertSame($lastEdited, $this->ticket->LastEdited);
        } finally {
            $config->NotificationService = $previousProvider;
            $config->write();
        }
    }

    private function createMember(string $email, Group $group): Member
    {
        $member = Member::create([
            'FirstName' => 'Ticket',
            'Surname' => 'Test',
            'Email' => $email,
        ]);
        $member->write();
        $member->Groups()->add($group);
        return $member;
    }
}
