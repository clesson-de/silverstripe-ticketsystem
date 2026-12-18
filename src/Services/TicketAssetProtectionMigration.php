<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketComment;
use InvalidArgumentException;
use RuntimeException;
use SilverStripe\Assets\File;
use SilverStripe\ORM\DataObject;
use SilverStripe\Versioned\Versioned;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Reports and optionally protects assets already attached to tickets.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
final class TicketAssetProtectionMigration
{
    /**
     * Reports ticket attachments and optionally makes their assets protected.
     *
     * @param bool $apply
     * @param OutputInterface $output
     * @return int Number of unique ticket attachment assets found
     */
    public function run(bool $apply, OutputInterface $output): int
    {
        $files = $this->findTicketAttachments();
        $output->writeln($apply
            ? '<info>Applying ticket attachment protection.</info>'
            : '<info>Dry run only; no assets will be changed. Use --apply to protect them.</info>');

        $failures = 0;
        foreach ($files as $file) {
            $this->reportFile($file, $output);
            if ($apply && !$this->applyProtection($file, $output)) {
                $failures++;
            }
        }

        $output->writeln(sprintf('Unique ticket attachment assets: %d', count($files)));
        if ($failures > 0) {
            throw new RuntimeException(sprintf(
                'Ticket attachment protection failed for %d asset(s); review the report and retry.',
                $failures
            ));
        }

        return count($files);
    }

    /**
     * Collects draft and live attachment files once, independent of the ambient reading mode.
     *
     * @return array<int, File>
     */
    private function findTicketAttachments(): array
    {
        $files = [];
        foreach ([Versioned::LIVE, Versioned::DRAFT] as $stage) {
            Versioned::withVersionedMode(static function () use ($stage, &$files): void {
                Versioned::set_stage($stage);
                foreach (Ticket::get() as $ticket) {
                    foreach ($ticket->Attachments() as $file) {
                        $files[(int) $file->ID] = $file;
                    }
                }
                foreach (TicketComment::get() as $comment) {
                    foreach ($comment->Attachments() as $file) {
                        $files[(int) $file->ID] = $file;
                    }
                }
            });
        }
        ksort($files);

        return $files;
    }

    /**
     * Reports current visibility and tracked backlinks for one file.
     *
     * @param File $file
     * @param OutputInterface $output
     * @return void
     */
    private function reportFile(File $file, OutputInterface $output): void
    {
        $ticketReferences = [];
        $externalReferences = [];
        foreach ($file->BackLinkTracking() as $record) {
            $reference = $this->formatReference($record);
            if ($record instanceof Ticket) {
                $ticketReferences[] = $reference;
            } else {
                $externalReferences[] = $reference;
            }
        }

        $output->writeln(sprintf(
            'File #%d %s: visibility=%s; non-ticket HTML backlinks=%s; ticket HTML backlinks=%s',
            $file->ID,
            $file->Filename,
            $file->getVisibility() ?? 'missing',
            $externalReferences ? implode(', ', $externalReferences) : 'none tracked',
            $ticketReferences ? implode(', ', $ticketReferences) : 'none tracked'
        ));
        if (!$file->exists()) {
            $output->writeln('  <error>Asset storage file is missing.</error>');
        }
    }

    /**
     * Applies protection and verifies both the stored marker and the asset-store visibility.
     *
     * @param File $file
     * @param OutputInterface $output
     * @return bool
     */
    private function applyProtection(File $file, OutputInterface $output): bool
    {
        if (!$file->exists()) {
            return false;
        }

        try {
            (new TicketAttachmentProtectionService())->protect($file);
            $this->verifyProtection($file);
        } catch (InvalidArgumentException | RuntimeException $exception) {
            $output->writeln(sprintf(
                '  <error>Protection failed for file #%d: %s</error>',
                $file->ID,
                $exception->getMessage()
            ));
            return false;
        }

        $output->writeln(sprintf(
            '  <info>Result: protected; marker=%s; storage visibility=%s.</info>',
            $file->TicketProtected ? 'set' : 'missing',
            $file->getVisibility() ?? 'missing'
        ));
        return true;
    }

    /**
     * Fails if any stage's persisted marker or asset-store visibility is not protected.
     *
     * @param File $file
     * @return void
     */
    private function verifyProtection(File $file): void
    {
        if (!(new TicketAttachmentProtectionService())->isProtected($file)) {
            throw new RuntimeException('The protected marker or storage visibility was not persisted.');
        }
    }

    /**
     * Labels tracked references with whether the referenced record is published.
     *
     * @param DataObject $record
     * @return string
     */
    private function formatReference(DataObject $record): string
    {
        $publication = 'unversioned';
        if ($record->hasExtension(Versioned::class)) {
            $published = Versioned::get_by_stage($record->baseClass(), Versioned::LIVE)->byID($record->ID);
            $publication = $published ? 'published' : 'not published';
        }

        return sprintf(
            '%s#%d (%s)',
            $record->i18n_singular_name(),
            $record->ID,
            $publication
        );
    }
}
