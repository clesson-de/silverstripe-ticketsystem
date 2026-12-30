<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Tests\Services;

use Clesson\TicketSystem\Constant\CustomerAction;
use Clesson\TicketSystem\Constant\ProjectRole;
use Clesson\TicketSystem\Constant\TicketPermission;
use Clesson\TicketSystem\Constant\TicketPriority;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Form\GridFieldConfig_CommentsInTicket;
use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketComment;
use Clesson\TicketSystem\Model\TicketLog;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use Clesson\TicketSystem\Model\WorkLog;
use Clesson\TicketSystem\Service\CustomerAccess;
use Clesson\TicketSystem\Service\CustomerTicketService;
use Clesson\TicketSystem\Service\EmailNotificationService;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use Clesson\TicketSystem\Service\TicketNotificationPolicy;
use Clesson\TicketSystem\Tests\Extensions\CustomerAccessTestExtension;
use SilverStripe\Assets\Dev\TestAssetStore;
use SilverStripe\Assets\File;
use SilverStripe\Assets\Storage\AssetStore;
use SilverStripe\Assets\Upload_Validator;
use SilverStripe\Control\Director;
use SilverStripe\Control\Email\Email;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\Session;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Security\Group;
use SilverStripe\Security\IdentityStore;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\PermissionFailureException;
use SilverStripe\Security\Security;

/**
 * Tries to reach foreign and internal data as a customer, through every entry point.
 *
 * @package Clesson\TicketSystem
 * @subpackage Tests
 */
class CustomerAccessTest extends SapphireTest
{
    protected $usesDatabase = true;

    private Member $lead;
    private Member $customer;
    private Member $colleague;
    private Member $stranger;
    private Project $project;
    private Project $foreignProject;
    private Ticket $ticket;
    private Ticket $foreignTicket;
    private CustomerTicketService $service;

    protected function setUp(): void
    {
        parent::setUp();
        TestAssetStore::activate('ticket-customer-access-test');
        Upload_Validator::config()->set('use_is_uploaded_file', false);
        Email::config()->set('admin_email', 'tickets@example.test');
        $config = TicketSystemConfig::currentRecord();
        $config->NotificationService = EmailNotificationService::class;
        $config->write();

        $admin = $this->createMember('admin', TicketPermission::ADMIN);
        $this->lead = $this->createMember('lead', TicketPermission::USER);
        $this->customer = $this->createMember('customer', TicketPermission::CUSTOMER);
        $this->colleague = $this->createMember('colleague', TicketPermission::CUSTOMER);
        $this->stranger = $this->createMember('stranger', TicketPermission::CUSTOMER);

        Security::setCurrentUser($admin);
        $this->project = $this->createProject('OWN');
        $this->foreignProject = $this->createProject('FOREIGN');
        $this->join($this->project, $this->lead, ProjectRole::PROJECT_LEAD);
        $this->join($this->project, $this->customer, ProjectRole::CLIENT);
        $this->join($this->project, $this->colleague, ProjectRole::CLIENT);
        $this->join($this->foreignProject, $this->stranger, ProjectRole::CLIENT);

        Security::setCurrentUser($this->lead);
        $this->ticket = $this->createTicket($this->project, $this->lead);
        Security::setCurrentUser($admin);
        $this->foreignTicket = $this->createTicket($this->foreignProject, $admin);
        $this->service = CustomerTicketService::create();
        Security::setCurrentUser($this->customer);
    }

    protected function tearDown(): void
    {
        Security::setCurrentUser(null);
        TestAssetStore::reset();
        parent::tearDown();
    }

    public function testCustomersSeeOnlyTicketsOfTheirProject(): void
    {
        $this->assertSame([$this->ticket->ID], $this->service->getTickets()->column('ID'));
        $this->assertTrue($this->ticket->canView());
        $this->assertFalse($this->foreignTicket->canView());
        $this->assertFalse($this->ticket->canEdit());
        $this->assertDenied(fn() => $this->service->getComments($this->foreignTicket));
        $this->assertDenied(fn() => $this->service->addComment($this->foreignTicket, 'Hello'));
        $this->assertDenied(fn() => $this->service->createTicket((int) $this->foreignProject->ID, 'Title', 'Text'));
        $this->assertDenied(fn() => $this->service->editTicket($this->foreignTicket, 'Title', 'Text'));
    }

    public function testAccessNeedsPermissionAndClientRole(): void
    {
        Security::setCurrentUser(null);
        $this->assertSame(0, $this->service->getTickets()->count());
        $this->assertDenied(fn() => $this->service->getComments($this->ticket));

        $visitor = $this->createMember('visitor', 'CMS_ACCESS_OTHER');
        $wrongRole = $this->createMember('wrongrole', TicketPermission::CUSTOMER);
        $this->asAdmin(function () use ($visitor, $wrongRole): void {
            $this->join($this->project, $visitor, ProjectRole::CLIENT);
            $this->join($this->project, $wrongRole, ProjectRole::MEMBER);
        });
        $this->assertFalse($this->ticket->canView($visitor));
        $this->assertFalse($this->ticket->canView($wrongRole));
    }

    public function testRemovedAndArchivedAccessEndsImmediately(): void
    {
        $this->asAdmin(function (): void {
            $this->ticket->ArchivedAt = '2026-01-01 00:00:00';
            $this->ticket->write();
        });
        $this->assertFalse($this->ticket->canView($this->customer));
        $this->asAdmin(function (): void {
            $this->ticket->ArchivedAt = null;
            $this->ticket->write();
        });
        $this->assertTrue($this->ticket->canView($this->customer));
        ProjectMember::get()->filter('MemberID', $this->customer->ID)->removeAll();
        $this->assertFalse($this->ticket->canView($this->customer));
    }

    /** Even a client who holds TICKET_USER stays outside the team boundary, also with a second role. */
    public function testTeamBoundaryIsClosedToClients(): void
    {
        $client = $this->createMember('client', TicketPermission::USER);
        $this->asAdmin(function () use ($client): void {
            $this->join($this->project, $client, ProjectRole::CLIENT);
            $this->join($this->project, $client, ProjectRole::MEMBER);
        });
        foreach ([$this->customer, $client] as $member) {
            $this->assertFalse(TicketAccessPolicy::canAccessProject($this->project, $member));
            $this->assertFalse(TicketAccessPolicy::canAccessTicket($this->ticket, $member));
            $this->assertSame(0, TicketAccessPolicy::accessibleTickets($member)->count());
            $this->assertSame(0, TicketAccessPolicy::accessibleProjects($member)->count());
            $this->assertFalse(WorkLog::create()->canCreate($member, ['Parent' => $this->ticket]));
            $log = TicketLog::get()->filter('TicketID', $this->ticket->ID)->first();
            $this->assertFalse($log->canView($member));
            $this->assertTrue($this->ticket->canView($member));
        }
        $this->ticket->AssigneeID = $client->ID;
        $this->asAdmin(fn() => $this->assertFalse($this->ticket->validate()->isValid()));
    }

    /** The CMS list shows which comments the customer can read. */
    public function testCommentListInTheCmsMarksVisibleComments(): void
    {
        $this->teamComment('Internal text');
        $this->teamComment('Visible text', true);
        $grid = GridField::create('Comments', '', $this->ticket->getTreeOrderedComments(), GridFieldConfig_CommentsInTicket::create());
        $columns = $grid->getConfig()->getComponentByType(GridFieldDataColumns::class);
        foreach (['Internal text' => false, 'Visible text' => true] as $text => $visible) {
            $comment = TicketComment::get()->filter('Comment', $text)->first();
            $html = (string) $columns->getColumnContent($grid, $comment, 'CommentDisplay');
            $this->assertStringContainsString($text, $html);
            $this->assertSame($visible, str_contains($html, $comment->fieldLabel('CustomerVisible')));
        }
    }

    /** Tickets of customers have no type, the board must list them anyway. */
    public function testTeamSeesCustomerTicketsWithoutTypeOnTheBoard(): void
    {
        $this->service->createTicket((int) $this->project->ID, 'From the customer', 'Text');
        // In dev mode a PHP deprecation ends the request, the test environment only counts it.
        set_error_handler(static fn(int $no, string $message) => throw new \ErrorException($message), E_DEPRECATED);
        try {
            $response = $this->request($this->lead, 'load?projectId=' . $this->project->ID, 'GET', []);
        } finally {
            restore_error_handler();
        }
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('From the customer', (string) $response->getBody());
    }

    public function testBoardApiIsClosedToClients(): void
    {
        $client = $this->createMember('client', TicketPermission::USER);
        $this->asAdmin(fn() => $this->join($this->project, $client, ProjectRole::CLIENT));
        $id = (int) $this->ticket->ID;
        $requests = [
            ['detail?ticketId=' . $id, 'GET', []],
            ['load?projectId=' . $this->project->ID, 'GET', []],
            ['move', 'POST', ['TicketID' => $id, 'NewStatus' => TicketStatus::DONE]],
            ['update', 'POST', ['TicketID' => $id, 'Summary' => 'Changed']],
            ['add-comment', 'POST', ['TicketID' => $id, 'Comment' => 'Changed']],
        ];
        foreach ([$this->customer, $client] as $member) {
            foreach ($requests as [$url, $method, $data]) {
                $response = $this->request($member, $url, $method, $data);
                $this->assertSame(403, $response->getStatusCode(), $url);
            }
        }
        $stored = Ticket::get()->byID($id);
        $this->assertSame('Needle', $stored->Summary);
        $this->assertSame(TicketStatus::OPEN, $stored->Status);
        $this->assertSame(0, $stored->Comments()->count());
    }

    public function testInternalCommentsAndRepliesStayInternal(): void
    {
        $internal = $this->teamComment('Internal note');
        $reply = $this->teamComment('Reply', true, (int) $internal->ID);
        $visible = $this->teamComment('For you', true);

        $this->assertFalse((bool) $internal->CustomerVisible);
        $this->assertFalse((bool) $reply->CustomerVisible);
        Security::setCurrentUser($this->customer);
        $this->assertSame([$visible->ID], $this->service->getComments($this->ticket)->column('ID'));
        $this->assertFalse($internal->canView());
        $this->assertTrue($visible->canView());
        $this->assertFalse($visible->canEdit());
        $this->assertDenied(fn() => $this->service->addComment($this->ticket, 'Reply', (int) $internal->ID));
        $this->assertInvalid(TicketComment::create([
            'TicketID' => $this->ticket->ID, 'ParentCommentID' => $internal->ID, 'Comment' => 'Reply',
        ]));
    }

    public function testHidingACommentHidesItsReplies(): void
    {
        $comment = $this->teamComment('For you', true);
        Security::setCurrentUser($this->customer);
        $reply = $this->service->addComment($this->ticket, 'Thanks', (int) $comment->ID);
        $nested = $this->service->addComment($this->ticket, 'Once more', (int) $reply->ID);

        Security::setCurrentUser($this->lead);
        $comment->CustomerVisible = false;
        $comment->write();

        Security::setCurrentUser($this->customer);
        $this->assertSame(0, $this->service->getComments($this->ticket)->count());
        $this->assertFalse(TicketComment::get()->byID($nested->ID)->canView());
    }

    public function testCustomersEditOnlyTheirOwnTexts(): void
    {
        $foreign = $this->teamComment('For you', true);
        Security::setCurrentUser($this->customer);
        $own = $this->service->addComment($this->ticket, 'First');
        $this->assertTrue((bool) $own->CustomerVisible);
        $this->service->editComment($own, 'Second');
        $this->assertSame('Second', TicketComment::get()->byID($own->ID)->Comment);
        $this->assertDenied(fn() => $this->service->editComment($foreign, 'Changed'));
        $foreign->Comment = 'Changed';
        $this->assertInvalid($foreign);
        $this->assertDenied(fn() => $this->service->editTicket($this->ticket, 'Changed', ''));

        $ticket = $this->service->createTicket((int) $this->project->ID, 'Mine', 'Text');
        $this->service->editTicket($ticket, 'Mine, better', 'Text');
        $this->assertSame('Mine, better', Ticket::get()->byID($ticket->ID)->Summary);
        Security::setCurrentUser($this->colleague);
        $this->assertDenied(fn() => $this->service->editTicket($ticket, 'Changed', ''));
        $this->assertDenied(fn() => $this->service->editComment($own, 'Changed'));
    }

    /** The model refuses team fields, whichever code writes the ticket. */
    public function testTeamFieldsCannotBeWrittenByCustomers(): void
    {
        $values = [
            'Priority' => TicketPriority::CRITICAL, 'AssigneeID' => $this->lead->ID, 'DueDate' => '2027-01-01',
            'OriginalEstimate' => '1d', 'AuthorID' => $this->colleague->ID, 'TicketNumber' => 'X-1',
            'ProjectID' => $this->foreignProject->ID, 'ArchivedAt' => '2027-01-01 00:00:00',
        ];
        $own = $this->service->createTicket((int) $this->project->ID, 'Mine', 'Text');
        foreach ($values as $field => $value) {
            $ticket = Ticket::get()->byID($own->ID);
            $ticket->$field = $value;
            $this->assertInvalid($ticket, $field);
        }
        unset($values['Priority'], $values['ProjectID']);
        foreach ($values + ['Status' => TicketStatus::DONE, 'Priority' => 'unknown'] as $field => $value) {
            $ticket = Ticket::create(['ProjectID' => $this->project->ID, 'Summary' => 'New']);
            $ticket->$field = $value;
            $this->assertInvalid($ticket, $field);
        }
    }

    public function testStatusChanges(): void
    {
        $this->assertDenied(fn() => $this->service->approve($this->ticket));
        $this->assertDenied(fn() => $this->service->close($this->ticket));
        // Formatting by the team must not block the customer's decision
        $this->setStatus(TicketStatus::IN_REVIEW, '<h2>Team</h2><ul><li>Text</li></ul>');
        $this->assertDenied(fn() => $this->service->reopen($this->ticket, 'Why'));
        try {
            $this->service->requestChanges($this->ticket, ' ');
            $this->fail('A reason is required.');
        } catch (ValidationException) {
            $this->assertSame(TicketStatus::IN_REVIEW, Ticket::get()->byID($this->ticket->ID)->Status);
        }
        $this->service->requestChanges($this->ticket, 'Logo is missing');
        $this->assertSame(TicketStatus::IN_PROGRESS, Ticket::get()->byID($this->ticket->ID)->Status);
        $this->assertSame(['Logo is missing'], $this->service->getComments($this->ticket)->column('Comment'));

        $this->setStatus(TicketStatus::IN_REVIEW);
        $this->service->approve($this->ticket);
        $this->assertSame(TicketStatus::DONE, Ticket::get()->byID($this->ticket->ID)->Status);
        $this->service->reopen($this->ticket, 'Broken again');
        $this->assertSame(TicketStatus::OPEN, Ticket::get()->byID($this->ticket->ID)->Status);

        $own = $this->service->createTicket((int) $this->project->ID, 'Mine', 'Text');
        $this->service->close($own);
        $this->assertSame(TicketStatus::CLOSED, Ticket::get()->byID($own->ID)->Status);
        $this->assertDenied(fn() => $this->service->editTicket($own, 'Late', 'Text'));
    }

    public function testCustomerTextCannotCarryHtml(): void
    {
        $ticket = $this->service->createTicket((int) $this->project->ID, 'Title', "<img src=x onerror=alert(1)>\nLine");
        $this->assertSame('<p>&lt;img src=x onerror=alert(1)&gt;<br>Line</p>', Ticket::get()->byID($ticket->ID)->Description);
        $ticket->Description = '<p onclick="alert(1)">Text</p>';
        $this->assertInvalid($ticket);
        $this->assertInvalid(Ticket::create([
            'ProjectID' => $this->project->ID, 'Summary' => 'New', 'Description' => '<script>alert(1)</script>',
        ]));
    }

    public function testAttachmentsFollowTheVisibilityOfTheComment(): void
    {
        $comment = $this->service->addComment($this->ticket, 'See file', 0, [$this->upload('customer.txt')]);
        $file = $comment->Attachments()->first();
        $this->assertSame(AssetStore::VISIBILITY_PROTECTED, $file->getVisibility());
        $this->assertFileAccess($file, [$this->customer, $this->colleague, $this->lead], [$this->stranger, null]);

        $internal = $this->teamComment('Internal note');
        Security::setCurrentUser($this->lead);
        $secret = File::create();
        $secret->setFromString('secret', 'secret.txt');
        $secret->write();
        $secret->publishSingle();
        $internal->Attachments()->add($secret);
        $secret = File::get()->byID($secret->ID);
        $this->assertSame(AssetStore::VISIBILITY_PROTECTED, $secret->getVisibility());
        $this->assertFileAccess($secret, [$this->lead], [$this->customer, $this->stranger, null]);
    }

    public function testRefusedUploadsStoreNothing(): void
    {
        $before = Ticket::get()->count();
        $broken = ['error' => UPLOAD_ERR_INI_SIZE] + $this->upload('big.txt');
        foreach ([[$this->upload('shell.php')], [$broken], array_fill(0, 11, $this->upload('many.txt'))] as $uploads) {
            try {
                $this->service->createTicket((int) $this->project->ID, 'Title', 'Text', '', TicketPriority::NORMAL, $uploads);
                $this->fail('The upload must be refused.');
            } catch (ValidationException) {
                $this->assertSame($before, Ticket::get()->count());
            }
        }
        $this->service->createTicket((int) $this->project->ID, 'Title', 'Text', '', TicketPriority::NORMAL, [$this->upload('ok.txt')]);
        $this->assertSame($before + 1, Ticket::get()->count());
    }

    public function testNotificationsKeepInternalMattersInternal(): void
    {
        $ticket = $this->service->createTicket((int) $this->project->ID, 'Mine <b>bold</b>', 'Text');
        $this->assertEmailSent($this->lead->Email);
        $this->clearEmails();

        $this->teamComment('Internal note', false, 0, $ticket);
        $this->assertNull($this->findEmail($this->customer->Email));
        $this->teamComment('For you <i>', true, 0, $ticket);
        $mail = $this->findEmail($this->customer->Email);
        $this->assertNotNull($mail);
        $this->assertStringContainsString('Mine &lt;b&gt;bold', $mail['HtmlContent'] ?? $mail['Content']);

        $this->clearEmails();
        Security::setCurrentUser($this->customer);
        $own = $this->service->addComment($ticket, 'Nobody is assigned');
        $this->assertEmailSent($this->lead->Email);
        $this->clearEmails();
        $this->service->editComment($own, 'Edited');
        $this->assertNull($this->findEmail($this->lead->Email));

        foreach (['NotifyOnWorkLog', 'NotifyOnLink', 'NotifyOnOverdue', 'NotifyOnAssigned', null] as $preference) {
            $this->assertSame([], TicketNotificationPolicy::eligibleRecipients($ticket, [$this->customer], $preference));
        }
    }

    public function testTeamSeesVisibilityOnTheBoard(): void
    {
        foreach ([[], ['CustomerVisible' => '1']] as $extra) {
            $response = $this->request($this->lead, 'add-comment', 'POST', [
                'TicketID' => $this->ticket->ID, 'Comment' => 'Text',
            ] + $extra);
            $this->assertSame(200, $response->getStatusCode());
        }
        $comments = json_decode((string) $response->getBody(), true)['comments'];
        $this->assertSame([false, true], array_column($comments, 'customerVisible'));
        $detail = $this->request($this->lead, 'detail?ticketId=' . $this->ticket->ID, 'GET', []);
        $data = json_decode((string) $detail->getBody(), true);
        $this->assertTrue($data['hasCustomers']);
        $this->assertNotContains((string) $this->customer->ID, array_column($data['assignees'], 'value'));
    }

    /** Lets the test extension answer for the own project. @param array<int, list<string>> $customers */
    private function useExtension(array $customers): void
    {
        CustomerAccessTestExtension::$projectID = (int) $this->project->ID;
        CustomerAccessTestExtension::$customers = $customers;
        CustomerAccess::add_extension(CustomerAccessTestExtension::class);
        Injector::inst()->unregisterNamedObject(CustomerAccess::class);
    }

    public function testExtensionReplacesTheProjectRole(): void
    {
        $this->useExtension([(int) $this->stranger->ID => [CustomerAction::CREATE, CustomerAction::COMMENT]]);
        $this->assertFalse($this->ticket->canView($this->customer), 'The role "client" no longer counts');
        $this->assertTrue($this->ticket->canView($this->stranger));
        $this->assertTrue($this->foreignTicket->canView($this->stranger), 'Other projects keep their roles');
        $this->assertFalse(TicketAccessPolicy::canAccessTicket($this->ticket, $this->stranger));
        $this->assertSame([(int) $this->stranger->ID], CustomerAccess::singleton()->getMemberIDs((int) $this->project->ID));

        $this->clearEmails();
        Security::setCurrentUser($this->stranger);
        $ticket = $this->service->createTicket((int) $this->project->ID, 'Mine', 'Text');
        $this->teamComment('For you', true, 0, $ticket);
        $this->assertNotNull($this->findEmail($this->stranger->Email), 'Customers without membership get emails');
        $this->assertFalse(ProjectMember::get()->filter(['ProjectID' => $this->project->ID, 'MemberID' => $this->stranger->ID])->exists());
    }

    public function testCustomersWithoutAnActionOnlyRead(): void
    {
        $reader = $this->customer;
        $approver = $this->colleague;
        $own = $this->service->createTicket((int) $this->project->ID, 'Mine', 'Text');
        $comment = $this->service->addComment($own, 'Mine');
        $this->setStatus(TicketStatus::IN_REVIEW);
        $this->useExtension([(int) $reader->ID => [], (int) $approver->ID => [CustomerAction::APPROVE]]);

        $this->assertTrue($this->ticket->canView($reader));
        $this->assertDenied(fn() => $this->service->createTicket((int) $this->project->ID, 'New', 'Text'));
        $this->assertDenied(fn() => $this->service->editTicket($own, 'Changed', 'Text'));
        $this->assertDenied(fn() => $this->service->close($own));
        $this->assertDenied(fn() => $this->service->addComment($own, 'New'));
        $this->assertDenied(fn() => $this->service->editComment($comment, 'Changed'));
        $this->assertDenied(fn() => $this->service->approve($this->ticket));
        $this->assertDenied(fn() => $this->service->requestChanges($this->ticket, 'Why'));
        // The models refuse it as well, whichever code writes them
        $this->assertInvalid(Ticket::create(['ProjectID' => $this->project->ID, 'Summary' => 'New']));
        $this->assertInvalid(TicketComment::create(['TicketID' => $own->ID, 'Comment' => 'New']));

        Security::setCurrentUser($approver);
        $this->service->approve($this->ticket);
        $this->assertSame(TicketStatus::DONE, Ticket::get()->byID($this->ticket->ID)->Status);
        $this->assertDenied(fn() => $this->service->reopen($this->ticket, 'Again'));
    }

    public function testTeamMembersAreNoCustomersOfTheirProject(): void
    {
        $this->useExtension([(int) $this->lead->ID => [CustomerAction::CREATE]]);
        $this->assertFalse(TicketAccessPolicy::isCustomerOfProject((int) $this->project->ID, $this->lead));
        $this->assertTrue(TicketAccessPolicy::canAccessProject($this->project, $this->lead));
    }

    /** The first ticket writes the number to the project, which must not make its writer the author. */
    public function testFirstTicketDoesNotMakeACustomerProjectAdmin(): void
    {
        Security::setCurrentUser(null);
        $project = $this->createProject('EMPTY');
        $this->join($project, $this->customer, ProjectRole::CLIENT);
        Security::setCurrentUser($this->customer);
        $this->service->createTicket((int) $project->ID, 'First', 'Text');
        $this->assertSame(0, (int) Project::get()->byID($project->ID)->AuthorID);
        $this->assertSame([ProjectRole::CLIENT], ProjectMember::get()->filter('ProjectID', $project->ID)->column('Role'));
    }

    /** @param array<Member|null> $allowed @param array<Member|null> $denied */
    private function assertFileAccess(File $file, array $allowed, array $denied): void
    {
        foreach ([[true, $allowed], [false, $denied]] as [$expected, $members]) {
            foreach ($members as $member) {
                Security::setCurrentUser($member);
                $this->assertSame($expected, $file->canAccessTicketAttachment($member), $member?->Email ?? 'anonymous');
                $this->assertSame($expected, $file->canView($member), $member?->Email ?? 'anonymous');
            }
        }
    }

    /**
     * Sends a board request through the whole HTTP kernel with a real login session.
     *
     * @param array<string, mixed> $data
     */
    private function request(Member $member, string $url, string $method, array $data): HTTPResponse
    {
        $login = new HTTPRequest('GET', '/');
        $login->setSession(new Session([]));
        $login->addHeader('User-Agent', 'CustomerAccessTest');
        $login->setIP('127.0.0.1');
        Injector::inst()->get(IdentityStore::class)->logIn($member, false, $login);
        Security::setCurrentUser(null);

        return Director::test('ticketboard-api/' . $url, $data, $login->getSession(), $method, null, [
            'User-Agent' => 'CustomerAccessTest',
        ]);
    }

    private function assertDenied(callable $action): void
    {
        try {
            $action();
        } catch (PermissionFailureException) {
            $this->addToAssertionCount(1);
            return;
        }
        $this->fail('The action must be denied.');
    }

    private function assertInvalid(Ticket|TicketComment $record, string $message = ''): void
    {
        $this->assertFalse($record->validate()->isValid(), $message);
    }

    private function asAdmin(callable $action): void
    {
        $previous = Security::getCurrentUser();
        Security::setCurrentUser(Member::get()->filter('Email', 'admin@example.test')->first());
        $action();
        Security::setCurrentUser($previous);
    }

    private function setStatus(string $status, string $description = ''): void
    {
        $this->asAdmin(function () use ($status, $description): void {
            $ticket = Ticket::get()->byID($this->ticket->ID);
            $ticket->Status = $status;
            $ticket->Description = $description;
            $ticket->write();
        });
    }

    private function teamComment(string $text, bool $visible = false, int $parentID = 0, ?Ticket $ticket = null): TicketComment
    {
        Security::setCurrentUser($this->lead);
        $comment = TicketComment::create([
            'TicketID' => ($ticket ?? $this->ticket)->ID, 'Comment' => $text,
            'ParentCommentID' => $parentID, 'CustomerVisible' => $visible,
        ]);
        $comment->write();

        return $comment;
    }

    /** @return array<string, mixed> */
    private function upload(string $name): array
    {
        $path = tempnam(sys_get_temp_dir(), 'ticket');
        file_put_contents($path, 'content');

        return ['name' => $name, 'type' => 'text/plain', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => 7];
    }

    private function createMember(string $name, string $permission): Member
    {
        $group = Group::create(['Title' => 'Group ' . $name]);
        $group->write();
        Permission::grant((int) $group->ID, $permission);
        $member = Member::create(['FirstName' => $name, 'Email' => $name . '@example.test']);
        $member->write();
        $member->Groups()->add($group);
        Permission::reset();

        return $member;
    }

    private function createProject(string $key): Project
    {
        $project = Project::create(['Name' => $key, 'Key' => $key, 'Description' => 'Test']);
        $project->write();

        return $project;
    }

    private function join(Project $project, Member $member, string $role): void
    {
        $membership = ProjectMember::create(['ProjectID' => $project->ID, 'MemberID' => $member->ID]);
        $membership->Role = $role;
        $membership->write();
    }

    private function createTicket(Project $project, Member $author): Ticket
    {
        $ticket = Ticket::create(['ProjectID' => $project->ID, 'Summary' => 'Needle', 'AuthorID' => $author->ID]);
        $ticket->write();

        return $ticket;
    }
}
