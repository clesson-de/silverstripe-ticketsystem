<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Task;

use Clesson\TicketSystem\Service\TicketAccessPolicy;
use Clesson\TicketSystem\Service\TicketAssetProtectionMigration;
use SilverStripe\Control\Controller;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\BuildTask;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Dry-run-first migration for existing ticket attachment assets.
 *
 * @package Clesson\TicketSystem
 * @subpackage Task
 */
class TicketAssetProtectionTask extends BuildTask
{
    /**
     * @inheritdoc
     */
    private static string $segment = 'Clesson-TicketSystem-Tasks-TicketAssetProtectionTask';

    /**
     * @inheritdoc
     */
    protected string $title = 'Ticket System: Protect existing ticket attachments';

    /**
     * @inheritdoc
     */
    protected static string $description = 'Reports ticket attachment visibility; requires --apply to change assets.';

    /**
     * Email address used to authenticate CLI execution.
     *
     * @config
     */
    private static ?string $cli_user_email = null;

    /**
     * Reports existing ticket attachments or protects them when explicitly requested.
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
                $output->writeln('<error>cli_user_email is not configured; migration task cannot run via CLI.</error>');
                return Command::FAILURE;
            }
            $technicalUser = Member::get()->find('Email', $email);
        }

        if (!$technicalUser || !TicketAccessPolicy::isAdministrator($technicalUser)) {
            $output->writeln('<error>A ticket administrator technical user is required.</error>');
            return Command::FAILURE;
        }

        $request = Controller::curr()?->getRequest();
        $apply = (bool) $input->getParameterOption('--apply', false)
            || $request?->getVar('apply') === '1';

        Security::setCurrentUser($technicalUser);
        try {
            /** @var TicketAssetProtectionMigration $migration */
            $migration = Injector::inst()->create(TicketAssetProtectionMigration::class);
            $migration->run($apply, $output);
            return Command::SUCCESS;
        } finally {
            Security::setCurrentUser($previousUser);
        }
    }
}
