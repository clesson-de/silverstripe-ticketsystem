<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\TicketSystem\Constant\ProjectRole;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use Clesson\TicketSystem\Helper\TimeEstimateHelper;
use Clesson\TicketSystem\Service\NotificationFacade;
use Clesson\TicketSystem\Service\TicketReminderStateService;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * A work log entry recording time spent on a ticket.
 *
 * The time spent is entered as a human-readable string (e.g. "2h 30m")
 * and automatically converted to total minutes on save.
 *
 * @property string $TimeSpent
 * @property int $TimeSpentMinutes
 * @property string $Comment
 * @property int $TicketID
 * @property int $AuthorID
 * @property int $ActivityID
 *
 * @method Ticket Ticket()
 * @method Member Author()
 * @method Activity Activity()
 *
 * @property-read string $Title
 *
 * @package Clesson\TicketSystem
 * @subpackage Model
 */
class WorkLog extends DataObject
{
    /**
     * @inheritdoc
     */
    private static string $table_name = 'TicketSystem_WorkLog';

    /**
     * @inheritdoc
     */
    private static string $default_sort = '"Created" DESC';

    /**
     * @inheritdoc
     */
    private static string $singular_name = 'Work log';

    /**
     * @inheritdoc
     */
    private static string $plural_name = 'Work logs';

    /**
     * @inheritdoc
     */
    private static array $db = [
        'TimeSpent'        => 'Varchar(30)',
        'TimeSpentMinutes' => 'Int',
        'Comment'          => 'Text',
    ];

    /**
     * @inheritdoc
     */
    private static array $has_one = [
        'Ticket'   => Ticket::class,
        'Author'   => Member::class,
        'Activity' => Activity::class,
    ];

    /**
     * @inheritdoc
     */
    private static array $summary_fields = [
        'Author.Name',
        'TimeSpent',
        'CommentExcerpt',
        'Created',
    ];

    /**
     * Returns a display title.
     *
     * @return string
     */
    public function getTitle(): string
    {
        $author = $this->Author()?->getName() ?? '';
        return $author . ' — ' . $this->TimeSpent;
    }

    /**
     * Returns a truncated excerpt of the comment.
     *
     * @return string
     */
    public function getCommentExcerpt(): string
    {
        $text = strip_tags((string) $this->Comment);

        if (mb_strlen($text) > 60) {
            return mb_substr($text, 0, 60) . '…';
        }

        return $text;
    }

    /**
     * @inheritdoc
     */
    public function populateDefaults(): void
    {
        parent::populateDefaults();

        $currentUser = Security::getCurrentUser();
        if ($currentUser) {
            $this->AuthorID = $currentUser->ID;
        }
    }

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['TimeSpent']        = _t(__CLASS__ . '.TIME_SPENT', 'Time spent');
        $labels['TimeSpentMinutes'] = _t(__CLASS__ . '.TIME_SPENT_MINUTES', 'Time spent (minutes)');
        $labels['Comment']          = _t(__CLASS__ . '.COMMENT', 'Comment');
        $labels['CommentExcerpt']   = _t(__CLASS__ . '.COMMENT', 'Comment');
        $labels['Author']           = _t(__CLASS__ . '.AUTHOR', 'Author');
        $labels['Author.Name']      = _t(__CLASS__ . '.AUTHOR', 'Author');
        $labels['Activity']         = _t(__CLASS__ . '.ACTIVITY', 'Activity');
        $labels['Ticket']           = _t(__CLASS__ . '.TICKET', 'Ticket');
        $labels['ID']               = _t('Clesson\TicketSystem\Common.ID', 'ID');
        $labels['Created']          = _t('Clesson\TicketSystem\Common.CREATED', 'Created');
        $labels['LastEdited']       = _t('Clesson\TicketSystem\Common.LAST_EDITED', 'Last edited');
        return $labels;
    }

    /**
     * @inheritdoc
     */
    public function validate(): ValidationResult
    {
        $result = parent::validate();

        $ticket = $this->Ticket();
        if (!$ticket || !$ticket->exists() || $ticket->isArchived() || !TicketAccessPolicy::canAccessTicket($ticket)) {
            $result->addError(_t(
                TicketComment::class . '.TICKET_ACCESS_DENIED',
                'You do not have access to the selected ticket.'
            ));
        }

        if (!$this->TimeSpent) {
            $result->addError(_t(
                'SilverStripe\Forms\Form.FIELDISREQUIRED',
                '{name} is required',
                ['name' => $this->fieldLabel('TimeSpent')]
            ));
        }

        if (!$this->ActivityID) {
            $result->addError(_t(
                'SilverStripe\Forms\Form.FIELDISREQUIRED',
                '{name} is required',
                ['name' => $this->fieldLabel('Activity')]
            ));
        }

        return $result;
    }

    /**
     * Sets the author and converts time spent to minutes.
     *
     * @inheritdoc
     */
    public function onBeforeWrite(): void
    {
        parent::onBeforeWrite();

        if (!$this->AuthorID) {
            $currentUser = Security::getCurrentUser();
            if ($currentUser) {
                $this->AuthorID = $currentUser->ID;
            }
        }

        if ($this->isChanged('TimeSpent')) {
            $this->TimeSpentMinutes = TimeEstimateHelper::parseToMinutes((string) $this->TimeSpent);
        }
    }

    /**
     * Sends a warning notification when logged time exceeds the ticket estimate.
     *
     * @inheritdoc
     */
    public function onAfterWrite(): void
    {
        parent::onAfterWrite();

        $ticket = $this->Ticket();

        if ($ticket && $ticket->exists()) {
            (new TicketReminderStateService())->syncTicket($ticket);
            $timeFormatted = TimeEstimateHelper::formatFromMinutes((int) $this->TimeSpentMinutes);
            TicketLog::log($ticket, 'WORK_LOGGED', [
                'time' => $timeFormatted,
            ]);

            $this->notifyWorkLogStakeholders($ticket);
        }

        $this->notifyIfOverBudget();
    }

    /**
     * Re-evaluates worklog reminder episodes after a log is removed.
     */
    protected function onAfterDelete(): void
    {
        parent::onAfterDelete();
        $ticket = $this->Ticket();
        if ($ticket && $ticket->exists()) {
            (new TicketReminderStateService())->syncTicket($ticket);
        }
    }

    /**
     * Notifies ticket author about new work log (excluding the log author).
     *
     * @param Ticket $ticket
     * @return void
     */
    private function notifyWorkLogStakeholders(Ticket $ticket): void
    {
        $recipients = [];
        $seen = [];
        $logAuthorID = (int) $this->AuthorID;

        $seen[$logAuthorID] = true;

        $ticketAuthor = $ticket->Author();
        if ($ticketAuthor && $ticketAuthor->exists() && !isset($seen[$ticketAuthor->ID])) {
            if ($this->isMemberNotifiable((int) $ticketAuthor->ID, (int) $ticket->ProjectID)) {
                $recipients[] = $ticketAuthor;
            }
            $seen[$ticketAuthor->ID] = true;
        }

        if (empty($recipients)) {
            return;
        }

        $ticketNumber = $ticket->TicketNumber;
        $summary = $ticket->Summary;
        $timeFormatted = TimeEstimateHelper::formatFromMinutes((int) $this->TimeSpentMinutes);

        NotificationFacade::create()->sendTicketLocalizedInfo($ticket, $recipients, 'NotifyOnWorkLog', function (Member $recipient) use ($ticketNumber, $summary, $timeFormatted): array {
            $subject = _t(
                Ticket::class . '.WORK_LOG_NOTIFICATION_SUBJECT',
                'Work logged on {ticket}',
                ['ticket' => $ticketNumber]
            );

            $body = _t(
                Ticket::class . '.WORK_LOG_NOTIFICATION_BODY',
                'Hello {firstname}, {time} of work has been logged on ticket {ticket} "{summary}".',
                [
                    'firstname' => $recipient->FirstName,
                    'ticket'    => $ticketNumber,
                    'summary'   => $summary,
                    'time'      => $timeFormatted,
                ]
            );

            return [$subject, $body];
        });
    }

    /**
     * Checks if a member has work log notifications enabled for the project.
     *
     * @param int $memberID
     * @param int $projectID
     * @return bool
     */
    private function isMemberNotifiable(int $memberID, int $projectID): bool
    {
        if ($projectID <= 0 || $memberID <= 0) {
            return true;
        }

        $membership = ProjectMember::get()->filter([
            'ProjectID' => $projectID,
            'MemberID'  => $memberID,
        ])->first();

        if (!$membership) {
            return true;
        }

        return (bool) $membership->NotifyOnWorkLog;
    }

    /**
     * Checks if total logged time exceeds the estimate and notifies stakeholders.
     *
     * @return void
     */
    private function notifyIfOverBudget(): void
    {
        $ticket = $this->Ticket();

        if (!$ticket || !$ticket->exists()) {
            return;
        }

        $estimateMinutes = (int) $ticket->OriginalEstimateMinutes;

        if ($estimateMinutes <= 0) {
            return;
        }

        $totalLogged = $ticket->getTotalTimeSpentMinutes();

        if ($totalLogged <= $estimateMinutes) {
            return;
        }

        $recipients = $this->collectOverBudgetRecipients($ticket);

        if (empty($recipients)) {
            return;
        }

        $ticketNumber = $ticket->TicketNumber;
        $summary = $ticket->Summary;
        $estimateFormatted = TimeEstimateHelper::formatFromMinutes($estimateMinutes);
        $loggedFormatted = TimeEstimateHelper::formatFromMinutes($totalLogged);

        NotificationFacade::create()->sendTicketLocalizedWarning($ticket, $recipients, null, function (Member $recipient) use ($ticketNumber, $summary, $estimateFormatted, $loggedFormatted): array {
            $subject = _t(
                WorkLog::class . '.OVER_BUDGET_SUBJECT',
                'Time budget exceeded: {ticket}',
                ['ticket' => $ticketNumber]
            );

            $body = _t(
                WorkLog::class . '.OVER_BUDGET_BODY',
                'The ticket {ticket} "{summary}" has exceeded its time estimate. Estimated: {estimate}, logged: {logged}.',
                [
                    'ticket'   => $ticketNumber,
                    'summary'  => $summary,
                    'estimate' => $estimateFormatted,
                    'logged'   => $loggedFormatted,
                ]
            );

            return [$subject, $body];
        });
    }

    /**
     * Collects the project leads and ticket author as notification recipients.
     *
     * @param Ticket $ticket
     * @return array<Member>
     */
    private function collectOverBudgetRecipients(Ticket $ticket): array
    {
        $recipients = [];
        $addedIds = [];

        $author = $ticket->Author();
        if ($author && $author->exists()) {
            $recipients[] = $author;
            $addedIds[$author->ID] = true;
        }

        if ($ticket->ProjectID) {
            $leads = ProjectMember::get()->filter([
                'ProjectID' => $ticket->ProjectID,
                'Role'      => [ProjectRole::PROJECT_ADMIN, ProjectRole::PROJECT_LEAD],
            ]);

            foreach ($leads as $projectMember) {
                $member = $projectMember->Member();
                if ($member && $member->exists() && !isset($addedIds[$member->ID])) {
                    $recipients[] = $member;
                    $addedIds[$member->ID] = true;
                }
            }
        }

        return $recipients;
    }

    /**
     * @inheritdoc
     */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();

        $fields->removeByName(['TicketID', 'AuthorID', 'TimeSpentMinutes', 'ActivityID']);

        /** @var ReadonlyField $authorField */
        $authorField = ReadonlyField::create(
            'AuthorName',
            $this->fieldLabel('Author'),
            $this->Author()?->getName() ?? ''
        );

        /** @var DropdownField $activityField */
        $activityField = DropdownField::create(
            'ActivityID',
            $this->fieldLabel('Activity'),
            Activity::get()->map('ID', 'Name')
        )->setEmptyString(_t(__CLASS__ . '.SELECT_ACTIVITY', '-- Select activity --'));

        /** @var TextField $timeSpentField */
        $timeSpentField = TextField::create('TimeSpent', $this->fieldLabel('TimeSpent'))
            ->setDescription(_t(__CLASS__ . '.TIME_SPENT_DESCRIPTION', 'e.g. 2h 30m, 1d 4h, 30m'));

        /** @var TextField $commentField */
        $commentField = TextField::create('Comment', $this->fieldLabel('Comment'));

        $fields->addFieldsToTab('Root.Main', [$authorField, $activityField, $timeSpentField, $commentField]);

        return $fields;
    }

    /**
     * Ticket users and admins may log work.
     * Cannot log work on archived tickets.
     *
     * @param mixed $member
     * @param array $context
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        $ticket = $context['Parent'] ?? $this->Ticket();

        return $ticket instanceof Ticket && $ticket->exists()
            && !$ticket->isArchived()
            && TicketAccessPolicy::canAccessTicket($ticket, $member);
    }

    /**
     * Only the author or an admin may edit a work log.
     *
     * @param mixed $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        if (!$this->isInDB()) {
            return $this->canCreate($member);
        }

        $currentUser = $member ?: Security::getCurrentUser();
        $ticket = $this->Ticket();
        if (!$ticket || !$ticket->exists() || !TicketAccessPolicy::canAccessTicket($ticket, $currentUser)) {
            return false;
        }

        if (TicketAccessPolicy::isAdministrator($currentUser)) {
            return true;
        }

        return $currentUser && $currentUser->ID === $this->AuthorID;
    }

    /**
     * Only ticket administrators may delete work logs.
     *
     * @param mixed $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return TicketAccessPolicy::isAdministrator($member)
            && TicketAccessPolicy::canAccessTicket($this->Ticket(), $member);
    }

    /**
     * Any ticket user or admin may view work logs.
     *
     * @param mixed $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        if (!$this->isInDB()) {
            return $this->canCreate($member);
        }

        $ticket = $this->Ticket();
        return $ticket && $ticket->exists() && TicketAccessPolicy::canAccessTicket($ticket, $member);
    }
}
