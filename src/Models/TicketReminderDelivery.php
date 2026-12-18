<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\TicketSystem\Constant\TicketReminderReason;
use Clesson\TicketSystem\Constant\TicketReminderStatus;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\FieldList;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;

/**
 * Holds an atomic claim and outcome for one ticket, recipient, reason, and episode.
 *
 * @property string $Reason
 * @property string $Episode
 * @property string $Status
 * @property string $ClaimToken
 * @property string $Diagnostic
 * @property int $AttemptCount
 * @property string|null $ClaimedAt
 * @property string|null $SentAt
 * @property string|null $NextEligibleAt
 * @property int $TicketID
 * @property int $MemberID
 * @method Ticket Ticket()
 * @method Member Member()
 *
 * @package Clesson\TicketSystem
 * @subpackage Model
 */
class TicketReminderDelivery extends DataObject
{
    private static string $table_name = 'TicketSystem_TicketReminderDelivery';
    private static string $default_sort = '"ID" DESC';
    private static string $general_search_field = 'Reason';
    private static string $singular_name = 'Ticket reminder delivery';
    private static string $plural_name = 'Ticket reminder deliveries';

    private static array $db = [
        'Reason' => 'Varchar(32)',
        'Episode' => 'Varchar(64)',
        'Status' => 'Varchar(16)',
        'ClaimToken' => 'Varchar(64)',
        'Diagnostic' => 'Varchar(255)',
        'AttemptCount' => 'Int',
        'ClaimedAt' => 'DBDatetime',
        'SentAt' => 'DBDatetime',
        'NextEligibleAt' => 'DBDatetime',
    ];

    private static array $has_one = [
        'Ticket' => Ticket::class,
        'Member' => Member::class,
    ];

    private static array $indexes = [
        'TicketMemberReasonEpisodeUnique' => [
            'type' => 'unique',
            'columns' => ['TicketID', 'MemberID', 'Reason', 'Episode'],
        ],
    ];

    /**
     * Sets initial attempt state.
     */
    public function populateDefaults(): void
    {
        parent::populateDefaults();
        $this->Status = TicketReminderStatus::FAILED;
        $this->AttemptCount = 0;
    }

    /**
     * Provides translated technical delivery labels.
     *
     * @param bool $includerelations
     * @return array<string, string>
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        foreach ([
            'Reason' => 'Reminder reason',
            'Episode' => 'Episode',
            'Status' => 'Delivery status',
            'ClaimToken' => 'Claim token',
            'Diagnostic' => 'Diagnostic',
            'AttemptCount' => 'Attempt count',
            'ClaimedAt' => 'Claimed at',
            'SentAt' => 'Last accepted handoff',
            'NextEligibleAt' => 'Next eligible at',
            'Ticket' => 'Ticket',
            'Member' => 'Recipient',
        ] as $field => $label) {
            $labels[$field] = _t(__CLASS__ . '.' . strtoupper(preg_replace('/(?<=[a-z])(?=[A-Z])/', '_', $field)), $label);
        }
        $labels['ID'] = _t('Clesson\TicketSystem\Common.ID', 'ID');
        $labels['Created'] = _t('Clesson\TicketSystem\Common.CREATED', 'Created');
        $labels['LastEdited'] = _t('Clesson\TicketSystem\Common.LAST_EDITED', 'Last edited');
        return $labels;
    }

    /**
     * Validates delivery tuple and status identifiers.
     *
     * @return ValidationResult
     */
    public function validate(): ValidationResult
    {
        $result = parent::validate();
        $validStatus = in_array($this->Status, [
            TicketReminderStatus::RESERVED,
            TicketReminderStatus::SENT,
            TicketReminderStatus::FAILED,
            TicketReminderStatus::UNKNOWN,
        ], true);
        if (
            !$this->TicketID
            || !$this->MemberID
            || !in_array($this->Reason, TicketReminderReason::all(), true)
            || !$this->Episode
            || !$validStatus
            || !$this->ClaimToken
        ) {
            $result->addError(_t(
                __CLASS__ . '.INVALID_DELIVERY',
                'Ticket reminder delivery requires a complete tuple and known status.'
            ));
        }
        return $result;
    }

    /**
     * Hides technical claim details from editable CMS relation tabs.
     *
     * @return FieldList
     */
    public function getCMSFields(): FieldList
    {
        return FieldList::create();
    }

    /**
     * Technical delivery diagnostics are visible only to site administrators.
     *
     * @param mixed $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /**
     * Only internal task code creates delivery state.
     *
     * @param mixed $member
     * @param array $context
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /**
     * Technical delivery state cannot be edited through the CMS.
     *
     * @param mixed $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        return false;
    }

    /**
     * Technical delivery state cannot be deleted through the CMS.
     *
     * @param mixed $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return false;
    }
}
