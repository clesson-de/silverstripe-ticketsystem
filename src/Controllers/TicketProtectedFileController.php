<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Controller;

use SilverStripe\Assets\File;
use SilverStripe\Assets\FilenameParsing\FileResolutionStrategy;
use SilverStripe\Assets\FilenameParsing\ParsedFileID;
use SilverStripe\Assets\Flysystem\FlysystemAssetStore;
use SilverStripe\Assets\Storage\AssetStore;
use SilverStripe\Assets\Storage\ProtectedFileController;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Security\Security;
use SilverStripe\Versioned\Versioned;

/**
 * Rechecks ticket membership on protected attachment requests, including already-granted sessions.
 *
 * @package Clesson\TicketSystem
 * @subpackage Controller
 */
class TicketProtectedFileController extends ProtectedFileController
{
    /**
     * Re-declared because the framework only allows actions listed on the class that defines them.
     */
    private static array $allowed_actions = [
        'handleFile',
    ];

    /**
     * Denies ticket attachments to members without ticket access, even with a stale session grant.
     *
     * URL example: /assets/TicketSystem/0123456789/example.txt
     *
     * @param HTTPRequest $request
     * @return HTTPResponse
     */
    public function handleFile(HTTPRequest $request): HTTPResponse
    {
        $filename = $this->parseFilename($request);
        if (!$this->isValidFilename($filename)) {
            return $this->httpError(400, 'Invalid request');
        }

        $file = $this->findTicketProtectedFile($filename);
        if ($file && !$file->canAccessTicketAttachment(Security::getCurrentUser())) {
            return $this->httpError(403, 'You do not have access to this ticket attachment.');
        }

        // parseFilename() consumed the URL segments, so parent::handleFile() cannot reparse the request.
        return $this->getRouteHandler()->getResponseFor($filename);
    }

    /**
     * Resolves the requested original or variant URL to a ticket-protected File on any stage or version.
     *
     * @param string $fileID
     * @return File|null
     */
    private function findTicketProtectedFile(string $fileID): ?File
    {
        $parsed = $this->getProtectedResolutionStrategy()->parseFileID($fileID);
        if (!$parsed || !$parsed->getHash()) {
            return null;
        }

        foreach ($this->findMatchingFileIDs($parsed) as $id) {
            foreach ($this->getRecordsByID($id) as $file) {
                if ($file->TicketProtected) {
                    return $file;
                }
            }
        }

        return null;
    }

    /**
     * Uses the store's configured protected strategy, falling back to the framework service.
     *
     * @return FileResolutionStrategy
     */
    private function getProtectedResolutionStrategy(): FileResolutionStrategy
    {
        $store = Injector::inst()->get(AssetStore::class);
        if ($store instanceof FlysystemAssetStore) {
            return $store->getProtectedResolutionStrategy();
        }

        return Injector::inst()->get(FileResolutionStrategy::class . '.protected');
    }

    /**
     * Finds File IDs whose draft, live or historic asset tuple matches the requested hash path.
     *
     * @param ParsedFileID $parsed
     * @return list<int>
     */
    private function findMatchingFileIDs(ParsedFileID $parsed): array
    {
        // Without ":case": SQLite turns it into GLOB, which never matches the "%" wildcard of the filter.
        // Hashes are lowercase hex, so ignoring the case can only deny more, never less.
        $filter = [
            'FileFilename' => $parsed->getFilename(),
            'FileHash:StartsWith' => $parsed->getHash(),
        ];
        if (!$this->isStaged()) {
            return array_map('intval', File::get()->filter($filter)->column('ID'));
        }

        $ids = [];
        foreach ([Versioned::DRAFT, Versioned::LIVE] as $stage) {
            $ids = array_merge($ids, Versioned::get_by_stage(File::class, $stage)->filter($filter)->column('ID'));
        }
        $versions = File::get()
            ->setDataQueryParam('Versioned.mode', 'all_versions')
            ->filter($filter)
            // all_versions mode maps the selected ID column to File_Versions.RecordID.
            ->column('ID');

        return array_values(array_unique(array_map('intval', array_merge($ids, $versions))));
    }

    /**
     * Loads every current record for an ID with an explicit stage, ignoring the ambient reading mode.
     *
     * @param int $id
     * @return list<File>
     */
    private function getRecordsByID(int $id): array
    {
        if (!$this->isStaged()) {
            return array_filter([File::get()->byID($id)]);
        }

        $records = [];
        foreach ([Versioned::DRAFT, Versioned::LIVE] as $stage) {
            $record = Versioned::get_by_stage(File::class, $stage)->byID($id);
            if ($record) {
                $records[] = $record;
            }
        }

        return $records;
    }

    /**
     * Determines whether File records use the framework's draft/live stages.
     */
    private function isStaged(): bool
    {
        $file = File::singleton();
        return $file->hasExtension(Versioned::class) && $file->hasStages();
    }
}
