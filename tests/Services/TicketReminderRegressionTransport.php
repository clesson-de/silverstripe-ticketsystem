<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Tests\Services;

use Clesson\TicketSystem\Interfaces\NotificationServiceInterface;
use Closure;
use SilverStripe\Dev\TestOnly;
use SilverStripe\Security\Member;

/**
 * In-memory provider loaded after the Silverstripe test kernel initializes its class manifest.
 *
 * @package Clesson\TicketSystem
 * @subpackage Tests
 */
class TicketReminderRegressionTransport implements NotificationServiceInterface, TestOnly
{
    /**
     * Optional observer for each accepted handoff.
     *
     * @var Closure(Member, string): void|null
     */
    public ?Closure $onSend = null;

    /**
     * Observes informational delivery without contacting any external provider.
     *
     * @param array<Member> $recipients
     */
    public function sendInfo(array $recipients, string $subject, string $body): void
    {
        foreach ($recipients as $recipient) {
            ($this->onSend)?->__invoke($recipient, $body);
        }
    }

    /**
     * Uses the same inert observation path for warnings.
     *
     * @param array<Member> $recipients
     */
    public function sendWarning(array $recipients, string $subject, string $body): void
    {
        $this->sendInfo($recipients, $subject, $body);
    }
}
