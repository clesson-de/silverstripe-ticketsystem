<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Tests\Models;

use Clesson\TicketSystem\Constant\TicketReminderReason;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use Clesson\TicketSystem\Service\TicketReminderStateService;
use DateTimeImmutable;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;

/**
 * Verifies that the configuration record can be created and changed while tickets exist.
 *
 * @package Clesson\TicketSystem
 * @subpackage Tests
 */
class TicketSystemConfigTest extends SapphireTest
{
    protected $usesDatabase = true;

    /** Creates an open ticket that nobody has changed for the given number of days. */
    private function createInactiveTicket(int $days): Ticket
    {
        $this->logInWithPermission('ADMIN');
        $project = Project::create(['Key' => 'CFG', 'Name' => 'Configuration', 'Description' => 'Test']);
        $project->write();
        $ticket = Ticket::create([
            'ProjectID' => $project->ID,
            'Summary' => 'Inactive ticket',
            'Status' => TicketStatus::OPEN,
        ]);
        $ticket->write();
        DB::prepared_query(
            sprintf('UPDATE "%s" SET "LastEdited" = ? WHERE "ID" = ?', DataObject::getSchema()->tableName(Ticket::class)),
            [(new DateTimeImmutable("-$days days"))->format('Y-m-d H:i:s'), $ticket->ID]
        );
        $ticket->flushCache();
        return Ticket::get()->byID($ticket->ID);
    }

    /** A missing record is created exactly once, although its tickets read it while it is written. */
    public function testMissingRecordIsCreatedOnceForExistingTickets(): void
    {
        TicketSystemConfig::currentRecord();
        $ticket = $this->createInactiveTicket(20);
        TicketSystemConfig::get()->removeAll();
        self::assertCount(0, TicketSystemConfig::get());

        $config = TicketSystemConfig::currentRecord();

        self::assertCount(1, TicketSystemConfig::get());
        self::assertSame($config->ID, TicketSystemConfig::currentRecord()->ID);
        self::assertNotNull((new TicketReminderStateService())->activeEpisode($ticket, TicketReminderReason::INACTIVE));
    }

    /** Tickets are compared with the new threshold, not with the one read before. */
    public function testChangedThresholdAppliesToExistingTickets(): void
    {
        $config = TicketSystemConfig::currentRecord();
        $ticket = $this->createInactiveTicket(7);
        self::assertSame(14, (int) TicketSystemConfig::currentRecord()->InactiveThresholdDays);

        $edited = TicketSystemConfig::get()->byID($config->ID);
        $edited->InactiveThresholdDays = 5;
        $edited->write();

        self::assertNotNull((new TicketReminderStateService())->activeEpisode($ticket, TicketReminderReason::INACTIVE));
    }
}
