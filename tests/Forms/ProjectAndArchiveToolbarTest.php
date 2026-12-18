<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Tests\Forms;

use Clesson\Silverstripe\Forms\GridField\GridFieldSearch;
use Clesson\Silverstripe\Forms\GridField\GridFieldToolbar;
use Clesson\TicketSystem\Form\GridFieldConfig_ArchivedTickets;
use Clesson\TicketSystem\Form\GridFieldConfig_ProjectsInConfig;
use Clesson\TicketSystem\Form\GridField\GridFieldRestoreAction;
use Clesson\TicketSystem\Form\GridField\GridFieldFilter_ProjectAuthor;
use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use DOMDocument;
use DOMXPath;
use SilverStripe\Control\Controller;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldDeleteAction;
use SilverStripe\Security\Member;

/**
 * Verifies project and archive toolbars with their existing list scopes and actions.
 *
 * @package Clesson\TicketSystem
 * @subpackage Tests
 */
class ProjectAndArchiveToolbarTest extends SapphireTest
{
    protected $usesDatabase = true;

    /** Author filtering composes with search, resets paging and retains the supplied project scope. */
    public function testProjectAuthorFilter(): void
    {
        $this->logInWithPermission('ADMIN');
        $author = Member::create(['FirstName' => 'AuthorToken']);
        $author->write();
        $other = Member::create(['FirstName' => 'OtherToken']);
        $other->write();
        $unused = Member::create(['FirstName' => 'UnusedToken']);
        $unused->write();
        $first = Project::create(['Key' => 'AUT', 'Name' => 'Needle', 'Description' => 'Test', 'AuthorID' => $author->ID]);
        $first->write();
        $second = Project::create(['Key' => 'OTH', 'Name' => 'Needle other', 'Description' => 'Test', 'AuthorID' => $other->ID]);
        $second->write();
        $config = GridFieldConfig_ProjectsInConfig::create();
        $grid = GridField::create('Projects', '', Project::get(), $config);
        $form = Form::create(Controller::curr(), 'AuthorToolbar', FieldList::create($grid), FieldList::create());
        $form->setFormAction('/test');
        $filter = $config->getComponentByType(GridFieldFilter_ProjectAuthor::class);
        $document = new DOMDocument();
        $document->loadHTML((string) $grid->FieldHolder(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        self::assertCount(1, $xpath->query(
            '//*[contains(@class, "gridfield-pro-toolbar__group--left")]//select[@name="Projects[ProjectAuthor]"]'
        ));
        self::assertCount(3, $xpath->query('//select[@name="Projects[ProjectAuthor]"]/option'));
        self::assertStringNotContainsString('UnusedToken', implode('', $filter->getHTMLFragments($grid)));
        $search = $config->getComponentByType(GridFieldSearch::class);
        $search->handleAction($grid, GridFieldSearch::ACTION, [], ['Projects' => [GridFieldSearch::QUERY => 'needle']]);
        foreach ([(string) $author->ID, (string) $other->ID, ''] as $value) {
            $grid->State->GridFieldPaginator->currentPage = 3;
            $filter->handleAction($grid, GridFieldFilter_ProjectAuthor::ACTION, [], [
                'Projects' => [GridFieldFilter_ProjectAuthor::INPUT => $value],
            ]);
            $expected = $value === '' ? [$first->ID, $second->ID] : [$value === (string) $author->ID ? $first->ID : $second->ID];
            self::assertEqualsCanonicalizing($expected, $grid->getManipulatedList()->columnUnique('ID'));
            self::assertSame(1, $grid->State->GridFieldPaginator->currentPage);
            self::assertSame('needle', $search->getQuery($grid));
        }
        $filter->handleAction($grid, GridFieldFilter_ProjectAuthor::ACTION, [], [
            'Projects' => [GridFieldFilter_ProjectAuthor::INPUT => (string) $author->ID],
        ]);
        self::assertSame(0, $filter->getManipulatedData($grid, Project::get()->filter('ID', $second->ID))->count());
        $search->handleAction($grid, GridFieldSearch::ACTION, [], ['Projects' => [GridFieldSearch::QUERY => '']]);
        self::assertSame([$first->ID], $grid->getManipulatedList()->columnUnique('ID'));
    }

    /** Without any project the toolbar still renders and offers only the neutral author option. */
    public function testProjectAuthorFilterWithoutProjects(): void
    {
        $this->logInWithPermission('ADMIN');
        self::assertSame(0, Project::get()->count());
        $grid = GridField::create('Projects', '', Project::get(), GridFieldConfig_ProjectsInConfig::create());
        $form = Form::create(Controller::curr(), 'EmptyAuthorToolbar', FieldList::create($grid), FieldList::create());
        $form->setFormAction('/test');
        $document = new DOMDocument();
        $document->loadHTML((string) $grid->FieldHolder(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        self::assertCount(1, $xpath->query('//select[@name="Projects[ProjectAuthor]"]/option'));
    }

    /** Both searches precede paging and retain creation/restoration behavior. */
    public function testToolbarSearch(): void
    {
        $this->logInWithPermission('ADMIN');
        $settings = TicketSystemConfig::currentRecord();
        $settings->NotificationService = '';
        $settings->write();
        $project = Project::create(['Key' => 'PT', 'Name' => 'ProjectToken', 'Description' => 'DescriptionToken']);
        $project->write();
        $ticket = Ticket::create([
            'ProjectID' => $project->ID, 'Summary' => 'SummaryToken', 'Description' => 'ArchivedDescriptionToken',
            'ArchivedAt' => '2026-11-05 12:00:00',
        ]);
        $ticket->write();
        foreach ([
            Project::class => [$project, GridFieldConfig_ProjectsInConfig::create(), ['pt', 'projecttoken', 'descriptiontoken']],
            Ticket::class => [$ticket, GridFieldConfig_ArchivedTickets::create(), [strtolower($ticket->TicketNumber), 'summarytoken', 'archiveddescriptiontoken']],
        ] as $model => [$record, $config, $terms]) {
            $list = $model::get()->filter('ID', $record->ID);
            if ($model === Ticket::class) {
                $list = $list->exclude('ArchivedAt', null);
                self::assertNotNull($config->getComponentByType(GridFieldRestoreAction::class));
            }
            self::assertNotNull($config->getComponentByType(GridFieldDeleteAction::class));
            self::assertNotNull($config->getComponentByType(GridFieldToolbar::class));
            $grid = GridField::create('Records', '', $list, $config);
            $form = Form::create(Controller::curr(), 'ToolbarTest', FieldList::create($grid), FieldList::create());
            $form->setFormAction('/test');
            $document = new DOMDocument();
            $document->loadHTML((string) $grid->FieldHolder(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            self::assertCount(1, $xpath->query(
                '//*[contains(@class, "gridfield-pro-toolbar__group--left")]//input[contains(@class, "gridfield-search__input")]'
            ));
            self::assertCount($model === Project::class ? 1 : 0, $xpath->query(
                '//*[contains(@class, "gridfield-pro-toolbar__group--right")]//a[contains(@href, "/item/new")]'
            ));
            $search = $config->getComponentByType(GridFieldSearch::class);
            foreach ([...$terms, 'missing', ''] as $term) {
                $grid->State->GridFieldPaginator->currentPage = 3;
                $search->handleAction($grid, GridFieldSearch::ACTION, [], ['Records' => [GridFieldSearch::QUERY => $term]]);
                self::assertSame($term === 'missing' ? [] : [$record->ID], $grid->getManipulatedList()->columnUnique('ID'));
                self::assertSame(1, $grid->State->GridFieldPaginator->currentPage);
                self::assertSame([], $search->getManipulatedData($grid, $list->exclude('ID', $record->ID))->columnUnique('ID'));
            }
        }
    }
}
