<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Task;

use Clesson\TicketSystem\Service\TicketReminderService;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\BuildTask;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * BuildTask that checks tickets for overdue and stale conditions.
 *
 * Intended to run every 15 minutes via cron.
 *
 * Checks performed:
 * 1. Tickets (not CLOSED) whose DueDate has passed → notifies author + project leads.
 * 2. Tickets still OPEN whose StartDate has passed → notifies assignee + author.
 *
 * @package Clesson\TicketSystem
 * @subpackage Task
 */
class TicketReminderTask extends BuildTask
{
    /**
     * @inheritdoc
     */
    private static string $segment = 'Clesson-TicketSystem-Tasks-TicketReminderTask';

    /**
     * @inheritdoc
     */
    protected string $title = 'Ticket System: Reminder notifications';

    /**
     * @inheritdoc
     */
    protected static string $description = 'Checks for overdue and stale open tickets and sends notifications to responsible members.';

    /**
     * Email address used to authenticate CLI execution.
     *
     * @config
     */
    private static ?string $cli_user_email = null;

    /**
     * Executes the reminder service.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $previousUser = Security::getCurrentUser();
        $technicalUser = $previousUser;
        if (php_sapi_name() === 'cli') {
            $email = static::config()->get('cli_user_email');

            if (!$email) {
                $output->writeln('<error>cli_user_email is not configured. Cannot run task via CLI without a user context.</error>');
                return Command::FAILURE;
            }

            $member = Member::get()->find('Email', $email);

            if (!$member) {
                $output->writeln("<error>No member found for email '{$email}'. Cannot run task via CLI.</error>");
                return Command::FAILURE;
            }

            $technicalUser = $member;
        }

        if (!$technicalUser || !TicketAccessPolicy::isAdministrator($technicalUser)) {
            $output->writeln('<error>A ticket administrator technical user is required.</error>');
            return Command::FAILURE;
        }

        Security::setCurrentUser($technicalUser);
        try {
            /** @var TicketReminderService $service */
            $service = Injector::inst()->create(TicketReminderService::class);
            return $service->run($input, $output) ? Command::SUCCESS : Command::FAILURE;
        } finally {
            Security::setCurrentUser($previousUser);
        }
    }
}
