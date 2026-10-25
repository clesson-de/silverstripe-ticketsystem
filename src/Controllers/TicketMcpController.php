<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Controller;

use Clesson\TicketSystem\Service\TicketMcpAuthentication;
use Clesson\TicketSystem\Service\TicketMcpServer;
use Mcp\Server\Session\FileSessionStore;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Environment;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;
use Throwable;

/**
 * Protected Streamable HTTP adapter; all MCP protocol handling belongs to the SDK.
 *
 * Browser login, administrator status and MCP session IDs never replace bearer auth.
 *
 * @package Clesson\TicketSystem
 * @subpackage Controller
 */
class TicketMcpController extends Controller
{
    /** Only the root endpoint is exposed. */
    private static array $allowed_actions = ['index'];

    /** Exact public hostnames, without ports; no wildcard defaults. */
    private static array $allowed_hosts = [];

    /** Private persistent session storage, provisioned outside the public folder. */
    public const SESSION_PATH_ENV = 'SS_TICKET_MCP_SESSION_PATH';

    /**
     * Handles /ticketsystem-mcp using the official SDK and restores the caller in all cases.
     *
     * URL example: https://tickets.example.com/ticketsystem-mcp
     */
    public function index(HTTPRequest $request): HTTPResponse
    {
        $member = (new TicketMcpAuthentication())->authenticate($request);
        $previous = Security::getCurrentUser();
        try {
            Security::setCurrentUser($member);
            return $this->dispatchMcp($request, $member);
        } catch (Throwable $exception) {
            Injector::inst()->get(LoggerInterface::class)->error(
                'Ticket MCP request failed.', ['exception_class' => get_class($exception)]
            );
            return $this->unavailableResponse();
        } finally {
            Security::setCurrentUser($previous);
        }
    }

    /**
     * Shares sessions across PHP requests, separated by the configured integration identity.
     */
    private function dispatchMcp(HTTPRequest $request, Member $member): HTTPResponse
    {
        $factory = new Psr17Factory();
        $hosts = $this->config()->get('allowed_hosts');
        if (!$hosts || in_array('*', $hosts, true)) {
            throw new RuntimeException('Configure exact MCP allowed hosts.');
        }
        $store = new FileSessionStore($this->sessionDirectory() . '/' . (int) $member->ID);
        $transport = new StreamableHttpTransport(
            $this->psrRequest($request, $factory), $factory, $factory,
            middleware: [new CorsMiddleware(), new DnsRebindingProtectionMiddleware($hosts)]
        );
        return $this->silverstripeResponse(TicketMcpServer::build($member, $store)->run($transport));
    }

    /**
     * Adapts only transport headers; the bearer secret never enters the SDK or its session store.
     */
    private function psrRequest(HTTPRequest $request, Psr17Factory $factory): ServerRequestInterface
    {
        $uri = $request->getScheme() . '://' . $request->getHost() . '/ticketsystem-mcp';
        $psr = $factory->createServerRequest($request->httpMethod(), $uri);
        foreach ($request->getHeaders() as $name => $value) {
            if (!in_array(strtolower($name), ['authorization', 'cookie'], true)) {
                $psr = $psr->withHeader($name, $value);
            }
        }
        return $psr->withBody($factory->createStream((string) $request->getBody()));
    }

    /**
     * Requires an existing private directory and refuses paths inside the document root.
     */
    private function sessionDirectory(): string
    {
        $configured = Environment::getEnv(self::SESSION_PATH_ENV);
        $path = is_string($configured) && $configured !== '' ? realpath($configured) : false;
        $public = realpath(Director::publicFolder());
        if ($path === false || !is_dir($path) || !is_writable($path) || $public === false
            || $path === $public || str_starts_with($path . '/', $public . '/')
        ) {
            throw new RuntimeException('Configure a writable private MCP session directory.');
        }
        return $path;
    }

    /**
     * Preserves SDK JSON/SSE bodies, statuses and session/protocol headers without emitting output.
     */
    private function silverstripeResponse(ResponseInterface $response): HTTPResponse
    {
        $result = HTTPResponse::create((string) $response->getBody(), $response->getStatusCode());
        foreach ($response->getHeaders() as $name => $values) {
            $result->addHeader($name, implode(', ', $values));
        }
        $result->addHeader('Cache-Control', 'no-store');
        $result->addHeader('X-Content-Type-Options', 'nosniff');
        return $result;
    }

    /**
     * Does not disclose configuration paths, headers, credentials or internal exception messages.
     */
    private function unavailableResponse(): HTTPResponse
    {
        $body = json_encode(['error' => _t(
            __CLASS__ . '.UNAVAILABLE', 'The ticket MCP endpoint is unavailable.'
        )], JSON_THROW_ON_ERROR);
        $response = HTTPResponse::create($body, 503);
        $response->addHeader('Content-Type', 'application/json; charset=utf-8');
        $response->addHeader('Cache-Control', 'no-store');
        return $response;
    }
}
