<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\TicketPermission;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\HTTPResponse_Exception;
use SilverStripe\Core\Environment;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;

/**
 * Authenticates bearer requests without borrowing a browser session's privileges.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
class TicketMcpAuthentication
{
    /** Environment-only bearer secret; never persisted in the ORM or SDK sessions. */
    public const TOKEN_ENV = 'SS_TICKET_MCP_TOKEN';

    /** Environment-only integration member email. */
    public const MEMBER_ENV = 'SS_TICKET_MCP_MEMBER_EMAIL';

    /**
     * Requires HTTPS and a configured token on every request, including session requests.
     */
    public function authenticate(HTTPRequest $request): Member
    {
        if ($request->getScheme() !== 'https') {
            $this->deny(403, _t(__CLASS__ . '.HTTPS_REQUIRED', 'HTTPS is required.'));
        }
        $secret = Environment::getEnv(self::TOKEN_ENV);
        if (!is_string($secret) || strlen($secret) < 32) {
            $this->deny(503, _t(__CLASS__ . '.UNAVAILABLE', 'The ticket MCP endpoint is not configured.'));
        }
        $header = (string) $request->getHeader('Authorization');
        if (preg_match('/\ABearer ([^\s]+)\z/i', $header, $matches) !== 1 || !hash_equals($secret, $matches[1])) {
            $this->deny(401, _t(__CLASS__ . '.UNAUTHORIZED', 'A valid bearer token is required.'));
        }
        return $this->integrationMember();
    }

    /**
     * Refuses missing, ambiguous or administrative identities rather than broadening access.
     */
    private function integrationMember(): Member
    {
        $email = Environment::getEnv(self::MEMBER_ENV);
        $members = is_string($email) && $email !== '' ? Member::get()->filter('Email', $email) : null;
        $member = $members && $members->count() === 1 ? $members->first() : null;
        if (!$member || TicketAccessPolicy::isAdministrator($member)
            || !Permission::check(TicketPermission::USER, 'any', $member)
        ) {
            $this->deny(403, _t(__CLASS__ . '.MEMBER_DENIED', 'The configured integration member is not permitted.'));
        }
        return $member;
    }

    /**
     * Emits HTTP authentication failures before entering the MCP protocol handler.
     */
    private function deny(int $status, string $message): never
    {
        $response = HTTPResponse::create(json_encode(['error' => $message], JSON_THROW_ON_ERROR), $status);
        $response->addHeader('Content-Type', 'application/json; charset=utf-8');
        $response->addHeader('Cache-Control', 'no-store');
        if ($status === 401) {
            $response->addHeader('WWW-Authenticate', 'Bearer realm="ticketsystem-mcp"');
        }
        throw new HTTPResponse_Exception($response, $status);
    }
}
