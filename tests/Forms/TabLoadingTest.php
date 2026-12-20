<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Tests\Forms;

use Clesson\Silverstripe\Forms\GridField\GridFieldTabLoader;
use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\CompositeField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\TabSet;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Security;

/**
 * Verifies that lists in hidden tabs load their rows only when the tab is opened.
 *
 * @package Clesson\TicketSystem
 * @subpackage Tests
 */
class TabLoadingTest extends SapphireTest
{
    protected $usesDatabase = true;

    /** Returns the lists of a form with the information whether their tab is visible at first. */
    private function lists(FieldList $fields, bool $visible = true): array
    {
        $lists = [];
        foreach ($fields as $position => $field) {
            if ($field instanceof GridField) {
                $lists[$field->getName()] = [$field, $visible];
            } elseif ($field instanceof CompositeField) {
                // The CMS opens the first tab of every TabSet, even if the TabSet itself is hidden.
                $inTabSet = $fields->getContainerField() instanceof TabSet;
                $lists += $this->lists($field->FieldList(), $inTabSet ? $position === 0 : $visible);
            }
        }
        return $lists;
    }

    /** Only lists that are hidden at first are loaded later. */
    private function assertLoading(DataObject $record, array $hidden, array $visible = []): void
    {
        $lists = $this->lists($record->getCMSFields());
        foreach ([[$hidden, false], [$visible, true]] as [$names, $isVisible]) {
            foreach ($names as $name) {
                self::assertArrayHasKey($name, $lists, $record::class);
                self::assertSame($isVisible, $lists[$name][1], "$name: position of the tab");
                $loader = $lists[$name][0]->getConfig()->getComponentByType(GridFieldTabLoader::class);
                self::assertSame($isVisible, $loader === null, $name);
            }
        }
    }

    /** The administration, a project, a ticket and a member follow the rule. */
    public function testHiddenListsAreLoadedLater(): void
    {
        $this->logInWithPermission('ADMIN');
        $config = TicketSystemConfig::currentRecord();
        $project = Project::create(['Key' => 'TL', 'Name' => 'Tab loading', 'Description' => 'Test']);
        $project->write();
        $ticket = Ticket::create(['ProjectID' => $project->ID, 'Summary' => 'Summary', 'Description' => 'Text']);
        $ticket->write();
        $this->assertLoading(
            $config,
            ['AllTickets', 'ArchivedTickets', 'Activities'],
            ['Projects']
        );
        $this->assertLoading($project, ['Members']);
        $this->assertLoading($ticket, ['Comments', 'Links', 'WorkLogs', 'LogEntries']);
        $this->assertLoading(Security::getCurrentUser(), ['TicketSystem_ProjectMemberships']);
    }
}
