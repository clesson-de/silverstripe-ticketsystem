<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Interfaces\NotificationServiceInterface;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Security\Member;
use SilverStripe\SiteConfig\SiteConfig;

/**
 * Email-based notification service for the ticket system.
 *
 * Sends HTML and plain-text emails using Silverstripe templates.
 * Placeholders {name}, {firstname}, {surname} are resolved per recipient.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
class EmailNotificationService implements NotificationServiceInterface
{
    use Injectable;

    /**
     * Human-readable label for CMS dropdown.
     */
    private const LABEL = 'Email';

    /**
     * Returns the display label for this service.
     *
     * @return string
     */
    public static function getLabel(): string
    {
        return self::LABEL;
    }

    /**
     * Sends an informational email notification.
     *
     * @param array<Member> $recipients
     * @param string $subject
     * @param string $body
     * @return void
     */
    public function sendInfo(array $recipients, string $subject, string $body): void
    {
        $this->send($recipients, $subject, $body, 'info');
    }

    /**
     * Sends a warning email notification.
     *
     * @param array<Member> $recipients
     * @param string $subject
     * @param string $body
     * @return void
     */
    public function sendWarning(array $recipients, string $subject, string $body): void
    {
        $this->send($recipients, $subject, $body, 'warning');
    }

    /**
     * Sends the email to each recipient with resolved placeholders.
     *
     * @param array<Member> $recipients
     * @param string $subject
     * @param string $body
     * @param string $type Notification type ('info' or 'warning')
     * @return void
     */
    private function send(array $recipients, string $subject, string $body, string $type): void
    {
        foreach ($recipients as $recipient) {
            if (!$recipient instanceof Member || !$recipient->Email) {
                continue;
            }

            $resolvedSubject = $this->resolvePlaceholders($subject, $recipient);
            $resolvedBody = $this->resolvePlaceholders($body, $recipient);

            $email = Email::create();
            $email->setFrom(Email::config()->get('admin_email'));
            $email->setTo($recipient->Email);
            $email->setSubject($resolvedSubject);
            $email->setHTMLTemplate('Clesson\\TicketSystem\\Email\\NotificationHtml');
            $email->setPlainTemplate('Clesson\\TicketSystem\\Email\\NotificationText');
            $email->setData([
                'Body'            => $resolvedBody,
                'Subject'         => $resolvedSubject,
                'Type'            => $type,
                'RecipientName'   => $recipient->getName(),
            ]);
            $email->send();
        }
    }

    /**
     * Resolves member placeholders in a string.
     *
     * @param string $text
     * @param Member $member
     * @return string
     */
    private function resolvePlaceholders(string $text, Member $member): string
    {
        $siteConfig = SiteConfig::current_site_config();

        return str_replace(
            ['{name}', '{firstname}', '{surname}', '{sitename}', '{tagline}'],
            [
                $member->getName(),
                (string) $member->FirstName,
                (string) $member->Surname,
                (string) $siteConfig->Title,
                (string) $siteConfig->Tagline,
            ],
            $text
        );
    }
}

