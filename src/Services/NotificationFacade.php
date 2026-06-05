<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Interfaces\NotificationServiceInterface;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\i18n\i18n;
use SilverStripe\Security\Member;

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

        foreach ($recipients as $recipient) {
            if (!$recipient instanceof Member) {
                continue;
            }

            $recipientLocale = $recipient->Locale ?: $originalLocale;
            i18n::set_locale($recipientLocale);

            [$subject, $body] = $messageFactory($recipient);
            $service->{$method}([$recipient], $subject, $body);
        }

        i18n::set_locale($originalLocale);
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

