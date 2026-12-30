<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Service;

use Clesson\TicketSystem\Constant\CustomerAction;
use Clesson\TicketSystem\Constant\TicketPriority;
use Clesson\TicketSystem\Constant\TicketStatus;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketComment;
use SilverStripe\Assets\File;
use SilverStripe\Assets\Upload;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\ORM\DataList;
use SilverStripe\Security\Member;
use SilverStripe\Security\PermissionFailureException;
use SilverStripe\Security\Security;

/**
 * Everything a customer can do with tickets, for use by a customer portal.
 *
 * All methods act for the current user. They throw a PermissionFailureException if the action is not
 * allowed and a ValidationException if the input is invalid. The models check every write again.
 *
 * Uploads are entries in the format of $_FILES with one file each.
 *
 * @package Clesson\TicketSystem
 * @subpackage Service
 */
class CustomerTicketService
{
    use Configurable;
    use Injectable;

    /**
     * Maximum number of files per ticket or comment.
     *
     * @config
     */
    private static int $max_attachments = 10;

    /**
     * Returns the tickets of all projects in which the current user is a customer.
     *
     * @return DataList<Ticket>
     */
    public function getTickets(): DataList
    {
        return TicketAccessPolicy::customerTickets();
    }

    /**
     * Returns the comments a customer may read, oldest first. Internal comments are not included.
     *
     * @param Ticket $ticket
     * @return DataList<TicketComment>
     */
    public function getComments(Ticket $ticket): DataList
    {
        $this->requireTicket($ticket);

        return TicketComment::get()
            ->filter(['TicketID' => $ticket->ID, 'CustomerVisible' => true])
            ->sort(['Created' => 'ASC', 'ID' => 'ASC']);
    }

    /**
     * Creates a ticket. The text is plain text, HTML in it is shown as typed.
     *
     * @param int $projectID
     * @param string $summary
     * @param string $text
     * @param string $type
     * @param string $priority
     * @param array<array<string, mixed>> $uploads
     * @return Ticket
     */
    public function createTicket(
        int $projectID,
        string $summary,
        string $text,
        string $type = '',
        string $priority = TicketPriority::NORMAL,
        array $uploads = []
    ): Ticket {
        if (!TicketAccessPolicy::customerMay(CustomerAction::CREATE, $projectID)) {
            throw $this->denied();
        }
        $this->validateUploads($uploads);

        $ticket = Ticket::create([
            'ProjectID' => $projectID,
            'AuthorID' => $this->member()->ID,
            'Summary' => trim($summary),
            'Description' => CustomerTicketPolicy::textToDescription($text),
            'TicketType' => $type,
            'Priority' => $priority,
        ]);
        $ticket->write();
        $this->attach($ticket, $ticket, $uploads);

        return $ticket;
    }

    /**
     * Changes title and text of the customer's own ticket.
     *
     * @param Ticket $ticket
     * @param string $summary
     * @param string $text
     * @return void
     */
    public function editTicket(Ticket $ticket, string $summary, string $text): void
    {
        $ticket = $this->requireTicket($ticket);
        if (!CustomerTicketPolicy::canEditText($ticket, $this->member())) {
            throw $this->denied();
        }

        $ticket->Summary = trim($summary);
        $ticket->Description = CustomerTicketPolicy::textToDescription($text);
        $ticket->write();
    }

    /**
     * Adds a comment or, with a parent, a reply.
     *
     * @param Ticket $ticket
     * @param string $text
     * @param int $parentID
     * @param array<array<string, mixed>> $uploads
     * @return TicketComment
     */
    public function addComment(Ticket $ticket, string $text, int $parentID = 0, array $uploads = []): TicketComment
    {
        $ticket = $this->requireTicket($ticket);
        $this->requireAction(CustomerAction::COMMENT, $ticket);
        if ($parentID && !$this->getComments($ticket)->byID($parentID)) {
            throw $this->denied();
        }
        $this->validateUploads($uploads);

        $comment = TicketComment::create([
            'TicketID' => $ticket->ID,
            'AuthorID' => $this->member()->ID,
            'ParentCommentID' => $parentID,
            'Comment' => trim($text),
            'CustomerVisible' => true,
        ]);
        $comment->write();
        $this->attach($comment, $ticket, $uploads);

        return $comment;
    }

    /**
     * Changes the text of the customer's own comment.
     *
     * @param TicketComment $comment
     * @param string $text
     * @return void
     */
    public function editComment(TicketComment $comment, string $text): void
    {
        $this->requireAction(CustomerAction::COMMENT, $this->requireTicket($comment->Ticket()));
        $stored = $this->getComments($comment->Ticket())
            ->filter('AuthorID', $this->member()->ID)
            ->byID((int) $comment->ID);
        if (!$stored) {
            throw $this->denied();
        }

        $stored->Comment = trim($text);
        $stored->write();
    }

    /**
     * Approves finished work.
     *
     * @param Ticket $ticket
     * @return void
     */
    public function approve(Ticket $ticket): void
    {
        $this->changeStatus($ticket, TicketStatus::DONE);
    }

    /**
     * Sends finished work back to the team. The reason is required, it also notifies the team.
     *
     * @param Ticket $ticket
     * @param string $reason
     * @return void
     */
    public function requestChanges(Ticket $ticket, string $reason): void
    {
        $this->changeStatus($ticket, TicketStatus::IN_PROGRESS, $reason);
    }

    /**
     * Opens a finished ticket again. The reason is required, it also notifies the team.
     *
     * @param Ticket $ticket
     * @param string $reason
     * @return void
     */
    public function reopen(Ticket $ticket, string $reason): void
    {
        $this->changeStatus($ticket, TicketStatus::OPEN, $reason);
    }

    /**
     * Closes the customer's own ticket, for example if it is no longer needed.
     *
     * @param Ticket $ticket
     * @return void
     */
    public function close(Ticket $ticket): void
    {
        $this->changeStatus($ticket, TicketStatus::CLOSED);
    }

    /**
     * Checks the status change before the reason is stored, so a refused change leaves no comment.
     *
     * @param Ticket $ticket
     * @param string $status
     * @param string|null $reason Null if the change needs none
     * @return void
     */
    private function changeStatus(Ticket $ticket, string $status, ?string $reason = null): void
    {
        $ticket = $this->requireTicket($ticket);
        if (!CustomerTicketPolicy::canChangeStatus($ticket, $status, $this->member())) {
            throw $this->denied();
        }

        if ($reason !== null) {
            $this->addComment($ticket, $reason);
        }

        $ticket->Status = $status;
        $ticket->write();
    }

    /**
     * Returns the current user.
     *
     * @return Member
     */
    private function member(): Member
    {
        return Security::getCurrentUser() ?? throw $this->denied();
    }

    /**
     * Loads the stored ticket again, so changes made to the given object are not written.
     *
     * @param Ticket $ticket
     * @return Ticket
     */
    private function requireTicket(Ticket $ticket): Ticket
    {
        return $this->getTickets()->byID((int) $ticket->ID) ?? throw $this->denied();
    }

    /**
     * Refuses customers who may only read, see {@see CustomerAccess::allows()}.
     *
     * @param string $action One of {@see CustomerAction}
     * @param Ticket $ticket
     * @return void
     */
    private function requireAction(string $action, Ticket $ticket): void
    {
        if (!TicketAccessPolicy::customerMay($action, (int) $ticket->ProjectID)) {
            throw $this->denied();
        }
    }

    /**
     * Checks all files before anything is stored.
     *
     * @param array<array<string, mixed>> $uploads
     * @return void
     */
    private function validateUploads(array $uploads): void
    {
        $limit = (int) static::config()->get('max_attachments');
        if (count($uploads) > $limit) {
            throw ValidationException::create(_t(
                __CLASS__ . '.TOO_MANY_FILES',
                'A maximum of {limit} files can be attached.',
                ['limit' => $limit]
            ));
        }

        foreach ($uploads as $file) {
            $upload = Upload::create();
            // Without this list a forbidden type is only refused after the ticket is stored
            $upload->getValidator()->setAllowedExtensions(File::getAllowedExtensions());
            $isComplete = !empty($file['name']) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
            if (!$isComplete || !$upload->validate($file)) {
                throw $this->uploadFailed((string) ($file['name'] ?? ''), $upload->getErrors());
            }
        }
    }

    /**
     * Stores the files and adds them to the record, which protects them.
     *
     * @param Ticket|TicketComment $record
     * @param Ticket $ticket
     * @param array<array<string, mixed>> $uploads
     * @return void
     */
    private function attach(Ticket|TicketComment $record, Ticket $ticket, array $uploads): void
    {
        foreach ($uploads as $tmpFile) {
            $file = File::create();
            $upload = Upload::create();
            $stored = $upload->loadIntoFile($tmpFile, $file, 'TicketSystem/Attachments/' . $ticket->TicketNumber);
            if (!$stored || !$file->isInDB()) {
                throw $this->uploadFailed((string) $tmpFile['name'], $upload->getErrors());
            }
            $record->Attachments()->add($file);
        }
    }

    /**
     * Names the file that could not be stored and the reasons, if known.
     *
     * @param string $name
     * @param array<string> $reasons
     * @return ValidationException
     */
    private function uploadFailed(string $name, array $reasons): ValidationException
    {
        $message = _t(
            __CLASS__ . '.UPLOAD_FAILED',
            'The file "{name}" could not be uploaded.',
            ['name' => $name]
        );

        return ValidationException::create(implode(' ', [$message, ...$reasons]));
    }

    /**
     * Does not reveal whether the record exists.
     *
     * @return PermissionFailureException
     */
    private function denied(): PermissionFailureException
    {
        return new PermissionFailureException(_t(
            __CLASS__ . '.ACCESS_DENIED',
            'The ticket is not available or this action is not allowed.'
        ));
    }
}
