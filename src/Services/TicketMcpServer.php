<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\TicketPriority;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Constant\TicketType;
use Mcp\Server\Builder;
use Mcp\Server\Server;
use Mcp\Server\Session\SessionStoreInterface;
use SilverStripe\Security\Member;

/**
 * Registers the complete ticket MCP surface explicitly, without discovery.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
class TicketMcpServer
{
    /**
     * Builds an SDK server bound exclusively to the supplied integration member.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    public static function build(Member $member, SessionStoreInterface $store): Server
    {
        $service = new TicketMcpService($member);
        $builder = Server::builder()->setServerInfo('silverstripe-ticketsystem', '1.0.0')->setSession($store);
        self::registerReads($builder, $service);
        self::registerWrites($builder, $service);
        return $builder->build();
    }

    /**
     * Registers read-only tools with explicit argument names matching service parameters.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private static function registerReads(Builder $builder, TicketMcpService $service): void
    {
        $builder->addTool(
            handler: [$service, 'listProjects'], name: 'list_projects',
            description: _t(__CLASS__ . '.LIST_PROJECTS', 'List accessible projects with bounded pagination.'),
            inputSchema: self::objectSchema(self::paginationSchema())
        );
        $builder->addTool(
            handler: [$service, 'listTickets'], name: 'list_tickets',
            description: _t(__CLASS__ . '.LIST_TICKETS', 'Search accessible tickets with bounded pagination.'),
            inputSchema: self::listSchema()
        );
        $builder->addTool(
            handler: [$service, 'getTicket'], name: 'get_ticket',
            description: _t(__CLASS__ . '.GET_TICKET', 'Read a ticket with paginated comments, including archived tickets.'),
            inputSchema: self::objectSchema([
                'ticketId' => self::idSchema(),
                'commentsLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => TicketMcpService::MAX_LIMIT, 'default' => 100],
                'commentsOffset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
            ], ['ticketId'])
        );
    }

    /**
     * Registers creation and update tools with nested object schemas, not array schemas.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private static function registerWrites(Builder $builder, TicketMcpService $service): void
    {
        $builder->addTool(
            handler: [$service, 'createTicket'], name: 'create_ticket',
            description: _t(__CLASS__ . '.CREATE_TICKET', 'Create a ticket in an accessible project.'),
            inputSchema: self::objectSchema([
                'projectId' => self::idSchema(), 'fields' => self::fieldsSchema(true),
            ], ['projectId', 'fields'])
        );
        $builder->addTool(
            handler: [$service, 'updateTicket'], name: 'update_ticket',
            description: _t(__CLASS__ . '.UPDATE_TICKET', 'Update allowed ticket fields without changing its project.'),
            inputSchema: self::objectSchema([
                'ticketId' => self::idSchema(), 'fields' => self::fieldsSchema(),
            ], ['ticketId', 'fields'])
        );
        self::registerCommentAndAssignment($builder, $service);
    }

    /**
     * Registers comment and assignment tools; zero is the explicit unassignment value.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private static function registerCommentAndAssignment(Builder $builder, TicketMcpService $service): void
    {
        $builder->addTool(
            handler: [$service, 'addComment'], name: 'add_comment',
            description: _t(__CLASS__ . '.ADD_COMMENT', 'Add a comment to a non-archived ticket. It is internal unless customerVisible is true.'),
            inputSchema: self::objectSchema([
                'ticketId' => self::idSchema(), 'comment' => self::textSchema(TicketMcpService::MAX_TEXT_LENGTH, 1),
                'customerVisible' => ['type' => 'boolean', 'default' => false],
            ], ['ticketId', 'comment'])
        );
        $builder->addTool(
            handler: [$service, 'assignTicket'], name: 'assign_ticket',
            description: _t(__CLASS__ . '.ASSIGN_TICKET', 'Assign a project member to a ticket, or use memberId 0 to unassign.'),
            inputSchema: self::objectSchema([
                'ticketId' => self::idSchema(), 'memberId' => ['type' => 'integer', 'minimum' => 0],
            ], ['ticketId', 'memberId'])
        );
    }

    /**
     * Describes optional project filtering, literal search and bounded pagination.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private static function listSchema(): array
    {
        return self::objectSchema([
            'projectId' => self::idSchema(),
            'search' => self::textSchema(TicketMcpService::MAX_SUMMARY_LENGTH),
        ] + self::paginationSchema());
    }

    /**
     * Describes the shared project and ticket page limits.
     */
    private static function paginationSchema(): array
    {
        return [
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => TicketMcpService::MAX_LIMIT, 'default' => 50],
            'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
        ];
    }

    /**
     * Restricts nested fields to the same allowlist enforced by the domain service.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private static function fieldsSchema(bool $creating = false): array
    {
        $definitions = [
            'Summary' => self::textSchema(TicketMcpService::MAX_SUMMARY_LENGTH, 1),
            'Description' => self::textSchema(TicketMcpService::MAX_TEXT_LENGTH),
            'Status' => ['type' => 'string', 'enum' => array_keys(TicketStatus::options())],
            'Priority' => ['type' => 'string', 'enum' => array_keys(TicketPriority::options())],
            'TicketType' => ['type' => 'string', 'enum' => array_keys(TicketType::options())],
            'StartDate' => self::dateSchema(), 'DueDate' => self::dateSchema(),
            'OriginalEstimate' => self::textSchema(TicketMcpService::MAX_ESTIMATE_LENGTH),
        ];
        return self::objectSchema(
            array_intersect_key($definitions, array_flip(TicketMcpService::ALLOWED_FIELDS)),
            $creating ? ['Summary'] : []
        );
    }

    /**
     * Creates closed object schemas; an empty properties map must encode as an object.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private static function objectSchema(array $properties, array $required = []): array
    {
        return [
            'type' => 'object', 'properties' => $properties ?: (object) [],
            'required' => $required, 'additionalProperties' => false,
        ];
    }

    /**
     * Defines a positive persisted record identifier.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private static function idSchema(): array
    {
        return ['type' => 'integer', 'minimum' => 1];
    }

    /**
     * Defines a bounded UTF-8 text argument.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private static function textSchema(int $maximum, int $minimum = 0): array
    {
        return ['type' => 'string', 'minLength' => $minimum, 'maxLength' => $maximum];
    }

    /**
     * Allows ISO dates and explicit clearing; calendar validity is checked by the service.
     *
     * @package Clesson\TicketSystem
     * @subpackage Service
     */
    private static function dateSchema(): array
    {
        return ['type' => ['string', 'null'], 'pattern' => '^(?:[0-9]{4}-[0-9]{2}-[0-9]{2})?$'];
    }
}
