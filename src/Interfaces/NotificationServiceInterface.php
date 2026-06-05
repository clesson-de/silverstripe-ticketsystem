<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Interfaces;

use SilverStripe\Security\Member;

/**
 * Interface for notification services in the ticket system.
 *
 * Implementations may send notifications via email, Slack, push notifications, etc.
 * Message templates support the following placeholders (resolved per recipient):
 * - {name}      — full name of the recipient Member
 * - {firstname} — first name of the recipient Member
 * - {surname}   — surname of the recipient Member
 *
 * @package Clesson\TicketSystem
 * @subpackage Interfaces
 */
interface NotificationServiceInterface
{
    /**
     * Sends an informational notification to the given recipients.
     *
     * @param array<Member> $recipients List of Member objects to notify
     * @param string $subject Short subject line (may contain placeholders)
     * @param string $body Detailed message body (may contain placeholders)
     * @return void
     */
    public function sendInfo(array $recipients, string $subject, string $body): void;

    /**
     * Sends a warning notification to the given recipients.
     *
     * @param array<Member> $recipients List of Member objects to notify
     * @param string $subject Short subject line (may contain placeholders)
     * @param string $body Detailed message body (may contain placeholders)
     * @return void
     */
    public function sendWarning(array $recipients, string $subject, string $body): void;
}

