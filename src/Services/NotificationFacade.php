<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\TicketReminderOutcome;
use Clesson\TicketSystem\Interfaces\NotificationServiceInterface;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\i18n\i18n;
use SilverStripe\Security\Member;
use Throwable;

/**
 * Facade for the active notification service.
 *
 * Delegates all calls to the notification service selected in TicketSystemConfig.
 * If no service is configured, all calls are silently ignored (no-op).
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
class NotificationFacade implements NotificationServiceInterface
{
    use Injectable;

    /**
     * Cached resolved service instance.
     */
    private ?NotificationServiceInterface $resolvedService = null;

    /**
     * Whether resolution has been attempted.
     */
    private bool $resolved = false;

    /**
     * Sends an informational notification via the active service.
     *
     * @param array<Member> $recipients
     * @param string $subject
     * @param string $body
     * @return void
     */
    public function sendInfo(array $recipients, string $subject, string $body): void
    {
        $service = $this->resolveService();

        if ($service === null) {
            return;
        }

        $service->sendInfo($recipients, $subject, $body);
    }

    /**
     * Sends a warning notification via the active service.
     *
     * @param array<Member> $recipients
     * @param string $subject
     * @param string $body
     * @return void
     */
    public function sendWarning(array $recipients, string $subject, string $body): void
    {
        $service = $this->resolveService();

        if ($service === null) {
            return;
        }

        $service->sendWarning($recipients, $subject, $body);
    }

    /**
     * Sends an info notification per recipient in their CMS locale.
     *
     * The callable receives the Member and must return [subject, body].
     *
     * @param array<Member> $recipients
     * @param callable(Member): array{0: string, 1: string} $messageFactory
     * @return void
     */
    public function sendLocalizedInfo(array $recipients, callable $messageFactory): void
    {
        $this->sendLocalized($recipients, $messageFactory, 'sendInfo');
    }

    /**
     * Sends a warning notification per recipient in their CMS locale.
     *
     * The callable receives the Member and must return [subject, body].
     *
     * @param array<Member> $recipients
     * @param callable(Member): array{0: string, 1: string} $messageFactory
     * @return void
     */
    public function sendLocalizedWarning(array $recipients, callable $messageFactory): void
    {
        $this->sendLocalized($recipients, $messageFactory, 'sendWarning');
    }

    /**
     * Filters recipients before building a ticket-specific info message.
     *
     * @param Ticket $ticket
     * @param array<Member> $recipients
     * @param string|null $preference
     * @param callable(Member): array{0: string, 1: string} $messageFactory
     * @param Ticket|null $relatedTicket
     * @return void
     */
    public function sendTicketLocalizedInfo(
        Ticket $ticket,
        array $recipients,
        ?string $preference,
        callable $messageFactory,
        ?Ticket $relatedTicket = null
    ): void {
        $eligible = TicketNotificationPolicy::eligibleRecipients($ticket, $recipients, $preference, $relatedTicket);
        $this->sendLocalizedInfo($eligible, $messageFactory);
    }

    /**
     * Filters recipients before building a ticket-specific warning message.
     *
     * @param Ticket $ticket
     * @param array<Member> $recipients
     * @param string|null $preference
     * @param callable(Member): array{0: string, 1: string} $messageFactory
     * @param Ticket|null $relatedTicket
     * @return void
     */
    public function sendTicketLocalizedWarning(
        Ticket $ticket,
        array $recipients,
        ?string $preference,
        callable $messageFactory,
        ?Ticket $relatedTicket = null
    ): void {
        $eligible = TicketNotificationPolicy::eligibleRecipients($ticket, $recipients, $preference, $relatedTicket);
        $this->sendLocalizedWarning($eligible, $messageFactory);
    }

    /**
     * Dispatches one reminder after rechecking recipient access and preferences.
     *
     * A normal return from a legacy void provider represents an accepted handoff.
     *
     * @param Ticket $ticket
     * @param Member $recipient
     * @param string $preference
     * @param callable(Member): array{0: string, 1: string} $messageFactory
     * @param bool $warning
     * @param Ticket|null $relatedTicket
     * @return array{status: string, diagnostic: string}
     */
    public function dispatchReminder(
        Ticket $ticket,
        Member $recipient,
        string $preference,
        callable $messageFactory,
        bool $warning,
        ?Ticket $relatedTicket = null,
        array $additionalTicketChecks = []
    ): array {
        $eligible = TicketNotificationPolicy::eligibleRecipients(
            $ticket,
            [$recipient],
            $preference,
            $relatedTicket
        );
        if (!$eligible) {
            return $this->reminderResult(TicketReminderOutcome::SUPPRESSED, 'recipient no longer eligible');
        }
        foreach ($additionalTicketChecks as $check) {
            if (
                !isset($check['ticket'], $check['preference'])
                || !TicketNotificationPolicy::eligibleRecipients(
                    $check['ticket'],
                    [$recipient],
                    $check['preference']
                )
            ) {
                return $this->reminderResult(TicketReminderOutcome::SUPPRESSED, 'digest recipient no longer eligible');
            }
        }
        if (!filter_var((string) $recipient->Email, FILTER_VALIDATE_EMAIL)) {
            return $this->reminderResult(TicketReminderOutcome::FAILED, 'recipient email is missing or invalid');
        }
        $service = $this->resolveService();
        if ($service === null) {
            return $this->reminderResult(TicketReminderOutcome::FAILED, 'no notification provider is configured');
        }

        return $this->dispatchToProvider($service, $recipient, $messageFactory, $warning);
    }

    /**
     * Builds and sends the personalized reminder while always restoring locale.
     *
     * @param NotificationServiceInterface $service
     * @param Member $recipient
     * @param callable(Member): array{0: string, 1: string} $messageFactory
     * @param bool $warning
     * @return array{status: string, diagnostic: string}
     */
    private function dispatchToProvider(
        NotificationServiceInterface $service,
        Member $recipient,
        callable $messageFactory,
        bool $warning
    ): array {
        $originalLocale = i18n::get_locale();
        try {
            i18n::set_locale($recipient->Locale ?: $originalLocale);
            try {
                [$subject, $body] = $messageFactory($recipient);
            } catch (Throwable $exception) {
                return $this->reminderResult(TicketReminderOutcome::FAILED, $exception->getMessage());
            }
            try {
                $method = $warning ? 'sendWarning' : 'sendInfo';
                $service->{$method}([$recipient], $subject, $body);
                return $this->reminderResult(TicketReminderOutcome::SENT, '');
            } catch (Throwable $exception) {
                return $this->reminderResult(TicketReminderOutcome::UNKNOWN, $exception->getMessage());
            }
        } finally {
            i18n::set_locale($originalLocale);
        }
    }

    /**
     * Limits operator diagnostics to a bounded, single-line summary.
     *
     * @param string $status
     * @param string $diagnostic
     * @return array{status: string, diagnostic: string}
     */
    private function reminderResult(string $status, string $diagnostic): array
    {
        $diagnostic = preg_replace('/[\r\n\t]+/', ' ', $diagnostic) ?? '';
        return [
            'status' => $status,
            'diagnostic' => mb_substr($diagnostic, 0, 255),
        ];
    }

    /**
     * Iterates recipients, switches locale, calls the factory, and sends individually.
     *
     * @param array<Member> $recipients
     * @param callable(Member): array{0: string, 1: string} $messageFactory
     * @param string $method 'sendInfo' or 'sendWarning'
     * @return void
     */
    private function sendLocalized(array $recipients, callable $messageFactory, string $method): void
    {
        $service = $this->resolveService();

        if ($service === null) {
            return;
        }

        $originalLocale = i18n::get_locale();

        try {
            foreach ($recipients as $recipient) {
                if (!$recipient instanceof Member) {
                    continue;
                }

                $recipientLocale = $recipient->Locale ?: $originalLocale;
                i18n::set_locale($recipientLocale);

                [$subject, $body] = $messageFactory($recipient);
                $service->{$method}([$recipient], $subject, $body);
            }
        } finally {
            i18n::set_locale($originalLocale);
        }
    }

    /**
     * Resolves and caches the active notification service from configuration.
     *
     * @return NotificationServiceInterface|null
     */
    private function resolveService(): ?NotificationServiceInterface
    {
        if ($this->resolved) {
            return $this->resolvedService;
        }

        $this->resolved = true;

        $config = TicketSystemConfig::currentRecord();
        $className = $config->NotificationService;

        if (!$className || !class_exists($className)) {
            return null;
        }

        if (!is_a($className, NotificationServiceInterface::class, true)) {
            return null;
        }

        $this->resolvedService = Injector::inst()->get($className);

        return $this->resolvedService;
    }
}
