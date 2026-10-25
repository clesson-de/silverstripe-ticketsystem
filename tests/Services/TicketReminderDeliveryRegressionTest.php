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
use Clesson\TicketSystem\Model\TicketReminderDelivery;
use Clesson\TicketSystem\Model\TicketReminderState;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use Clesson\TicketSystem\Service\TicketReminderDeliveryRepository;
use Clesson\TicketSystem\Service\TicketReminderService;
use DateTimeImmutable;
use ReflectionMethod;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\Connect\MySQLDatabase;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Covers retry persistence, competing claims, digest leases, and deletion cleanup.
 *
 * @package Clesson\TicketSystem
 * @subpackage Tests
 */
class TicketReminderDeliveryRegressionTest extends SapphireTest
{
    protected $usesDatabase = true;

    private Member $admin;
    private Project $project;
    private Group $group;

    /**
     * Creates isolated authorized records with notification delivery disabled.
     */
    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/TicketReminderRegressionTransport.php';
        $config = TicketSystemConfig::currentRecord();
        $config->NotificationService = '';
        $config->write();
        $this->createAdministrator();
        $this->project = Project::create([
            'Name' => 'Reminder regression project',
            'Key' => 'R' . strtoupper(bin2hex(random_bytes(4))),
            'Description' => 'Isolated reminder delivery tests.',
        ]);
        $this->project->write();
    }

    /**
     * Removes test transport registration and the current authenticated user.
     */
    protected function tearDown(): void
    {
        Injector::inst()->unregisterNamedObject(TicketReminderRegressionTransport::class);
        Security::setCurrentUser(null);
        parent::tearDown();
    }

    /**
     * Grants ticket administration without relying on application fixtures.
     */
    private function createAdministrator(): void
    {
        $this->group = Group::create(['Title' => 'Reminder regression administrators']);
        $this->group->write();
        Permission::grant((int) $this->group->ID, 'TICKET_ADMIN');
        $this->admin = $this->createMember();
        Permission::reset();
        Security::setCurrentUser($this->admin);
    }

    /**
     * Creates a distinct permitted recipient.
     */
    private function createMember(): Member
    {
        $member = Member::create([
            'FirstName' => 'Reminder',
            'Email' => 'reminder-' . bin2hex(random_bytes(6)) . '@example.test',
        ]);
        $member->write();
        $member->Groups()->add($this->group);
        Permission::reset();
        return $member;
    }

    /**
     * Creates an assigned worklog candidate with no other active reminder reasons.
     */
    private function createTicket(Member $assignee): Ticket
    {
        $membership = ProjectMember::get()->filter([
            'ProjectID' => $this->project->ID,
            'MemberID' => $assignee->ID,
        ])->first();
        if (!$membership) {
            ProjectMember::create([
                'ProjectID' => $this->project->ID,
                'MemberID' => $assignee->ID,
                'NotifyOnWorklogReminder' => true,
            ])->write();
        }
        return $this->writeTicket($assignee);
    }

    /**
     * Persists a ticket while the setup transport is disabled.
     */
    private function writeTicket(Member $assignee): Ticket
    {
        $ticket = Ticket::create([
            'ProjectID' => $this->project->ID,
            'Summary' => 'Worklog regression ' . bin2hex(random_bytes(4)),
            'Status' => TicketStatus::IN_PROGRESS,
            'AuthorID' => $this->admin->ID,
            'AssigneeID' => $assignee->ID,
            'StartDate' => (new DateTimeImmutable('+1 day'))->format('Y-m-d'),
            'DueDate' => (new DateTimeImmutable('+2 days'))->format('Y-m-d'),
        ]);
        $ticket->write();
        return $ticket;
    }

    /**
     * Failed handoffs clear a previous cooldown with an actual SQL NULL.
     */
    public function testFailedDeliveryCanBeRetriedImmediately(): void
    {
        $this->assertFailureCanBeRetried();
    }

    /**
     * Verifies raw persistence and token rotation after a previously sent attempt.
     */
    private function assertFailureCanBeRetried(): void
    {
        $ticket = $this->createTicket($this->admin);
        $repository = new TicketReminderDeliveryRepository();
        $now = new DateTimeImmutable('2026-10-01 12:00:00');
        $claim = $this->claim($repository, $ticket, $now);
        $this->assertNotNull($claim);
        $this->assertTrue($repository->finish($claim, TicketReminderOutcome::SENT, '', $now, 24));
        $later = $now->modify('+25 hours');
        $retry = $this->claim($repository, $ticket, $later);
        $this->assertNotNull($retry);
        $this->assertTrue($repository->finish($retry, TicketReminderOutcome::FAILED, 'Safe failure', $later, 24));
        $this->assertFailedRowIsNull($retry['id']);
        $next = $this->claim($repository, $ticket, $later);
        $this->assertNotNull($next);
        $this->assertNotSame($retry['token'], $next['token']);
        $this->assertFalse($repository->finish($retry, TicketReminderOutcome::SENT, '', $later, 24));
        $this->assertSame(3, (int) TicketReminderDelivery::get()->byID($next['id'])->AttemptCount);
    }

    /**
     * Runs the retry regression with MySQL/MariaDB rejecting empty datetime strings.
     */
    public function testFailedRetryWithStrictSqlMode(): void
    {
        if (!DB::get_conn() instanceof MySQLDatabase) {
            $this->markTestSkipped('Strict SQL mode is specific to MySQL/MariaDB.');
        }
        $previous = (string) DB::query('SELECT @@SESSION.sql_mode')->value();
        $modes = array_filter(explode(',', $previous));
        $modes = array_unique([...$modes, 'STRICT_ALL_TABLES', 'NO_ZERO_DATE', 'NO_ZERO_IN_DATE']);
        try {
            DB::prepared_query('SET SESSION sql_mode = ?', [implode(',', $modes)]);
            $this->assertStringContainsString('STRICT_ALL_TABLES', (string) DB::query('SELECT @@SESSION.sql_mode')->value());
            $this->assertFailureCanBeRetried();
        } finally {
            DB::prepared_query('SET SESSION sql_mode = ?', [$previous]);
        }
    }

    /**
     * Reads raw SQL, avoiding ORM datetime normalization hiding an invalid value.
     */
    private function assertFailedRowIsNull(int $id): void
    {
        $connection = DB::get_conn();
        $table = $connection->escapeIdentifier(DataObject::getSchema()->tableName(TicketReminderDelivery::class));
        $row = DB::prepared_query(
            'SELECT * FROM ' . $table . ' WHERE ' . $connection->escapeIdentifier('ID') . ' = ?',
            [$id]
        )->record();
        $this->assertSame(TicketReminderStatus::FAILED, $row['Status']);
        $this->assertNull($row['NextEligibleAt']);
    }

    /**
     * Acquires the same explicit tuple through independent repository instances.
     *
     * @return array{id: int, token: string}|null
     */
    private function claim(
        TicketReminderDeliveryRepository $repository,
        Ticket $ticket,
        DateTimeImmutable $now
    ): ?array {
        return $repository->claim(
            $ticket,
            $this->admin,
            TicketReminderReason::WORKLOG,
            'regression-episode',
            $now,
            24,
            15
        );
    }

    /**
     * Forces two contenders to use the same stale FAILED snapshot.
     *
     * This deterministic interleaving covers the conditional UPDATE losing race,
     * rather than depending on scheduler timing or sharing the test DB with forks.
     */
    public function testOnlyOneContenderCanReclaimAStaleFailedSnapshot(): void
    {
        $ticket = $this->createTicket($this->admin);
        $first = new TicketReminderDeliveryRepository();
        $second = new TicketReminderDeliveryRepository();
        $now = new DateTimeImmutable();
        $claim = $this->claim($first, $ticket, $now);
        $this->assertNotNull($claim);
        $this->assertNull($this->claim($second, $ticket, $now));
        $this->assertTrue($first->finish($claim, TicketReminderOutcome::FAILED, '', $now, 24));
        $snapshot = TicketReminderDelivery::get()->setUseCache(false)->byID($claim['id']);
        $reclaim = new ReflectionMethod(TicketReminderDeliveryRepository::class, 'reclaim');
        $winner = $reclaim->invoke($first, $snapshot, $now);
        $this->assertNotNull($winner);
        $this->assertNull($reclaim->invoke($second, $snapshot, $now));
        $this->assertFalse($first->finish($claim, TicketReminderOutcome::SENT, '', $now, 24));
        $this->assertTrue($first->finish($winner, TicketReminderOutcome::SENT, '', $now, 24));
        $this->assertSame(2, (int) TicketReminderDelivery::get()->byID($claim['id'])->AttemptCount);
    }

    /**
     * A provider sees only the current group's reservations, never future leases.
     */
    public function testWorklogGroupsAreReservedImmediatelyBeforeTheirOwnDispatch(): void
    {
        $other = $this->createMember();
        $tickets = [
            $this->createTicket($this->admin),
            $this->createTicket($this->admin),
            $this->createTicket($other),
        ];
        $transport = $this->installTransport();
        $seen = [];
        $transport->onSend = function (Member $member, string $body) use (&$seen, $tickets): void {
            $this->assertDigestReservations($member, $body, $tickets, $seen);
            $seen[] = (int) $member->ID;
        };
        $this->runReminders();
        $this->assertCount(2, $seen);
        $this->assertNotSame($seen[0], $seen[1]);
        $this->assertSame(3, TicketReminderDelivery::get()->filter('Status', TicketReminderStatus::SENT)->count());
        $this->assertSame(0, TicketReminderDelivery::get()->filter('Status', TicketReminderStatus::UNKNOWN)->count());
    }

    /**
     * Checks complete aggregation and proves no later group's lease has started.
     *
     * @param array<Ticket> $tickets
     * @param list<int> $seen
     */
    private function assertDigestReservations(Member $member, string $body, array $tickets, array $seen): void
    {
        $deliveries = TicketReminderDelivery::get()->setUseCache(false);
        $reserved = $deliveries->filter('Status', TicketReminderStatus::RESERVED);
        $this->assertSame(
            [(int) $member->ID],
            array_values(array_unique(array_map('intval', $reserved->column('MemberID'))))
        );
        $this->assertSame(
            0,
            $deliveries->exclude('MemberID', $member->ID)->exclude('Status', TicketReminderStatus::SENT)->count()
        );
        $this->assertSame(0, $deliveries->exclude('MemberID', [...$seen, (int) $member->ID])->count());
        $this->assertDigestContainsOnlyOwnTickets($member, $body, $tickets, $reserved->count());
    }

    /**
     * Verifies that every ticket for this assignee participates in one digest.
     *
     * @param array<Ticket> $tickets
     */
    private function assertDigestContainsOnlyOwnTickets(Member $member, string $body, array $tickets, int $count): void
    {
        $expected = 0;
        foreach ($tickets as $ticket) {
            if ((int) $ticket->AssigneeID === (int) $member->ID) {
                $expected++;
                $this->assertStringContainsString($ticket->Summary, $body);
                continue;
            }
            $this->assertStringNotContainsString($ticket->Summary, $body);
        }
        $this->assertSame($expected, $count);
    }

    /**
     * Installs an in-memory transport; no actual mail provider is invoked.
     */
    private function installTransport(): TicketReminderRegressionTransport
    {
        $transport = new TicketReminderRegressionTransport();
        Injector::inst()->registerService($transport, TicketReminderRegressionTransport::class);
        $config = TicketSystemConfig::currentRecord();
        $config->NotificationService = TicketReminderRegressionTransport::class;
        $config->write();
        return $transport;
    }

    /**
     * Executes the public orchestration entrypoint, not private grouping methods.
     */
    private function runReminders(): void
    {
        $output = new BufferedOutput();
        $success = (new TicketReminderService())->run(new ArrayInput([]), $output);
        $this->assertTrue($success, $output->fetch());
    }

    /**
     * A known pre-transport failure remains retryable by the next public task run.
     */
    public function testWorklogFailureRetriesOnTheNextRunWithoutWaitingForCooldown(): void
    {
        $ticket = $this->createTicket($this->admin);
        $lastEdited = $ticket->LastEdited;
        $output = new BufferedOutput();
        $this->assertFalse((new TicketReminderService())->run(new ArrayInput([]), $output));
        $failed = TicketReminderDelivery::get()->filter('TicketID', $ticket->ID)->first();
        $this->assertNotNull($failed);
        $this->assertFailedRowIsNull((int) $failed->ID);
        $this->installTransport();
        $this->runReminders();
        $retried = TicketReminderDelivery::get()->setUseCache(false)->byID($failed->ID);
        $this->assertSame(TicketReminderStatus::SENT, $retried->Status);
        $this->assertSame(2, (int) $retried->AttemptCount);
        $this->assertSame(1, TicketReminderDelivery::get()->filter('TicketID', $ticket->ID)->count());
        $this->assertSame($lastEdited, Ticket::get()->byID($ticket->ID)->LastEdited);
    }

    /**
     * Archive and restore retain history; permanent deletion removes only its rows.
     */
    public function testPermanentDeletionRemovesAllReminderHistoryOnlyForDeletedTicket(): void
    {
        $ticket = $this->createTicket($this->admin);
        $other = $this->createTicket($this->admin);
        $this->createDeliveryHistory($ticket);
        $this->createDeliveryHistory($other);
        $states = TicketReminderState::get()->filter('TicketID', $ticket->ID)->count();
        $this->assertGreaterThan(0, $states);
        $ticket->archive();
        $this->assertHistoryCounts($ticket, $states, 2);
        $ticket->restore();
        $this->assertHistoryCounts($ticket, $states, 2);
        $deletedID = (int) $ticket->ID;
        $otherStates = TicketReminderState::get()->filter('TicketID', $other->ID)->count();
        $ticket->delete();
        $this->assertNull(Ticket::get()->byID($deletedID));
        $this->assertSame(0, TicketReminderState::get()->filter('TicketID', $deletedID)->count());
        $this->assertSame(0, TicketReminderDelivery::get()->filter('TicketID', $deletedID)->count());
        $this->assertHistoryCounts($other, $otherStates, 2);
    }

    /**
     * Creates historical rows in separate episodes with different outcomes.
     */
    private function createDeliveryHistory(Ticket $ticket): void
    {
        foreach ([TicketReminderStatus::SENT, TicketReminderStatus::FAILED] as $status) {
            TicketReminderDelivery::create([
                'TicketID' => $ticket->ID,
                'MemberID' => $this->admin->ID,
                'Reason' => TicketReminderReason::WORKLOG,
                'Episode' => bin2hex(random_bytes(16)),
                'ClaimToken' => bin2hex(random_bytes(32)),
                'Status' => $status,
                'AttemptCount' => 1,
            ])->write();
        }
    }

    /**
     * Compares technical row counts without relying on relation caches.
     */
    private function assertHistoryCounts(Ticket $ticket, int $states, int $deliveries): void
    {
        $this->assertSame($states, TicketReminderState::get()->filter('TicketID', $ticket->ID)->count());
        $this->assertSame($deliveries, TicketReminderDelivery::get()->filter('TicketID', $ticket->ID)->count());
    }
}
