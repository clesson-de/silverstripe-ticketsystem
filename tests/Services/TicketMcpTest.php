<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Tests\Services;

use Clesson\TicketSystem\Constant\ProjectRole;
use Clesson\TicketSystem\Constant\TicketPermission;
use Clesson\TicketSystem\Constant\TicketPriority;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Constant\TicketType;
use Clesson\TicketSystem\Controller\TicketMcpController;
use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketComment;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use Clesson\TicketSystem\Service\TicketMcpAuthentication;
use Clesson\TicketSystem\Service\TicketMcpService;
use Mcp\Server\Exception\ToolCallException;
use Mcp\Server\Session\FileSessionLock;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\HTTPResponse_Exception;
use SilverStripe\Core\Environment;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;

/**
 * Exercises the real SDK transport and the integration identity's domain boundaries.
 *
 * @package Clesson\TicketSystem
 * @subpackage Tests
 */
class TicketMcpTest extends SapphireTest
{
    protected $usesDatabase = true;

    private const PROTOCOL = '2025-03-26';
    private const ACCEPT = 'application/json, text/event-stream';

    private Member $admin;
    private Member $user;
    private Member $outsider;
    private Member $assignee;
    private Member $unprivileged;
    private Project $project;
    private Project $otherProject;
    private Ticket $ticket;
    private Ticket $otherTicket;
    private ?Member $previousUser;
    private array $previousEnvironment = [];
    private string $token;
    private string $sessionPath;
    private ?string $sessionId = null;
    private array $sessionFiles = [];
    private int $requestId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousUser = Security::getCurrentUser();
        foreach ([
            TicketMcpAuthentication::TOKEN_ENV,
            TicketMcpAuthentication::MEMBER_ENV,
            TicketMcpController::SESSION_PATH_ENV,
        ] as $name) {
            $this->previousEnvironment[$name] = Environment::getEnv($name);
        }
        $this->token = bin2hex(random_bytes(32));
        $this->sessionPath = sys_get_temp_dir() . '/ticket-mcp-test-' . bin2hex(random_bytes(12));
        $this->assertTrue(mkdir($this->sessionPath, 0700));
        Environment::setEnv(TicketMcpAuthentication::TOKEN_ENV, $this->token);
        Environment::setEnv(TicketMcpController::SESSION_PATH_ENV, $this->sessionPath);
        TicketMcpController::config()->set('allowed_hosts', ['localhost']);

        $this->logInWithPermission('ADMIN');
        $this->admin = Security::getCurrentUser();
        $config = TicketSystemConfig::currentRecord();
        $config->NotificationService = '';
        $config->write();

        $group = Group::create(['Title' => 'MCP ticket users']);
        $group->write();
        Permission::grant((int) $group->ID, TicketPermission::USER);
        $this->user = $this->member('mcp-user@example.test', $group);
        $this->outsider = $this->member('mcp-outsider@example.test', $group);
        $this->assignee = $this->member('mcp-assignee@example.test', $group);
        $this->unprivileged = $this->member('mcp-no-permission@example.test');
        Permission::reset();
        Environment::setEnv(TicketMcpAuthentication::MEMBER_ENV, $this->user->Email);

        $this->project = $this->project('MCP visible', 'MCP');
        $this->otherProject = $this->project('MCP hidden', 'HID');
        $this->membership($this->project, $this->user);
        $this->membership($this->project, $this->assignee);
        $this->membership($this->project, $this->unprivileged);
        $this->membership($this->otherProject, $this->outsider);
        $this->ticket = $this->ticket($this->project, 'Needle visible');
        $this->otherTicket = $this->ticket($this->otherProject, 'Needle hidden');
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->previousEnvironment as $name => $value) {
                Environment::setEnv($name, $value);
            }
            Security::setCurrentUser($this->previousUser);
            // Only paths derived from session IDs returned to this test are removed.
            foreach ($this->sessionFiles as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            if (isset($this->user, $this->sessionPath)) {
                $directory = $this->sessionPath . '/' . (int) $this->user->ID;
                if (is_dir($directory)) {
                    rmdir($directory);
                }
            }
            if (isset($this->sessionPath) && is_dir($this->sessionPath)) {
                rmdir($this->sessionPath);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function testBrowserAdministratorCannotReplaceBearerAuthentication(): void
    {
        foreach (['', 'Bearer ' . bin2hex(random_bytes(32))] as $authorization) {
            $response = $this->http('{}', $authorization);
            $this->assertSame(401, $response->getStatusCode());
            $this->assertSame('Bearer realm="ticketsystem-mcp"', $response->getHeader('WWW-Authenticate'));
            $this->assertSame('no-store', $response->getHeader('Cache-Control'));
            $this->assertSame($this->admin, Security::getCurrentUser());
        }
        $this->initialize();
        $response = $this->http('{}', '');
        $this->assertSame(401, $response->getStatusCode(), 'An SDK session must not replace bearer authentication.');
    }

    public function testIntegrationIdentityMustBeConfiguredNonAdministrativeTicketUser(): void
    {
        $ticketAdmins = Group::create(['Title' => 'MCP forbidden ticket administrators']);
        $ticketAdmins->write();
        Permission::grant((int) $ticketAdmins->ID, TicketPermission::ADMIN);
        Permission::grant((int) $ticketAdmins->ID, TicketPermission::USER);
        $ticketAdmin = $this->member('mcp-ticket-admin@example.test', $ticketAdmins);
        Permission::reset();

        foreach ([null, '', 'missing@example.test', $this->unprivileged->Email, $this->admin->Email, $ticketAdmin->Email] as $email) {
            Environment::setEnv(TicketMcpAuthentication::MEMBER_ENV, $email);
            $response = $this->http('{}');
            $this->assertSame(403, $response->getStatusCode(), (string) $email);
            $this->assertNull($response->getHeader('WWW-Authenticate'));
            $this->assertSame($this->admin, Security::getCurrentUser());
        }
    }

    public function testRotatedTokenAndRevokedMembershipApplyToAnExistingSession(): void
    {
        $this->initialize();
        $oldToken = $this->token;
        $this->token = bin2hex(random_bytes(32));
        Environment::setEnv(TicketMcpAuthentication::TOKEN_ENV, $this->token);
        $this->assertSame(401, $this->http('{}', 'Bearer ' . $oldToken)->getStatusCode());
        $this->assertCount(1, $this->call('list_projects'));
        $membership = ProjectMember::get()->filter([
            'ProjectID' => $this->project->ID, 'MemberID' => $this->user->ID,
        ])->first();
        $membership->delete();
        $this->assertSame([], $this->call('list_projects'));
        $this->assertSame([], $this->call('list_tickets'));
        $this->assertToolDenied('get_ticket', ['ticketId' => (int) $this->ticket->ID]);
        $this->assertSame($this->admin, Security::getCurrentUser());
    }

    public function testDirectServiceRejectsNonIntegrationIdentitiesAndRestoresCaller(): void
    {
        foreach ([$this->admin, $this->unprivileged, Member::create()] as $member) {
            $service = new TicketMcpService($member);
            $this->assertServiceError(fn () => $service->listProjects(), _t(
                TicketMcpService::class . '.INVALID_MEMBER',
                'The integration member must be a persisted, non-administrative ticket user.'
            ));
            $this->assertSame($this->admin, Security::getCurrentUser());
        }
    }

    public function testSdkRejectsUnapprovedHostsAndCrossOriginRequests(): void
    {
        foreach ([
            ['Host' => 'unapproved.example.test'],
            ['Host' => 'localhost', 'Origin' => 'https://unapproved.example.test'],
        ] as $headers) {
            $request = new HTTPRequest('POST', 'ticketsystem-mcp', [], [], '{}');
            $request->setScheme('https');
            $request->addHeader('Authorization', 'Bearer ' . $this->token);
            foreach ($headers as $name => $value) {
                $request->addHeader($name, $value);
            }
            $response = TicketMcpController::create()->index($request);
            $this->assertSame(403, $response->getStatusCode());
            $this->assertSame($this->admin, Security::getCurrentUser());
        }
    }

    public function testHttpsAndCompletePrivateConfigurationAreRequired(): void
    {
        $this->assertSame(403, $this->http('{}', null, 'http')->getStatusCode());
        foreach ([null, '', 'too-short'] as $token) {
            Environment::setEnv(TicketMcpAuthentication::TOKEN_ENV, $token);
            $this->assertSame(503, $this->http('{}')->getStatusCode());
        }
        Environment::setEnv(TicketMcpAuthentication::TOKEN_ENV, $this->token);
        foreach ([null, $this->sessionPath . '/missing', Director::publicFolder()] as $path) {
            Environment::setEnv(TicketMcpController::SESSION_PATH_ENV, $path);
            $response = $this->http('{}');
            $this->assertSame(503, $response->getStatusCode());
            $this->assertStringNotContainsString($this->sessionPath, $response->getBody());
            $this->assertStringNotContainsString($this->token, $response->getBody());
            $this->assertSame($this->admin, Security::getCurrentUser());
        }
        Environment::setEnv(TicketMcpController::SESSION_PATH_ENV, $this->sessionPath);
        foreach ([[], ['*']] as $hosts) {
            TicketMcpController::config()->set('allowed_hosts', $hosts);
            $this->assertSame(503, $this->http('{}')->getStatusCode());
        }
    }

    public function testSdkHandshakeAndClosedToolSchemasPersistAcrossFreshControllers(): void
    {
        $this->initialize();
        $tools = $this->rpc('tools/list')['result']['tools'];
        $this->assertEqualsCanonicalizing([
            'list_projects', 'list_tickets', 'get_ticket', 'create_ticket',
            'update_ticket', 'add_comment', 'assign_ticket',
        ], array_column($tools, 'name'));
        $indexed = array_column($tools, null, 'name');
        foreach ($tools as $tool) {
            $this->assertFalse($tool['inputSchema']['additionalProperties']);
        }
        foreach (['create_ticket', 'update_ticket'] as $name) {
            $schema = $indexed[$name]['inputSchema']['properties']['fields'];
            $this->assertSame('object', $schema['type']);
            $this->assertFalse($schema['additionalProperties']);
            $this->assertSame(TicketMcpService::ALLOWED_FIELDS, array_keys($schema['properties']));
        }
        $this->assertSame(100, $indexed['list_tickets']['inputSchema']['properties']['limit']['maximum']);
        $this->assertSame([[
            'id' => (int) $this->project->ID, 'name' => $this->project->Name, 'key' => $this->project->Key,
        ]], $this->call('list_projects'));
        $this->assertSame($this->admin, Security::getCurrentUser());
    }

    public function testConfiguredDirectorRouteDispatchesAuthenticatedSdkRequests(): void
    {
        $this->initialize();
        $variables = Environment::getVariables();
        $httpsVariables = $variables;
        $httpsVariables['_SERVER']['HTTPS'] = 'on';
        Environment::setVariables($httpsVariables);
        try {
            $id = ++$this->requestId;
            $response = Director::test(
                'https://localhost/ticketsystem-mcp',
                [],
                [],
                'POST',
                json_encode(['jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/list'], JSON_THROW_ON_ERROR),
                [
                    'Host' => 'localhost', 'Accept' => self::ACCEPT, 'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $this->token,
                    'Mcp-Session-Id' => $this->sessionId, 'MCP-Protocol-Version' => self::PROTOCOL,
                ]
            );
            $this->assertSame(200, $response->getStatusCode(), $response->getBody());
            $message = $this->message($response, $id);
            $this->assertSame($id, $message['id']);
            $this->assertCount(7, $message['result']['tools']);
        } finally {
            Environment::setVariables($variables);
        }
    }

    public function testHiddenProjectsAndTicketsCannotBeReadSearchedCreatedOrMutated(): void
    {
        $this->initialize();
        $tickets = $this->call('list_tickets', ['search' => 'Needle']);
        $this->assertSame([(int) $this->ticket->ID], array_column($tickets, 'id'));
        $this->assertSame([], $this->call('list_tickets', ['search' => 'Needle hidden']));
        $before = Ticket::get()->count();
        foreach ([
            ['list_tickets', ['projectId' => (int) $this->otherProject->ID]],
            ['get_ticket', ['ticketId' => (int) $this->otherTicket->ID]],
            ['get_ticket', ['ticketId' => PHP_INT_MAX]],
            ['create_ticket', ['projectId' => (int) $this->otherProject->ID, 'fields' => ['Summary' => 'Forbidden']]],
            ['update_ticket', ['ticketId' => (int) $this->otherTicket->ID, 'fields' => ['Summary' => 'Forbidden']]],
            ['add_comment', ['ticketId' => (int) $this->otherTicket->ID, 'comment' => 'Forbidden']],
            ['assign_ticket', ['ticketId' => (int) $this->otherTicket->ID, 'memberId' => (int) $this->outsider->ID]],
        ] as [$tool, $arguments]) {
            $this->assertToolDenied($tool, $arguments);
        }
        $this->assertSame($before, Ticket::get()->count());
        $hidden = Ticket::get()->byID($this->otherTicket->ID);
        $this->assertSame('Needle hidden', $hidden->Summary);
        $this->assertSame(0, (int) $hidden->AssigneeID);
        $this->assertSame(0, $hidden->Comments()->count());
    }

    public function testCreateReadUpdateCommentAssignAndUnassignUseIntegrationAuthorship(): void
    {
        $this->initialize();
        $created = $this->call('create_ticket', [
            'projectId' => (int) $this->project->ID, 'fields' => ['Summary' => 'SDK created'],
        ]);
        $id = $created['id'];
        $this->assertSame((int) $this->user->ID, $created['authorId']);
        $this->assertMatchesRegularExpression('/^MCP-[0-9]+$/', $created['ticketNumber']);
        $fields = [
            'Summary' => 'SDK updated', 'Description' => 'Description from MCP',
            'Status' => TicketStatus::IN_PROGRESS, 'Priority' => TicketPriority::HIGH,
            'TicketType' => TicketType::BUG, 'StartDate' => '2026-10-21',
            'DueDate' => '2026-10-28', 'OriginalEstimate' => '1d 2h 15m',
        ];
        $updated = $this->call('update_ticket', ['ticketId' => $id, 'fields' => $fields]);
        foreach ($fields as $field => $value) {
            $this->assertSame($value, $updated[$field], $field);
            $this->assertSame($value, Ticket::get()->byID($id)->getField($field), $field);
        }
        $this->assertSame(615, (int) Ticket::get()->byID($id)->OriginalEstimateMinutes);
        $comment = $this->call('add_comment', ['ticketId' => $id, 'comment' => 'SDK comment']);
        $this->assertSame((int) $this->user->ID, $comment['authorId']);
        $this->assertSame(0, $comment['parentCommentId']);
        $this->assertSame($id, (int) TicketComment::get()->byID($comment['id'])->TicketID);
        $read = $this->call('get_ticket', ['ticketId' => $id]);
        $this->assertSame([$comment], $read['comments']);
        $this->assertSame($created['ticketNumber'], $read['ticketNumber']);
        $assigned = $this->call('assign_ticket', ['ticketId' => $id, 'memberId' => (int) $this->assignee->ID]);
        $this->assertSame((int) $this->assignee->ID, $assigned['assigneeId']);
        $this->assertSame((int) $this->assignee->ID, (int) Ticket::get()->byID($id)->AssigneeID);
        $unassigned = $this->call('assign_ticket', ['ticketId' => $id, 'memberId' => 0]);
        $this->assertSame(0, $unassigned['assigneeId']);
        $this->assertSame(0, (int) Ticket::get()->byID($id)->AssigneeID);
        $cleared = $this->call('update_ticket', [
            'ticketId' => $id, 'fields' => ['StartDate' => null, 'DueDate' => '', 'OriginalEstimate' => ''],
        ]);
        $this->assertEmpty($cleared['StartDate']);
        $this->assertEmpty($cleared['DueDate']);
        $this->assertSame(0, (int) Ticket::get()->byID($id)->OriginalEstimateMinutes);
        $this->assertSame($this->admin, Security::getCurrentUser());
    }

    public function testAssigneeMustHaveBothProjectMembershipAndTicketPermission(): void
    {
        $this->initialize();
        foreach ([$this->outsider->ID, $this->unprivileged->ID, PHP_INT_MAX] as $id) {
            $this->assertToolDenied('assign_ticket', [
                'ticketId' => (int) $this->ticket->ID, 'memberId' => (int) $id,
            ]);
            $this->assertSame(0, (int) Ticket::get()->byID($this->ticket->ID)->AssigneeID);
        }
    }

    public function testProjectAndProtectedFieldsCannotBeForgedInServiceOrSchema(): void
    {
        $this->initialize();
        $service = new TicketMcpService($this->user);
        foreach ([
            'ProjectID' => (int) $this->otherProject->ID,
            'AuthorID' => (int) $this->admin->ID,
            'AssigneeID' => (int) $this->outsider->ID,
            'TicketNumber' => 'FORGED-1',
            'ArchivedAt' => '2026-10-21 12:00:00',
            'OriginalEstimateMinutes' => 1,
        ] as $field => $value) {
            $fields = ['Summary' => 'Must not persist', $field => $value];
            $this->assertServiceError(
                fn () => $service->updateTicket((int) $this->ticket->ID, $fields),
                $this->invalidInput()
            );
            $this->assertSchemaError('update_ticket', ['ticketId' => (int) $this->ticket->ID, 'fields' => $fields]);
            $this->assertSchemaError('create_ticket', ['projectId' => (int) $this->project->ID, 'fields' => $fields]);
        }
        $this->assertSchemaError('update_ticket', [
            'ticketId' => (int) $this->ticket->ID,
            'projectId' => (int) $this->otherProject->ID, 'fields' => ['Summary' => 'Must not persist'],
        ]);
        $saved = Ticket::get()->byID($this->ticket->ID);
        $this->assertSame((int) $this->project->ID, (int) $saved->ProjectID);
        $this->assertSame('Needle visible', $saved->Summary);
        $this->assertSame((int) $this->admin->ID, (int) $saved->AuthorID);
        $this->assertSame(2, Ticket::get()->count());
    }

    public function testArchivedTicketsRemainReadableButCannotBeMutated(): void
    {
        $this->ticket->ArchivedAt = '2026-10-20 12:00:00';
        $this->ticket->write();
        $this->initialize();
        $read = $this->call('get_ticket', ['ticketId' => (int) $this->ticket->ID]);
        $this->assertSame('2026-10-20 12:00:00', $read['archivedAt']);
        foreach ([
            ['update_ticket', ['fields' => ['Summary' => 'Forbidden']]],
            ['add_comment', ['comment' => 'Forbidden']],
            ['assign_ticket', ['memberId' => (int) $this->assignee->ID]],
        ] as [$tool, $arguments]) {
            $this->assertToolDenied($tool, ['ticketId' => (int) $this->ticket->ID] + $arguments);
        }
        $this->assertSame('Needle visible', Ticket::get()->byID($this->ticket->ID)->Summary);
        $this->assertSame(0, $this->ticket->Comments()->count());
        $this->assertSame(0, (int) Ticket::get()->byID($this->ticket->ID)->AssigneeID);
    }

    public function testClosingRequiresAuthorshipOrProjectLeadershipNotBrowserAdmin(): void
    {
        $this->initialize();
        $this->assertToolDenied('update_ticket', [
            'ticketId' => (int) $this->ticket->ID, 'fields' => ['Status' => TicketStatus::CLOSED],
        ]);
        $this->assertSame(TicketStatus::OPEN, Ticket::get()->byID($this->ticket->ID)->Status);
        $own = $this->call('create_ticket', [
            'projectId' => (int) $this->project->ID, 'fields' => ['Summary' => 'Own ticket'],
        ]);
        $closed = $this->call('update_ticket', ['ticketId' => $own['id'], 'fields' => ['Status' => TicketStatus::CLOSED]]);
        $this->assertSame(TicketStatus::CLOSED, $closed['Status']);
        $membership = ProjectMember::get()->filter([
            'ProjectID' => $this->project->ID, 'MemberID' => $this->user->ID,
        ])->first();
        $membership->Role = ProjectRole::PROJECT_LEAD;
        $membership->write();
        $closed = $this->call('update_ticket', [
            'ticketId' => (int) $this->ticket->ID, 'fields' => ['Status' => TicketStatus::CLOSED],
        ]);
        $this->assertSame(TicketStatus::CLOSED, $closed['Status']);
        $this->assertSame(TicketStatus::CLOSED, Ticket::get()->byID($this->ticket->ID)->Status);
    }

    public function testInvalidDomainValuesCannotPartiallyUpdateTicket(): void
    {
        $this->initialize();
        foreach ([
            ['StartDate' => '2026-02-30'],
            ['DueDate' => '2026-13-01'],
            ['OriginalEstimate' => '1h garbage'],
            ['OriginalEstimate' => '9999999999w'],
            ['Summary' => '   '],
        ] as $fields) {
            $arguments = ['ticketId' => (int) $this->ticket->ID, 'fields' => $fields + ['Description' => 'Must not persist']];
            $result = $this->toolResult('update_ticket', $arguments);
            $this->assertTrue($result['isError']);
            $this->assertSame($this->invalidInput(), $result['content'][0]['text']);
            $this->assertEmpty(Ticket::get()->byID($this->ticket->ID)->Description);
        }
        foreach ([
            ['Status' => 'not-a-status'], ['Summary' => ''], ['Priority' => 'unknown'],
            ['TicketType' => 'unknown'], ['StartDate' => 'tomorrow'], ['Description' => 123],
        ] as $fields) {
            $this->assertSchemaError('update_ticket', ['ticketId' => (int) $this->ticket->ID, 'fields' => $fields]);
        }
    }

    public function testModelValidationFailuresBecomeToolErrorsWithoutPersistingChanges(): void
    {
        $this->initialize();
        $before = Ticket::get()->count();
        // The existing model treats the falsey string "0" as a missing summary.
        $result = $this->toolResult('create_ticket', [
            'projectId' => (int) $this->project->ID, 'fields' => ['Summary' => '0'],
        ]);
        $this->assertTrue($result['isError']);
        $this->assertStringStartsWith(_t(
            TicketMcpService::class . '.VALIDATION_FAILED',
            'The submitted ticket data failed model validation.'
        ), $result['content'][0]['text']);
        $this->assertStringContainsString($this->ticket->fieldLabel('Summary'), $result['content'][0]['text']);
        $this->assertSame($before, Ticket::get()->count());
        $this->assertSame($this->admin, Security::getCurrentUser());
    }

    public function testSdkMalformedJsonUnknownMethodsAndSchemaFailuresHaveProtocolErrors(): void
    {
        $this->initialize();
        $response = $this->http('{');
        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame(-32700, $this->message($response)['error']['code']);
        $unknown = $this->rpc('tickets/does-not-exist');
        // The installed stateful SDK classifies unrecognised methods as invalid requests.
        $this->assertSame(-32600, $unknown['error']['code']);
        $this->assertSame('Unknown method "tickets/does-not-exist".', $unknown['error']['message']);
        $this->assertSchemaError('get_ticket', []);
        $this->assertSchemaError('get_ticket', ['ticketId' => '1']);
        $this->assertSchemaError('create_ticket', ['projectId' => (int) $this->project->ID, 'fields' => []]);
        $this->assertSchemaError('add_comment', ['ticketId' => (int) $this->ticket->ID, 'comment' => '']);
        $this->assertSchemaError('assign_ticket', ['ticketId' => (int) $this->ticket->ID, 'memberId' => -1]);
        $this->assertSame($this->admin, Security::getCurrentUser());
    }

    public function testPaginationIsScopedOrderedAndBoundedBeforeMaterialization(): void
    {
        $second = $this->ticket($this->project, 'Second visible');
        $this->initialize();
        $this->assertSame([(int) $second->ID], array_column(
            $this->call('list_tickets', ['limit' => 1, 'offset' => 1]), 'id'
        ));
        $this->assertSame([], $this->call('list_tickets', ['offset' => 2]));
        $this->assertCount(2, $this->call('list_tickets', ['limit' => 100]));
        $this->assertCount(1, $this->call('list_projects', ['limit' => 1]));
        $this->assertSame([], $this->call('list_projects', ['offset' => 1]));
        $service = new TicketMcpService($this->user);
        foreach ([[0, 0], [101, 0], [1, -1]] as [$limit, $offset]) {
            $this->assertSchemaError('list_tickets', ['limit' => $limit, 'offset' => $offset]);
            $this->assertSchemaError('list_projects', ['limit' => $limit, 'offset' => $offset]);
            $this->assertSchemaError('get_ticket', [
                'ticketId' => (int) $this->ticket->ID, 'commentsLimit' => $limit, 'commentsOffset' => $offset,
            ]);
            $this->assertServiceError(
                fn () => $service->listTickets(null, '', $limit, $offset),
                $this->invalidInput()
            );
        }
    }

    public function testSearchTreatsLikeMetacharactersAsLiteralAndKeepsProjectScope(): void
    {
        $expected = [];
        foreach (['%' => '100% complete', '_' => 'snake_case', '\\' => 'path\\leaf', '!' => 'bang!literal'] as $search => $summary) {
            $expected[$search] = (int) $this->ticket($this->project, $summary)->ID;
            $this->ticket($this->otherProject, $summary);
        }
        $this->initialize();
        foreach ($expected as $search => $id) {
            $this->assertSame([$id], array_column($this->call('list_tickets', ['search' => $search]), 'id'));
        }
        $this->assertSame([], $this->call('list_tickets', ['search' => "' OR 1=1 --"]));
    }

    public function testGetTicketPaginatesAllCommentsInChronologicalOrder(): void
    {
        $ids = [];
        for ($index = 0; $index < 101; $index++) {
            $comment = TicketComment::create([
                'TicketID' => $this->ticket->ID, 'AuthorID' => $this->admin->ID,
                'Comment' => 'Comment ' . $index, 'Created' => '2026-10-20 12:00:00',
            ]);
            $comment->write();
            $ids[] = (int) $comment->ID;
        }
        $this->initialize();
        $read = $this->call('get_ticket', ['ticketId' => (int) $this->ticket->ID]);
        $this->assertCount(100, $read['comments']);
        $this->assertSame(array_slice($ids, 0, 100), array_column($read['comments'], 'id'));
        $this->assertSame(101, $read['commentsTotal']);
        $this->assertSame(0, $read['commentsOffset']);
        $next = $this->call('get_ticket', ['ticketId' => (int) $this->ticket->ID, 'commentsOffset' => 100]);
        $this->assertSame([$ids[100]], array_column($next['comments'], 'id'));
        $this->assertSame(101, $next['commentsTotal']);
        $this->assertSame(100, $next['commentsOffset']);
    }

    public function testServiceAndControllerRestoreBothAdminAndAnonymousCallers(): void
    {
        $this->initialize();
        $service = new TicketMcpService($this->user);
        foreach ([$this->admin, null] as $previous) {
            Security::setCurrentUser($previous);
            $this->assertSame((int) $this->ticket->ID, $service->getTicket((int) $this->ticket->ID)['id']);
            $this->assertSame($previous, Security::getCurrentUser());
            $this->assertServiceError(fn () => $service->getTicket((int) $this->otherTicket->ID), $this->accessDenied());
            $this->assertSame($previous, Security::getCurrentUser());
            $this->call('get_ticket', ['ticketId' => (int) $this->ticket->ID]);
            $this->assertSame($previous, Security::getCurrentUser());
            $this->assertToolDenied('get_ticket', ['ticketId' => (int) $this->otherTicket->ID]);
            $this->assertSame($previous, Security::getCurrentUser());
            $this->assertSame(401, $this->http('{}', '')->getStatusCode());
            $this->assertSame($previous, Security::getCurrentUser());
            TicketMcpController::config()->set('allowed_hosts', []);
            $this->assertSame(503, $this->http('{}')->getStatusCode());
            $this->assertSame($previous, Security::getCurrentUser());
            TicketMcpController::config()->set('allowed_hosts', ['localhost']);
        }
    }

    /** Each HTTP call uses a new controller, but the SDK session is retained in headers. */
    private function http(string $body, ?string $authorization = null, string $scheme = 'https'): HTTPResponse
    {
        $request = new HTTPRequest('POST', 'ticketsystem-mcp', [], [], $body);
        $request->setScheme($scheme);
        $request->addHeader('Host', 'localhost');
        $request->addHeader('Accept', self::ACCEPT);
        $request->addHeader('Content-Type', 'application/json');
        $request->addHeader('Authorization', $authorization ?? 'Bearer ' . $this->token);
        if ($this->sessionId !== null) {
            $request->addHeader('Mcp-Session-Id', $this->sessionId);
            $request->addHeader('MCP-Protocol-Version', self::PROTOCOL);
        }
        try {
            return TicketMcpController::create()->index($request);
        } catch (HTTPResponse_Exception $exception) {
            return $exception->getResponse();
        }
    }

    private function initialize(): void
    {
        $response = $this->http(json_encode([
            'jsonrpc' => '2.0', 'id' => ++$this->requestId, 'method' => 'initialize',
            'params' => [
                'protocolVersion' => self::PROTOCOL, 'capabilities' => (object) [],
                'clientInfo' => ['name' => 'ticketsystem-phpunit', 'version' => '1.0.0'],
            ],
        ], JSON_THROW_ON_ERROR));
        $this->assertSame(200, $response->getStatusCode(), $response->getBody());
        $this->assertSame(self::PROTOCOL, $this->message($response)['result']['protocolVersion']);
        $this->sessionId = $response->getHeader('Mcp-Session-Id');
        $this->assertNotEmpty($this->sessionId);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/i', $this->sessionId);
        $file = $this->sessionPath . '/' . (int) $this->user->ID . '/' . $this->sessionId;
        $this->sessionFiles[] = $file;
        $this->sessionFiles[] = $file . FileSessionLock::FILE_SUFFIX;
        $this->assertFileExists($file);
        $this->assertStringNotContainsString($this->token, file_get_contents($file));
        $initialized = $this->http(json_encode([
            'jsonrpc' => '2.0', 'method' => 'notifications/initialized',
        ], JSON_THROW_ON_ERROR));
        $this->assertSame(202, $initialized->getStatusCode(), $initialized->getBody());
    }

    /** Accept both SDK JSON responses and SSE data frames, matching the requested RPC ID. */
    private function message(HTTPResponse $response, ?int $id = null): array
    {
        $body = $response->getBody();
        if (str_contains((string) $response->getHeader('Content-Type'), 'text/event-stream')) {
            foreach (preg_split('/\r?\n\r?\n/', trim($body)) as $frame) {
                $data = [];
                foreach (preg_split('/\r?\n/', $frame) as $line) {
                    if (str_starts_with($line, 'data:')) {
                        $data[] = ltrim(substr($line, 5), ' ');
                    }
                }
                if ($data) {
                    $message = json_decode(implode("\n", $data), true, 512, JSON_THROW_ON_ERROR);
                    if ($id === null || ($message['id'] ?? null) === $id) {
                        return $message;
                    }
                }
            }
            $this->fail('No matching JSON-RPC SSE frame: ' . $body);
        }
        return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    }

    private function rpc(string $method, array $params = []): array
    {
        $id = ++$this->requestId;
        $response = $this->http(json_encode([
            'jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params ?: (object) [],
        ], JSON_THROW_ON_ERROR));
        $this->assertSame(200, $response->getStatusCode(), $response->getBody());
        $this->assertSame('no-store', $response->getHeader('Cache-Control'));
        $message = $this->message($response, $id);
        $this->assertSame($id, $message['id']);
        $this->assertSame('2.0', $message['jsonrpc']);
        return $message;
    }

    private function toolResult(string $name, array $arguments): array
    {
        $message = $this->rpc('tools/call', ['name' => $name, 'arguments' => $arguments ?: (object) []]);
        $this->assertArrayNotHasKey('error', $message, json_encode($message));
        return $message['result'];
    }

    private function call(string $name, array $arguments = []): array
    {
        $result = $this->toolResult($name, $arguments);
        $this->assertFalse($result['isError'] ?? false, json_encode($result));
        $this->assertSame('text', $result['content'][0]['type']);
        return json_decode($result['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
    }

    private function assertToolDenied(string $name, array $arguments): void
    {
        $result = $this->toolResult($name, $arguments);
        $this->assertTrue($result['isError']);
        $this->assertSame($this->accessDenied(), $result['content'][0]['text']);
    }

    private function assertSchemaError(string $name, array $arguments): void
    {
        $message = $this->rpc('tools/call', ['name' => $name, 'arguments' => $arguments ?: (object) []]);
        $this->assertSame(-32602, $message['error']['code']);
        $this->assertStringStartsWith("Invalid parameters for tool '{$name}':", $message['error']['message']);
        $this->assertNotEmpty($message['error']['data']['validation_errors']);
    }

    private function assertServiceError(callable $operation, string $message): void
    {
        try {
            $operation();
            $this->fail('The service unexpectedly accepted a forbidden operation.');
        } catch (ToolCallException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
    }

    private function accessDenied(): string
    {
        return _t(TicketMcpService::class . '.ACCESS_DENIED', 'The requested record is unavailable or this operation is not permitted.');
    }

    private function invalidInput(): string
    {
        return _t(TicketMcpService::class . '.INVALID_INPUT', 'The supplied tool input is invalid.');
    }

    private function member(string $email, ?Group $group = null): Member
    {
        $member = Member::create(['Email' => $email, 'FirstName' => 'MCP test']);
        $member->write();
        if ($group) {
            $member->Groups()->add($group);
        }
        return $member;
    }

    private function project(string $name, string $key): Project
    {
        $project = Project::create(['Name' => $name, 'Key' => $key, 'Description' => 'MCP test project']);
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
            'ProjectID' => $project->ID, 'Summary' => $summary, 'AuthorID' => $this->admin->ID,
        ]);
        $ticket->write();
        return $ticket;
    }
}
