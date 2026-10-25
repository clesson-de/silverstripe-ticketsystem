<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * A log entry in the ticket activity log.
 *
 * Each entry records an action performed on a ticket — who did it, when,
 * and what happened. The message is assembled from a translation key and
 * a JSON-encoded data payload that supplies named placeholders.
 *
 * @property string $MessageKey
 * @property string $MessageData
 * @property int $TicketID
 * @property int $MemberID
 *
 * @method Ticket Ticket()
 * @method Member Member()
 *
 * @property-read string $Title
 * @property-read string $Message
 *
 * @package Clesson\TicketSystem
 * @subpackage Model
 */
class TicketLog extends DataObject
{
    /**
     * @inheritdoc
     */
    private static string $table_name = 'TicketSystem_TicketLog';

    /**
     * @inheritdoc
     */
    private static string $default_sort = '"Created" DESC';

    /**
     * @inheritdoc
     */
    private static string $singular_name = 'Log entry';

    /**
     * @inheritdoc
     */
    private static string $plural_name = 'Log entries';

    /**
     * @inheritdoc
     */
    private static array $db = [
        'MessageKey'  => 'Varchar(100)',
        'MessageData' => 'Text',
    ];

    /**
     * @inheritdoc
     */
    private static array $has_one = [
        'Ticket' => Ticket::class,
        'Member' => Member::class,
    ];

    /**
     * @inheritdoc
     */
    private static array $summary_fields = [
        'Created',
        'Member.Name',
        'Message',
    ];

    /**
     * Returns the translated, interpolated log message.
     *
     * @return string
     */
    public function getMessage(): string
    {
        $key = $this->MessageKey;

        if (!$key) {
            return '';
        }

        $data = $this->getDecodedData();
        if ($key === 'LINK_ADDED') {
            $target = !empty($data['targetTicketID'])
                ? Ticket::get()->byID((int) $data['targetTicketID'])
                : Ticket::get()->filter('TicketNumber', (string) ($data['ticket'] ?? ''))->first();
            if (!$target || !TicketAccessPolicy::canAccessTicket($target)) {
                return '';
            }
        }

        return _t(__CLASS__ . '.' . $key, $key, $data);
    }

    /**
     * Returns a display title for the log entry.
     *
     * @return string
     */
    public function getTitle(): string
    {
        $memberName = $this->Member()?->getName() ?? '';
        return $memberName . ' — ' . $this->getMessage();
    }

    /**
     * Decodes the JSON message data into an associative array.
     *
     * @return array<string, string|int>
     */
    public function getDecodedData(): array
    {
        $raw = (string) $this->MessageData;

        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['MessageKey']   = _t(__CLASS__ . '.MESSAGE_KEY', 'Message key');
        $labels['MessageData']  = _t(__CLASS__ . '.MESSAGE_DATA', 'Message data');
        $labels['Message']      = _t(__CLASS__ . '.MESSAGE', 'Message');
        $labels['Member']       = _t(__CLASS__ . '.MEMBER', 'Member');
        $labels['Member.Name']  = _t(__CLASS__ . '.MEMBER', 'Member');
        $labels['Ticket']       = _t(__CLASS__ . '.TICKET', 'Ticket');
        $labels['ID']           = _t('Clesson\TicketSystem\Common.ID', 'ID');
        $labels['Created']      = _t('Clesson\TicketSystem\Common.CREATED', 'Created');
        $labels['LastEdited']   = _t('Clesson\TicketSystem\Common.LAST_EDITED', 'Last edited');
        return $labels;
    }

    /**
     * @inheritdoc
     */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();

        $fields->removeByName(['TicketID', 'MemberID', 'MessageKey', 'MessageData']);

        /** @var ReadonlyField $memberField */
        $memberField = ReadonlyField::create('MemberName', $this->fieldLabel('Member'), $this->Member()?->getName() ?? '');

        /** @var ReadonlyField $messageField */
        $messageField = ReadonlyField::create('MessageDisplay', $this->fieldLabel('Message'), $this->getMessage());

        /** @var ReadonlyField $createdField */
        $createdField = ReadonlyField::create('CreatedDisplay', $this->fieldLabel('Created'), $this->Created);

        $fields->addFieldsToTab('Root.Main', [$createdField, $memberField, $messageField]);

        return $fields;
    }

    /**
     * Creates a log entry for a ticket.
     *
     * @param Ticket $ticket
     * @param string $messageKey Translation key (without class prefix)
     * @param array<string, string> $data Placeholder values for the translation
     * @return static
     */
    public static function log(Ticket $ticket, string $messageKey, array $data = []): static
    {
        $entry = static::create();
        $entry->TicketID   = $ticket->ID;
        $entry->MessageKey = $messageKey;
        $entry->MessageData = !empty($data) ? json_encode($data) : '';

        $currentUser = Security::getCurrentUser();
        if ($currentUser) {
            $entry->MemberID = $currentUser->ID;
        }

        $entry->write();

        return $entry;
    }

    /**
     * Log entries are created programmatically, never by end users.
     *
     * @param mixed $member
     * @param array $context
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        return TicketAccessPolicy::isAdministrator($member);
    }

    /**
     * Log entries are immutable.
     *
     * @param mixed $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        return false;
    }

    /**
     * Only ticket administrators may delete log entries.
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
     * Any ticket user or admin may view log entries.
     *
     * @param mixed $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        $ticket = $this->Ticket();
        return $ticket && $ticket->exists() && TicketAccessPolicy::canAccessTicket($ticket, $member);
    }
}
