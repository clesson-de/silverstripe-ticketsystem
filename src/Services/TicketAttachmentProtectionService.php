<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use InvalidArgumentException;
use RuntimeException;
use SilverStripe\Assets\File;
use SilverStripe\Assets\Storage\AssetStore;
use SilverStripe\ORM\Relation;
use SilverStripe\ORM\RelationList;
use SilverStripe\Versioned\Versioned;

/**
 * Protects ticket attachments and persists the never-public marker on every stage.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
final class TicketAttachmentProtectionService
{
    /**
     * Stages checked for markers and assets, Live first so its write also stamps the draft row.
     *
     * @var list<string>
     */
    private const STAGES = [Versioned::LIVE, Versioned::DRAFT];

    /**
     * Protects the original assets and framework-managed variants of every stage.
     *
     * The marker is written to each existing stage record without creating a version and with
     * only the marker changed, so pending draft edits are neither published nor discarded.
     *
     * @param File $file
     * @return void
     */
    public function protect(File $file): void
    {
        if (!$file->isInDB()) {
            throw new InvalidArgumentException('A persisted file is required for ticket protection.');
        }

        $file->protectFile();
        if (!$this->hasStages($file)) {
            $this->protectUnstagedFile($file);
            return;
        }

        $this->protectStageRecords($file);
    }

    /**
     * Protects every file as soon as it is added to the relation.
     *
     * @param Relation<File> $attachments
     * @return Relation<File>
     */
    public function protectOnAdd(Relation $attachments): Relation
    {
        if ($attachments instanceof RelationList) {
            $attachments->addCallbacks()->add(function (RelationList $list, mixed $item): void {
                $file = $item instanceof File
                    ? $item
                    : (is_numeric($item) ? $list->byID((int) $item) : null);
                if ($file instanceof File && $file->isInDB()) {
                    $this->protect($file);
                }
            });
        }

        return $attachments;
    }

    /**
     * Persists protection for installations without staged File records.
     */
    private function protectUnstagedFile(File $file): void
    {
        if (!$file->TicketProtected) {
            $file->TicketProtected = true;
            $file->write();
        }
        $this->assertProtected([$file]);
    }

    /**
     * Persists every existing stage marker before final asset visibility reconciliation.
     */
    private function protectStageRecords(File $file): void
    {
        foreach (self::STAGES as $stage) {
            $this->persistMarkerOnStage((int) $file->ID, $stage);
        }
        $file->TicketProtected = true;

        $records = $this->getStageRecords((int) $file->ID);
        foreach ($records as $record) {
            $record->protectFile();
        }
        $this->assertProtected($records);
    }

    /**
     * Determines whether every stage record carries the marker and stores its asset privately.
     *
     * @param File $file
     * @return bool
     */
    public function isProtected(File $file): bool
    {
        $records = $this->hasStages($file)
            ? $this->getStageRecords((int) $file->ID)
            : array_filter([File::get()->byID($file->ID)]);
        if (!$records) {
            return false;
        }

        foreach ($records as $record) {
            if (!$record->TicketProtected || !$this->isAssetProtected($record)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Writes only the marker to one stage table without creating a new version.
     *
     * @param int $fileID
     * @param string $stage
     * @return void
     */
    private function persistMarkerOnStage(int $fileID, string $stage): void
    {
        Versioned::withVersionedMode(static function () use ($fileID, $stage): void {
            Versioned::set_stage($stage);
            $record = Versioned::get_by_stage(File::class, $stage)->byID($fileID);
            if (!$record || $record->TicketProtected) {
                return;
            }

            $record->TicketProtected = true;
            $record->writeWithoutVersion();
        });
    }

    /**
     * Loads the draft and live records independent of the ambient reading mode.
     *
     * @param int $fileID
     * @return list<File>
     */
    private function getStageRecords(int $fileID): array
    {
        $records = [];
        foreach (self::STAGES as $stage) {
            $record = Versioned::get_by_stage(File::class, $stage)->byID($fileID);
            if ($record) {
                $records[] = $record;
            }
        }

        return $records;
    }

    /**
     * @param iterable<File> $records
     * @return void
     */
    private function assertProtected(iterable $records): void
    {
        foreach ($records as $record) {
            if (!$record->TicketProtected) {
                throw new RuntimeException('The ticket attachment protection marker could not be persisted.');
            }
            if (!$this->isAssetProtected($record)) {
                throw new RuntimeException('The ticket attachment could not be moved to protected asset storage.');
            }
        }
    }

    /**
     * Checks storage visibility without failing metadata-only File records.
     */
    private function isAssetProtected(File $record): bool
    {
        return !$record->exists() || $record->getVisibility() === AssetStore::VISIBILITY_PROTECTED;
    }

    /**
     * Determines whether the file has separate draft/live records.
     */
    private function hasStages(File $file): bool
    {
        return $file->hasExtension(Versioned::class) && $file->hasStages();
    }
}
