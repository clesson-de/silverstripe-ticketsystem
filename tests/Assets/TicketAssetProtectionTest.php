<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Tests\Assets;

use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Model\ProjectMember;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketSystemConfig;
use Clesson\TicketSystem\Service\TicketAssetProtectionMigration;
use Clesson\TicketSystem\Service\TicketAttachmentProtectionService;
use RuntimeException;
use SilverStripe\Assets\Dev\TestAssetStore;
use SilverStripe\Assets\File;
use SilverStripe\Assets\FilenameParsing\ParsedFileID;
use SilverStripe\Assets\Flysystem\FlysystemAssetStore;
use SilverStripe\Assets\Storage\AssetStore;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\Session;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\InheritedPermissions;
use SilverStripe\Security\Group;
use SilverStripe\Security\IdentityStore;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;
use SilverStripe\Versioned\Versioned;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Exercises protected ticket attachments against the real asset store, Versioned stages and HTTP kernel.
 *
 * @package Clesson\TicketSystem
 * @subpackage Tests
 */
class TicketAssetProtectionTest extends SapphireTest
{
    protected $usesDatabase = true;

    private Member $siteAdministrator;
    private Member $ticketAdministrator;
    private Member $projectMember;
    private Member $nonMember;
    private Project $project;
    private string $suffix;

    protected function setUp(): void
    {
        parent::setUp();
        TestAssetStore::activate('ticket-asset-protection-test');
        $this->suffix = bin2hex(random_bytes(4));
        // Create the singleton config before tickets exist; lazy creation during a ticket write recurses.
        TicketSystemConfig::currentRecord();
        $this->createMembers();
        Security::setCurrentUser($this->ticketAdministrator);
        $this->createProject();
    }

    protected function tearDown(): void
    {
        Security::setCurrentUser(null);
        TestAssetStore::reset();
        parent::tearDown();
    }

    public function testPreviouslyPublishedFileGetsLiveMarkerAndProtectedAssetsWithoutPublishingDraftEdits(): void
    {
        $file = $this->createPublishedFile('published.txt');
        $this->addVariant($file, 'preview');
        $this->assertStored(AssetStore::VISIBILITY_PUBLIC, $file);
        $this->assertStored(AssetStore::VISIBILITY_PUBLIC, $file, 'preview');
        $publishedTitle = $file->Title;

        $file->Title = 'Pending draft title ' . $this->suffix;
        $file->write();
        $draftVersion = (int) Versioned::get_versionnumber_by_stage(File::class, Versioned::DRAFT, $file->ID);
        $liveVersion = (int) Versioned::get_versionnumber_by_stage(File::class, Versioned::LIVE, $file->ID);
        $this->assertTrue($file->stagesDiffer());

        $this->createTicket()->Attachments()->add($file);

        $draft = $this->stageRecord($file, Versioned::DRAFT);
        $live = $this->stageRecord($file, Versioned::LIVE);
        $this->assertTrue((bool) $draft->TicketProtected);
        $this->assertTrue((bool) $live->TicketProtected);
        $this->assertSame($publishedTitle, $live->Title);
        $this->assertSame('Pending draft title ' . $this->suffix, $draft->Title);
        $this->assertSame($draftVersion, (int) $draft->Version);
        $this->assertSame($liveVersion, (int) $live->Version);
        $this->assertTrue($draft->stagesDiffer());
        $this->assertProtectedOnly($file);
        $this->assertProtectedOnly($file, 'preview');
        Security::setCurrentUser(null);
        $this->assertFalse($live->canView());

        Security::setCurrentUser($this->ticketAdministrator);
        $draft->publishSingle();
        $republished = $this->stageRecord($file, Versioned::LIVE);
        $this->assertTrue((bool) $republished->TicketProtected);
        $this->assertSame('Pending draft title ' . $this->suffix, $republished->Title);
        $this->assertProtectedOnly($republished);
        $this->assertProtectedOnly($republished, 'preview');
        $this->assertTrue((new TicketAttachmentProtectionService())->isProtected($republished));
    }

    public function testDistinctLiveAndDraftAssetHashesAreBothProtected(): void
    {
        $file = $this->createPublishedFile('replaced.txt');
        $liveHash = $file->File->Hash;
        $this->addVariant($file, 'preview');
        $file->setFromString('replacement draft bytes ' . $this->suffix, $file->Filename);
        $file->write();
        $this->assertNotSame($liveHash, $file->File->Hash);
        $this->assertSame(
            AssetStore::VISIBILITY_PUBLIC,
            $this->stageRecord($file, Versioned::LIVE)->getVisibility()
        );

        $this->createTicket()->Attachments()->add($file);

        $live = $this->stageRecord($file, Versioned::LIVE);
        $this->assertSame($liveHash, $live->File->Hash);
        $this->assertTrue((bool) $live->TicketProtected);
        $this->assertProtectedOnly($live);
        $this->assertProtectedOnly($live, 'preview');
        $this->assertProtectedOnly($this->stageRecord($file, Versioned::DRAFT));
    }

    public function testDetachedProtectedFileIsOnlyAvailableToAdministrators(): void
    {
        $file = $this->createPublishedFile('detached.txt');
        (new TicketAttachmentProtectionService())->protect($file);
        $live = $this->stageRecord($file, Versioned::LIVE);
        $this->assertSame(0, Ticket::get()->filter('Attachments.ID', $file->ID)->count());
        $this->assertTrue((bool) $live->TicketProtected);
        $this->assertProtectedOnly($live);

        Security::setCurrentUser(null);
        $this->assertTrue($live->canAccessTicketAttachment($this->siteAdministrator));
        $this->assertTrue($live->canAccessTicketAttachment($this->ticketAdministrator));
        $this->assertTrue($live->canView($this->siteAdministrator));
        $this->assertFalse($live->canAccessTicketAttachment($this->projectMember));
        $this->assertFalse($live->canAccessTicketAttachment(null));
        $this->assertFalse($live->canView());

        $fileID = $this->protectedFileID($live);
        $adminSession = $this->sessionWithGrant($this->siteAdministrator, $live);
        $this->assertResponse(200, 'asset bytes for detached.txt', $this->requestAsset($fileID, $adminSession));
        $this->assertResponse(403, null, $this->requestAsset($fileID, $this->forgedGrantSession(null, $fileID)));
        $this->assertResponse(
            403,
            null,
            $this->requestAsset($fileID, $this->forgedGrantSession($this->projectMember, $fileID))
        );
    }

    public function testHttpHandlerChecksBothStagesForOriginalsAndVariantsAndRejectsStaleGrants(): void
    {
        $file = $this->createDraftFile('http-handler.txt');
        $ticket = $this->createTicket();
        $ticket->Attachments()->add($file);
        $file = $this->stageRecord($file, Versioned::DRAFT);
        $this->addVariant($file, 'preview');
        $originalID = $this->protectedFileID($file);
        $variantID = $this->protectedFileID($file, 'preview');
        $this->assertNull(Versioned::get_by_stage(File::class, Versioned::LIVE)->byID($file->ID));

        // The HTTP kernel reads in Live mode; the draft-only marker must still be found.
        $memberSession = $this->sessionWithGrant($this->projectMember, $file);
        $this->assertResponse(200, 'asset bytes for http-handler.txt', $this->requestAsset($originalID, $memberSession));
        $this->assertResponse(200, 'variant bytes', $this->requestAsset($variantID, $memberSession));
        $this->assertResponse(403, null, $this->requestAsset($variantID, $this->forgedGrantSession(null, $originalID)));
        $this->assertResponse(
            403,
            null,
            $this->requestAsset($originalID, $this->forgedGrantSession($this->nonMember, $originalID))
        );

        Security::setCurrentUser($this->ticketAdministrator);
        $file->publishSingle();
        $this->assertTrue((bool) $this->stageRecord($file, Versioned::LIVE)->TicketProtected);
        $this->clearMarkerOnStage($file, Versioned::DRAFT);
        $this->assertFalse((bool) $this->stageRecord($file, Versioned::DRAFT)->TicketProtected);
        $this->assertTrue((bool) $this->stageRecord($file, Versioned::LIVE)->TicketProtected);
        $this->assertResponse(
            403,
            null,
            $this->requestAsset($variantID, $this->forgedGrantSession($this->nonMember, $originalID))
        );
        $this->assertResponse(200, 'variant bytes', $this->requestAsset($variantID, $memberSession));

        ProjectMember::get()->filter([
            'ProjectID' => $this->project->ID,
            'MemberID' => $this->projectMember->ID,
        ])->removeAll();
        $this->assertResponse(403, null, $this->requestAsset($originalID, $memberSession));
        $this->assertResponse(403, null, $this->requestAsset($variantID, $memberSession));
    }

    public function testUnrelatedAssetsPassThroughAndMigrationProtectsPreviouslyPublishedAttachments(): void
    {
        $unrelated = $this->createDraftFile('unrelated.txt');
        $unrelated->CanViewType = InheritedPermissions::LOGGED_IN_USERS;
        $unrelated->write();
        $unrelated->publishSingle();
        $unrelated = $this->stageRecord($unrelated, Versioned::LIVE);
        $this->assertFalse((bool) $unrelated->TicketProtected);
        $this->assertProtectedOnly($unrelated);
        $unrelatedID = $this->protectedFileID($unrelated);
        $this->assertResponse(
            200,
            'asset bytes for unrelated.txt',
            $this->requestAsset($unrelatedID, $this->sessionWithGrant($this->nonMember, $unrelated))
        );

        $attachment = $this->createPublishedFile('migrated.txt');
        $this->addVariant($attachment, 'preview');
        $ticket = $this->createTicket();
        $ticket->getManyManyComponents('Attachments')->add($attachment);
        $this->assertStored(AssetStore::VISIBILITY_PUBLIC, $attachment);
        $this->assertFalse((bool) $this->stageRecord($attachment, Versioned::LIVE)->TicketProtected);

        $migration = new TicketAssetProtectionMigration();
        $dryRun = new BufferedOutput();
        $this->assertSame(1, $migration->run(false, $dryRun));
        $this->assertStringContainsString('visibility=public', $dryRun->fetch());
        $this->assertStored(AssetStore::VISIBILITY_PUBLIC, $attachment);

        $applied = new BufferedOutput();
        $this->assertSame(1, $migration->run(true, $applied));
        $this->assertStringContainsString(
            'Result: protected; marker=set; storage visibility=protected.',
            $applied->fetch()
        );
        foreach ([Versioned::DRAFT, Versioned::LIVE] as $stage) {
            $this->assertTrue((bool) $this->stageRecord($attachment, $stage)->TicketProtected);
        }
        $this->assertProtectedOnly($attachment);
        $this->assertProtectedOnly($attachment, 'preview');
        $this->assertSame(1, $migration->run(true, new BufferedOutput()));
    }

    /**
     * Shared assets remain accessible through either project, but not through stale grants.
     */
    public function testSharedFileUsesTheUnionOfOwningTicketAccess(): void
    {
        $file = $this->createDraftFile('shared.txt');
        $first = $this->createTicket();
        $first->Attachments()->add($file);
        $otherProject = Project::create([
            'Name' => 'Other attachment project',
            'Key' => 'B' . strtoupper($this->suffix),
            'Description' => 'A second owner for a shared file.',
        ]);
        $otherProject->write();
        ProjectMember::create([
            'ProjectID' => $otherProject->ID,
            'MemberID' => $this->nonMember->ID,
        ])->write();
        $second = Ticket::create([
            'ProjectID' => $otherProject->ID,
            'Summary' => 'Second attachment owner',
            'AuthorID' => $this->ticketAdministrator->ID,
        ]);
        $second->write();
        $second->Attachments()->add($file);

        $file = $this->stageRecord($file, Versioned::DRAFT);
        $fileID = $this->protectedFileID($file);
        $firstSession = $this->sessionWithGrant($this->projectMember, $file);
        $secondSession = $this->sessionWithGrant($this->nonMember, $file);
        $this->assertResponse(200, 'asset bytes for shared.txt', $this->requestAsset($fileID, $firstSession));
        $this->assertResponse(200, 'asset bytes for shared.txt', $this->requestAsset($fileID, $secondSession));

        Security::setCurrentUser($this->ticketAdministrator);
        ProjectMember::get()->filter('ProjectID', $this->project->ID)->removeAll();
        $this->assertResponse(403, null, $this->requestAsset($fileID, $firstSession));
        $this->assertResponse(200, 'asset bytes for shared.txt', $this->requestAsset($fileID, $secondSession));
        Security::setCurrentUser($this->ticketAdministrator);
        $second->Attachments()->remove($file);
        $this->assertResponse(403, null, $this->requestAsset($fileID, $secondSession));
        $this->assertProtectedOnly($file);
    }

    /**
     * Missing storage cannot produce a successful migration report.
     */
    public function testMigrationReportsMissingAssetAndFailsInsteadOfClaimingProtection(): void
    {
        $file = $this->createDraftFile('missing.txt');
        $this->createTicket()->getManyManyComponents('Attachments')->add($file);
        $this->assetStore()->delete($file->Filename, $file->File->Hash);
        $output = new BufferedOutput();
        try {
            (new TicketAssetProtectionMigration())->run(true, $output);
            $this->fail('Migration should not succeed with missing asset storage.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('failed for 1 asset(s)', $exception->getMessage());
            $report = $output->fetch();
            $this->assertStringContainsString('Asset storage file is missing.', $report);
            $this->assertStringNotContainsString('Result: protected;', $report);
            $this->assertFalse((bool) $this->stageRecord($file, Versioned::DRAFT)->TicketProtected);
        }
    }

    private function createMembers(): void
    {
        $siteAdminGroup = Group::create(['Title' => 'Site admins ' . $this->suffix]);
        $siteAdminGroup->write();
        Permission::grant((int) $siteAdminGroup->ID, 'ADMIN');

        $ticketAdminGroup = Group::create(['Title' => 'Ticket asset admins ' . $this->suffix]);
        $ticketAdminGroup->write();
        Permission::grant((int) $ticketAdminGroup->ID, 'TICKET_ADMIN');

        $userGroup = Group::create(['Title' => 'Ticket asset users ' . $this->suffix]);
        $userGroup->write();
        Permission::grant((int) $userGroup->ID, 'TICKET_USER');

        $this->siteAdministrator = $this->createMember('site-admin', $siteAdminGroup);
        $this->ticketAdministrator = $this->createMember('asset-admin', $ticketAdminGroup);
        $this->projectMember = $this->createMember('asset-member', $userGroup);
        $this->nonMember = $this->createMember('asset-nonmember', $userGroup);
        Permission::reset();
    }

    private function createMember(string $localPart, Group $group): Member
    {
        $member = Member::create([
            'FirstName' => 'Asset',
            'Surname' => 'Test',
            'Email' => $localPart . '-' . $this->suffix . '@example.test',
        ]);
        $member->write();
        $member->Groups()->add($group);
        return $member;
    }

    private function createProject(): void
    {
        $this->project = Project::create([
            'Name' => 'Asset protection project ' . $this->suffix,
            'Key' => 'A' . strtoupper($this->suffix),
            'Description' => 'Project for protected attachment tests.',
        ]);
        $this->project->write();
        ProjectMember::create([
            'ProjectID' => $this->project->ID,
            'MemberID' => $this->projectMember->ID,
        ])->write();
    }

    private function createTicket(): Ticket
    {
        Security::setCurrentUser($this->ticketAdministrator);
        $ticket = Ticket::create([
            'ProjectID' => $this->project->ID,
            'Summary' => 'Attachment access ' . $this->suffix,
            'AuthorID' => $this->ticketAdministrator->ID,
        ]);
        $ticket->write();
        return $ticket;
    }

    private function createDraftFile(string $name): File
    {
        $file = File::create(['Name' => $name]);
        $file->setFromString('asset bytes for ' . $name, 'TicketSystem/' . $this->suffix . '-' . $name);
        $file->write();
        return $file;
    }

    private function createPublishedFile(string $name): File
    {
        $file = $this->createDraftFile($name);
        $file->publishSingle();
        $this->assertSame(AssetStore::VISIBILITY_PUBLIC, $file->getVisibility());
        return $this->stageRecord($file, Versioned::DRAFT);
    }

    private function addVariant(File $file, string $variant): void
    {
        $this->assetStore()->setFromString('variant bytes', $file->Filename, $file->File->Hash, $variant);
        $this->assertStored($file->getVisibility(), $file, $variant);
    }

    private function stageRecord(File $file, string $stage): File
    {
        $record = Versioned::get_by_stage(File::class, $stage)->byID($file->ID);
        $this->assertInstanceOf(File::class, $record, sprintf('File #%d is missing on %s.', $file->ID, $stage));
        return $record;
    }

    private function clearMarkerOnStage(File $file, string $stage): void
    {
        Versioned::withVersionedMode(function () use ($file, $stage): void {
            Versioned::set_stage($stage);
            $record = $this->stageRecord($file, $stage);
            $record->TicketProtected = false;
            $record->writeWithoutVersion();
        });
    }

    private function assetStore(): FlysystemAssetStore
    {
        $store = Injector::inst()->get(AssetStore::class);
        $this->assertInstanceOf(FlysystemAssetStore::class, $store);
        return $store;
    }

    private function isStored(string $visibility, File $file, string $variant = ''): bool
    {
        $store = $this->assetStore();
        [$filesystem, $strategy] = $visibility === AssetStore::VISIBILITY_PUBLIC
            ? [$store->getPublicFilesystem(), $store->getPublicResolutionStrategy()]
            : [$store->getProtectedFilesystem(), $store->getProtectedResolutionStrategy()];
        $tuple = new ParsedFileID($file->File->Filename, $file->File->Hash, $variant);
        return $strategy->searchForTuple($tuple, $filesystem) !== null;
    }

    private function assertStored(string $visibility, File $file, string $variant = ''): void
    {
        $this->assertTrue($this->isStored($visibility, $file, $variant), sprintf(
            '%s%s should be stored as %s.',
            $file->Filename,
            $variant ? ' variant ' . $variant : '',
            $visibility
        ));
    }

    private function assertProtectedOnly(File $file, string $variant = ''): void
    {
        $this->assertStored(AssetStore::VISIBILITY_PROTECTED, $file, $variant);
        $this->assertFalse(
            $this->isStored(AssetStore::VISIBILITY_PUBLIC, $file, $variant),
            sprintf('%s%s must not remain public.', $file->Filename, $variant ? ' variant ' . $variant : '')
        );
    }

    private function protectedFileID(File $file, string $variant = ''): string
    {
        return $this->assetStore()->getProtectedResolutionStrategy()->buildFileID(
            new ParsedFileID($file->File->Filename, $file->File->Hash, $variant)
        );
    }

    /**
     * Logs a member into a fresh session and lets File::getURL() issue the framework's asset grant.
     */
    private function sessionWithGrant(Member $member, File $file): Session
    {
        $request = $this->loginRequest($member);
        $controller = Controller::create();
        $controller->setRequest($request);
        $controller->pushCurrent();
        try {
            Security::setCurrentUser($member);
            $this->assertNotEmpty($file->getURL());
        } finally {
            Security::setCurrentUser(null);
            $controller->popCurrent();
        }
        $this->assertNotEmpty($request->getSession()->get(FlysystemAssetStore::GRANTS_SESSION));
        return $request->getSession();
    }

    private function forgedGrantSession(?Member $member, string $originalFileID): Session
    {
        $session = $member ? $this->loginRequest($member)->getSession() : new Session([]);
        $session->set(FlysystemAssetStore::GRANTS_SESSION, [$originalFileID => true]);
        return $session;
    }

    private function loginRequest(Member $member): HTTPRequest
    {
        $request = new HTTPRequest('GET', '/');
        $request->setSession(new Session([]));
        $request->addHeader('User-Agent', 'TicketAssetProtectionTest');
        $request->setIP('127.0.0.1');
        Injector::inst()->get(IdentityStore::class)->logIn($member, false, $request);
        Security::setCurrentUser(null);
        return $request;
    }

    private function requestAsset(string $fileID, Session $session): HTTPResponse
    {
        Security::setCurrentUser(null);
        return Director::test('assets/' . $fileID, null, $session, 'GET', null, [
            'User-Agent' => 'TicketAssetProtectionTest',
        ]);
    }

    private function assertResponse(int $status, ?string $body, HTTPResponse $response): void
    {
        $this->assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        if ($body !== null) {
            $this->assertSame($body, (string) $response->getBody());
        }
    }
}
