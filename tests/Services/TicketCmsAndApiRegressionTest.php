<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Tests\Services;

use Clesson\TicketSystem\Constant\TicketLinkType;
use Clesson\TicketSystem\Constant\TicketPermission;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Controller\TicketboardApiController;
use Clesson\TicketSystem\Controller\TicketSystemApiController;
use Clesson\TicketSystem\Model\Activity;
use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketComment;
use Clesson\TicketSystem\Model\TicketLink;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use Clesson\TicketSystem\Model\WorkLog;
use Clesson\TicketSystem\Service\NotificationFacade;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\HTTPResponse_Exception;
use SilverStripe\Control\Session;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldAddNewButton;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordEditor;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\Forms\GridField\GridFieldDetailForm_ItemRequest;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;

/**
 * Exercises CMS relation creation, write-time notification access and HTTP authorization.
 *
 * @package Clesson\TicketSystem
 * @subpackage Tests
 */
class TicketCmsAndApiRegressionTest extends SapphireTest
{
    // SapphireTest in the installed framework declares this as an instance property.
    protected $usesDatabase = true;

    private Member $admin;
    private Member $user;
    private Member $outsider;
    private Project $project;
    private Project $otherProject;
    private Ticket $ticket;
    private Ticket $otherTicket;
    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logInWithPermission('ADMIN');
        $this->admin = Security::getCurrentUser();

        // Create configuration before any ticket write, including notification side effects.
        $config = TicketSystemConfig::currentRecord();
        $config->NotificationService = '';
        $config->write();

        $group = Group::create(['Title' => 'CMS regression users']);
        $group->write();
        Permission::grant((int) $group->ID, TicketPermission::USER);
        $this->user = $this->member('cms-user@example.test', $group);
        $this->outsider = $this->member('cms-outsider@example.test', $group);
        Permission::reset();

        $this->project = $this->project('CMS source', 'CMS');
        $this->otherProject = $this->project('CMS destination', 'DST');
        $this->membership($this->project, $this->user);
        $this->membership($this->otherProject, $this->outsider);
        $this->ticket = $this->ticket($this->project, 'Search needle visible');
        $this->otherTicket = $this->ticket($this->otherProject, 'Search needle hidden');
        $this->activity = Activity::create(['Name' => 'CMS regression activity']);
        $this->activity->write();
        Security::setCurrentUser($this->user);
    }

    protected function tearDown(): void
    {
        Injector::inst()->unregisterNamedObject(NotificationFacade::class);
        Security::setCurrentUser(null);
        parent::tearDown();
    }

    public function testSourceEditAuthorizationIsSeparateFromCurrentProjectAccess(): void
    {
        $this->ticket->ProjectID = $this->otherProject->ID;
        $this->assertTrue($this->ticket->canEdit($this->user));
        $this->assertFalse($this->ticket->canEdit($this->outsider));
        $this->assertFalse(TicketAccessPolicy::canAccessTicket($this->ticket, $this->user));
        $this->assertTrue(TicketAccessPolicy::canAccessTicket($this->ticket, $this->outsider));
        $this->assertFalse($this->ticket->validate()->isValid());

        // Forging an accessible destination must not grant edit access to the source.
        $this->otherTicket->ProjectID = $this->project->ID;
        $this->assertFalse($this->otherTicket->canEdit($this->user));
        $this->assertFalse($this->otherTicket->validate()->isValid());
    }

    public function testAdminTransferFiltersNotificationsDuringActualWrite(): void
    {
        Security::setCurrentUser($this->admin);
        $this->ticket->AuthorID = $this->user->ID;
        $this->ticket->write();
        $config = TicketSystemConfig::currentRecord();
        $config->NotificationService = NotificationFacade::class;
        $config->write();

        $sent = [];
        $facade = $this->getMockBuilder(NotificationFacade::class)
            ->onlyMethods(['sendInfo', 'sendWarning'])
            ->getMock();
        $facade->expects($this->once())->method('sendInfo')->willReturnCallback(
            function (array $recipients, string $subject, string $body) use (&$sent): void {
                // Executed from Ticket::onAfterWrite while changed fields still exist.
                $this->assertTrue($this->ticket->isChanged('ProjectID'));
                $this->assertFalse(TicketAccessPolicy::canNotify($this->ticket, $this->user));
                $this->assertTrue(TicketAccessPolicy::canNotify($this->ticket, $this->outsider));
                foreach ($recipients as $recipient) {
                    $sent[] = (int) $recipient->ID;
                    $this->assertNotEmpty($subject);
                    $this->assertNotEmpty($body);
                }
            }
        );
        Injector::inst()->registerService($facade, NotificationFacade::class);

        $this->ticket->ProjectID = $this->otherProject->ID;
        $this->ticket->AssigneeID = $this->outsider->ID;
        $this->ticket->Status = TicketStatus::IN_PROGRESS;
        $this->ticket->write();

        $this->assertSame([(int) $this->outsider->ID], $sent);
        $this->assertSame((int) $this->otherProject->ID, (int) Ticket::get()->byID($this->ticket->ID)->ProjectID);
    }

    public function testActualGridFieldButtonsAndAddFormsAllowCommentsWorkLogsAndLinks(): void
    {
        $target = $this->ticket($this->project, 'Accessible link target');
        foreach (['Comments', 'WorkLogs', 'Links'] as $relation) {
            [$grid, $controller] = $this->grid($this->ticket, $relation);
            $button = $grid->getConfig()->getComponentByType(GridFieldAddNewButton::class);
            $this->assertNotEmpty($button->getHTMLFragments($grid), $relation);

            $record = Injector::inst()->create($grid->getModelClass());
            $component = $grid->getConfig()->getComponentByType(GridFieldDetailForm::class);
            $handler = new GridFieldDetailForm_ItemRequest($grid, $component, $record, $controller, 'DetailForm');
            $handler->setRequest($controller->getRequest());
            $form = $handler->ItemEditForm();
            $this->assertInstanceOf(Form::class, $form);
            $field = $form->Fields()->dataFieldByName(match ($relation) {
                'Comments' => 'Comment',
                'WorkLogs' => 'TimeSpent',
                'Links' => 'TargetTicketID',
            });
            $this->assertFalse($field->isReadonly(), $relation);

            $data = match ($relation) {
                'Comments' => ['Comment' => 'Created through real GridField'],
                'WorkLogs' => ['TimeSpent' => '30m', 'ActivityID' => $this->activity->ID],
                'Links' => ['TargetTicketID' => $target->ID, 'LinkType' => TicketLinkType::RELATES_TO],
            };
            $form->loadDataFrom($data);
            $handler->doSave($data, $form);
            $this->assertTrue($record->isInDB(), $relation);
            $this->assertTrue($this->ticket->$relation()->byID($record->ID) !== null, $relation);
        }
    }

    public function testNewProjectsAndTicketsCanBeCreatedInTheAdministration(): void
    {
        $ticket = ['Summary' => 'Created in the administration', 'ProjectID' => $this->project->ID];
        $project = ['Name' => 'New project', 'Key' => 'NEW', 'Description' => 'Created in the administration'];
        foreach ([[$this->admin, 'Projects', $project], [$this->admin, 'AllTickets', $ticket], [$this->user, 'AllTickets', $ticket]] as [$member, $name, $data]) {
            Security::setCurrentUser($member);
            [$handler, $record] = $this->newRecordHandler($name);
            $form = $handler->ItemEditForm();
            $this->assertInstanceOf(Form::class, $form, $name);
            $form->loadDataFrom($data);
            $handler->doSave($data, $form);
            $this->assertTrue($record->isInDB(), $name);
        }
    }

    public function testTicketUsersCannotOpenTheFormForANewProject(): void
    {
        [$handler] = $this->newRecordHandler('Projects');
        $this->expectException(HTTPResponse_Exception::class);
        $handler->ItemEditForm();
    }

    /** New records are allowed by canCreate(), nobody without ticket permission gets access through them. */
    public function testUnsavedRecordsFollowTheRightToCreate(): void
    {
        $stranger = Member::create(['Email' => 'cms-stranger@example.test']);
        $stranger->write();
        $this->assertFalse(Project::create()->canView($this->user));
        $this->assertFalse(Project::create()->canView($stranger));
        $this->assertFalse(Ticket::create()->canView($stranger));
        $this->assertFalse(Ticket::create()->canEdit($stranger));
    }

    public function testActualReplyGridFieldCreatesReplyOnItsParentsTicket(): void
    {
        $parent = TicketComment::create(['TicketID' => $this->ticket->ID, 'Comment' => 'Parent']);
        $parent->write();
        $grid = $parent->getCMSFields()->dataFieldByName('Replies');
        [$grid, $controller] = $this->grid($parent, 'Replies', $grid);
        $button = $grid->getConfig()->getComponentByType(GridFieldAddNewButton::class);
        $this->assertNotEmpty($button->getHTMLFragments($grid));

        $reply = TicketComment::create();
        $component = $grid->getConfig()->getComponentByType(GridFieldDetailForm::class);
        $handler = new GridFieldDetailForm_ItemRequest($grid, $component, $reply, $controller, 'DetailForm');
        $handler->setRequest($controller->getRequest());
        $form = $handler->ItemEditForm();
        $this->assertFalse($form->Fields()->dataFieldByName('Comment')->isReadonly());
        $form->loadDataFrom(['Comment' => 'Reply through real GridField']);
        $handler->doSave(['Comment' => 'Reply through real GridField'], $form);

        $saved = TicketComment::get()->byID($reply->ID);
        $this->assertSame((int) $this->ticket->ID, (int) $saved->TicketID);
        $this->assertSame((int) $parent->ID, (int) $saved->ParentCommentID);
    }

    public function testActualGridFieldButtonsAndFormsDenyUnauthorizedAndArchivedParents(): void
    {
        $this->ticket->ArchivedAt = '2026-01-01 12:00:00';
        Security::setCurrentUser($this->admin);
        $this->ticket->write();
        Security::setCurrentUser($this->user);

        foreach ([$this->ticket, $this->otherTicket] as $parent) {
            foreach (['Comments', 'WorkLogs', 'Links'] as $relation) {
                [$grid, $controller] = $this->grid($parent, $relation);
                $button = $grid->getConfig()->getComponentByType(GridFieldAddNewButton::class);
                $this->assertSame([], $button->getHTMLFragments($grid));
                $record = Injector::inst()->create($grid->getModelClass());
                $component = $grid->getConfig()->getComponentByType(GridFieldDetailForm::class);
                $handler = new GridFieldDetailForm_ItemRequest($grid, $component, $record, $controller, 'DetailForm');
                $handler->setRequest($controller->getRequest());
                try {
                    $handler->ItemEditForm();
                    $this->fail('Denied parent exposed an add form');
                } catch (HTTPResponse_Exception $exception) {
                    $this->assertSame(403, $exception->getResponse()->getStatusCode());
                }
            }
        }
    }

    public function testFinalChildRelationsAreValidatedServerSide(): void
    {
        $comment = TicketComment::create(['Comment' => 'Missing ticket']);
        $work = WorkLog::create(['ActivityID' => $this->activity->ID, 'TimeSpent' => '30m']);
        $link = TicketLink::create(['SourceTicketID' => $this->ticket->ID, 'LinkType' => TicketLinkType::RELATES_TO]);
        foreach ([$comment, $work, $link] as $record) {
            $this->assertFalse($record->validate()->isValid());
            $this->assertInvalidWrite($record);
        }
        $comment->TicketID = $this->otherTicket->ID;
        $work->TicketID = $this->otherTicket->ID;
        $link->TargetTicketID = $this->otherTicket->ID;
        foreach ([$comment, $work, $link] as $record) {
            $this->assertInvalidWrite($record);
        }
        $this->assertSame(0, WorkLog::get()->count());
    }

    public function testArchivedFinalRelationsCannotBeWritten(): void
    {
        Security::setCurrentUser($this->admin);
        $parent = TicketComment::create(['TicketID' => $this->ticket->ID, 'Comment' => 'Before archive']);
        $parent->write();
        $this->ticket->ArchivedAt = '2026-01-01 12:00:00';
        $this->ticket->write();
        Security::setCurrentUser($this->user);

        foreach ([
            TicketComment::create(['TicketID' => $this->ticket->ID, 'Comment' => 'Archived']),
            TicketComment::create(['ParentCommentID' => $parent->ID, 'Comment' => 'Archived reply']),
            WorkLog::create(['TicketID' => $this->ticket->ID, 'ActivityID' => $this->activity->ID, 'TimeSpent' => '30m']),
            TicketLink::create([
                'SourceTicketID' => $this->ticket->ID,
                'TargetTicketID' => $this->ticket->ID,
                'LinkType' => TicketLinkType::RELATES_TO,
            ]),
        ] as $record) {
            $this->assertInvalidWrite($record);
        }
    }

    public function testReplyGridFieldDeniesArchivedAndUnauthorizedParents(): void
    {
        Security::setCurrentUser($this->admin);
        $archivedParent = TicketComment::create(['TicketID' => $this->ticket->ID, 'Comment' => 'Before archive']);
        $archivedParent->write();
        $hiddenParent = TicketComment::create(['TicketID' => $this->otherTicket->ID, 'Comment' => 'Hidden']);
        $hiddenParent->write();
        $this->ticket->ArchivedAt = '2026-01-01 12:00:00';
        $this->ticket->write();
        Security::setCurrentUser($this->user);
        foreach ([$archivedParent, $hiddenParent] as $parent) {
            $grid = $parent->getCMSFields()->dataFieldByName('Replies');
            [$grid, $controller] = $this->grid($parent, 'Replies', $grid);
            $this->assertSame([], $grid->getConfig()->getComponentByType(GridFieldAddNewButton::class)->getHTMLFragments($grid));
            $component = $grid->getConfig()->getComponentByType(GridFieldDetailForm::class);
            $reply = TicketComment::create();
            $handler = new GridFieldDetailForm_ItemRequest($grid, $component, $reply, $controller, 'DetailForm');
            $handler->setRequest($controller->getRequest());
            try {
                $handler->ItemEditForm();
                $this->fail('Denied parent comment exposed a reply form');
            } catch (HTTPResponse_Exception $exception) {
                $this->assertSame(403, $exception->getResponse()->getStatusCode());
            }
        }
    }

    public function testGridFieldLinkSaveRejectsAnUnauthorizedTarget(): void
    {
        [$grid, $controller] = $this->grid($this->ticket, 'Links');
        $record = TicketLink::create();
        $component = $grid->getConfig()->getComponentByType(GridFieldDetailForm::class);
        $handler = new GridFieldDetailForm_ItemRequest($grid, $component, $record, $controller, 'DetailForm');
        $handler->setRequest($controller->getRequest());
        $form = $handler->ItemEditForm();
        $data = ['TargetTicketID' => $this->otherTicket->ID, 'LinkType' => TicketLinkType::RELATES_TO];
        $form->loadDataFrom($data);
        try {
            $handler->doSave($data, $form);
            $this->fail('Forged link target was persisted by the form');
        } catch (ValidationException $exception) {
            $this->assertFalse($record->isInDB());
            $this->assertSame(0, TicketLink::get()->count());
        }
    }

    public function testReplyCannotSelectADifferentTicket(): void
    {
        $parent = TicketComment::create(['TicketID' => $this->ticket->ID, 'Comment' => 'Parent']);
        $parent->write();
        $reply = TicketComment::create([
            'TicketID' => $this->otherTicket->ID,
            'ParentCommentID' => $parent->ID,
            'Comment' => 'Forged reply',
        ]);
        $this->assertFalse($reply->validate()->isValid());
    }

    public function testHttpUpdateRejectsUnauthorizedAssigneeWithoutPersistingAnyChanges(): void
    {
        $response = $this->http('update', [], [
            'TicketID' => $this->ticket->ID,
            'Summary' => 'Must not persist',
            'Description' => 'Must not persist either',
            'AssigneeID' => $this->outsider->ID,
        ]);
        $this->assertSame(422, $response->getStatusCode());
        $body = json_decode($response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($body['success']);
        $this->assertNotEmpty($body['message']);
        $saved = Ticket::get()->byID($this->ticket->ID);
        $this->assertSame('Search needle visible', $saved->Summary);
        $this->assertEmpty($saved->Description);
        $this->assertSame(0, (int) $saved->AssigneeID);
    }

    public function testHttpHandlersDenyTicketsOutsideTheMembersProjects(): void
    {
        foreach (['detail', 'update', 'move', 'add-comment', 'upload-attachment'] as $action) {
            $response = $this->http($action, ['ticketId' => $this->otherTicket->ID], [
                'TicketID' => $this->otherTicket->ID,
                'Summary' => 'Forbidden',
                'Comment' => 'Forbidden',
                'Status' => TicketStatus::IN_PROGRESS,
                'NewStatus' => TicketStatus::IN_PROGRESS,
            ]);
            $this->assertSame(403, $response->getStatusCode(), $action);
            $this->assertFalse(json_decode($response->getBody(), true)['success'], $action);
        }
        $response = $this->http('load', ['projectId' => $this->otherProject->ID]);
        $this->assertSame(403, $response->getStatusCode());
        $response = $this->http('add-link', [], [
            'TicketID' => $this->ticket->ID,
            'TargetTicketID' => $this->otherTicket->ID,
        ]);
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('Search needle hidden', Ticket::get()->byID($this->otherTicket->ID)->Summary);
    }

    public function testHttpInitDeniesAnonymousAndMembersWithoutTicketPermission(): void
    {
        Security::setCurrentUser(null);
        $this->assertSame(403, $this->http('projects')->getStatusCode());
        $member = Member::create(['Email' => 'no-ticket-permission@example.test']);
        $member->write();
        Security::setCurrentUser($member);
        $this->assertSame(403, $this->http('projects')->getStatusCode());
    }

    public function testSearchScopesBeforeItsLimit(): void
    {
        Security::setCurrentUser($this->admin);
        for ($index = 0; $index < 51; $index++) {
            $ticket = $this->ticket($this->otherProject, 'Search needle invisible ' . $index);
            $ticket->Created = '2030-01-01 12:00:00';
            $ticket->write();
        }
        Security::setCurrentUser($this->user);
        $response = $this->http('search-tickets', ['q' => 'Search needle']);
        $this->assertSame(200, $response->getStatusCode());
        $body = json_decode($response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([(int) $this->ticket->ID], array_column($body['results'], 'id'));
    }

    /**
     * A newer hidden ticket must not consume the dashboard's limited result slot.
     */
    public function testRecentTicketsDashboardScopesBeforeItsLimit(): void
    {
        Security::setCurrentUser($this->admin);
        $this->otherTicket->Created = '2030-01-01 12:00:00';
        $this->otherTicket->write();
        Security::setCurrentUser($this->user);

        $response = $this->http('recent-tickets', ['limit' => 1], [], TicketSystemApiController::class);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString($this->ticket->Summary, $response->getBody());
        $this->assertStringNotContainsString($this->otherTicket->Summary, $response->getBody());

        Security::setCurrentUser($this->outsider);
        $response = $this->http('recent-tickets', ['limit' => 1], [], TicketSystemApiController::class);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString($this->otherTicket->Summary, $response->getBody());
        $this->assertStringNotContainsString($this->ticket->Summary, $response->getBody());
    }

    /**
     * The dashboard HTTP surface requires ticket permission, not just authentication.
     */
    public function testDashboardDeniesAnonymousAndMembersWithoutTicketPermission(): void
    {
        $member = Member::create(['Email' => 'no-dashboard-permission@example.test']);
        $member->write();
        foreach ([null, $member] as $viewer) {
            Security::setCurrentUser($viewer);
            $response = $this->http('recent-tickets', [], [], TicketSystemApiController::class);
            $this->assertSame(403, $response->getStatusCode());
            $this->assertStringNotContainsString($this->ticket->Summary, $response->getBody());
        }
    }

    /** Builds a real relation GridField attached to its parent form. */
    private function grid(DataObject $parent, string $relation, ?GridField $grid = null): array
    {
        Controller::config()->set('url_segment', 'cms-regression');
        $controller = Controller::create();
        $request = new HTTPRequest('GET', 'cms-regression');
        $request->setSession(new Session([]));
        $controller->setRequest($request);
        $grid ??= GridField::create(
            $relation,
            $relation,
            $parent->$relation(),
            GridFieldConfig_RecordEditor::create()
        );
        $form = Form::create($controller, 'EditForm', FieldList::create($grid), FieldList::create());
        $form->loadDataFrom($parent);

        return [$grid, $controller];
    }

    /**
     * Opens the form for a new record in a list of the administration.
     *
     * @return array{GridFieldDetailForm_ItemRequest, DataObject}
     */
    private function newRecordHandler(string $name): array
    {
        $config = TicketSystemConfig::currentRecord();
        [$grid, $controller] = $this->grid($config, $name, $config->getCMSFields()->dataFieldByName($name));
        $record = Injector::inst()->create($grid->getModelClass());
        $component = $grid->getConfig()->getComponentByType(GridFieldDetailForm::class);
        $handler = new GridFieldDetailForm_ItemRequest($grid, $component, $record, $controller, 'DetailForm');
        $handler->setRequest($controller->getRequest());

        return [$handler, $record];
    }

    /** Runs the actual request handler, including init authorization and URL routing. */
    private function http(
        string $action,
        array $get = [],
        array $post = [],
        string $controllerClass = TicketboardApiController::class
    ): HTTPResponse {
        $request = new HTTPRequest($post ? 'POST' : 'GET', $action, $get, $post);
        $request->setSession(new Session([]));
        try {
            return $controllerClass::create()->handleRequest($request);
        } catch (HTTPResponse_Exception $exception) {
            return $exception->getResponse();
        }
    }

    private function member(string $email, Group $group): Member
    {
        $member = Member::create(['Email' => $email, 'FirstName' => $email]);
        $member->write();
        $member->Groups()->add($group);
        return $member;
    }

    private function project(string $name, string $key): Project
    {
        $project = Project::create(['Name' => $name, 'Key' => $key, 'Description' => 'CMS/API regression project']);
        $project->write();
        return $project;
    }

    private function membership(Project $project, Member $member): void
    {
        ProjectMember::create(['ProjectID' => $project->ID, 'MemberID' => $member->ID])->write();
    }

    private function ticket(Project $project, string $summary): Ticket
    {
        $ticket = Ticket::create([
            'ProjectID' => $project->ID,
            'Summary' => $summary,
            'AuthorID' => $this->admin->ID,
        ]);
        $ticket->write();
        return $ticket;
    }

    /** Verifies ORM writes, not just callers' optional validation checks, reject invalid relations. */
    private function assertInvalidWrite(DataObject $record): void
    {
        try {
            $record->write();
            $this->fail('Invalid child relation was persisted');
        } catch (ValidationException $exception) {
            $this->assertFalse($record->isInDB());
        }
    }
}
