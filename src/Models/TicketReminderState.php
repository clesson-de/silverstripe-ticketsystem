<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\TicketSystem\Constant\TicketReminderReason;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\ORM\DataObject;
use SilverStripe\Forms\FieldList;
use SilverStripe\Security\Permission;

/**
 * Tracks whether a ticket reminder predicate is active and its current episode.
 *
 * @property string $Reason
 * @property string $Episode
 * @property bool $Active
 * @property int $TicketID
 * @method Ticket Ticket()
 *
 * @package Clesson\TicketSystem
 * @subpackage Model
 */
class TicketReminderState extends DataObject
{
    private static string $table_name = 'TicketSystem_TicketReminderState';
    private static string $default_sort = '"ID" ASC';
    private static string $general_search_field = 'Reason';
    private static string $singular_name = 'Ticket reminder state';
    private static string $plural_name = 'Ticket reminder states';

    private static array $db = [
        'Reason' => 'Varchar(32)',
        'Episode' => 'Varchar(64)',
        'Active' => 'Boolean',
    ];

    private static array $has_one = [
        'Ticket' => Ticket::class,
    ];

    private static array $indexes = [
        'TicketReasonUnique' => [
            'type' => 'unique',
            'columns' => ['TicketID', 'Reason'],
        ],
    ];

    /**
     * Sets the initial inactive state.
     */
    public function populateDefaults(): void
    {
        parent::populateDefaults();
        $this->Active = false;
    }

    /**
     * Provides translated technical state labels.
     *
     * @param bool $includerelations
     * @return array<string, string>
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Reason'] = _t(__CLASS__ . '.REASON', 'Reminder reason');
        $labels['Episode'] = _t(__CLASS__ . '.EPISODE', 'Episode');
        $labels['Active'] = _t(__CLASS__ . '.ACTIVE', 'Active');
        $labels['Ticket'] = _t(__CLASS__ . '.TICKET', 'Ticket');
        $labels['ID'] = _t('Clesson\TicketSystem\Common.ID', 'ID');
        $labels['Created'] = _t('Clesson\TicketSystem\Common.CREATED', 'Created');
        $labels['LastEdited'] = _t('Clesson\TicketSystem\Common.LAST_EDITED', 'Last edited');
        return $labels;
    }

    /**
     * Validates persisted episode state identifiers.
     *
     * @return ValidationResult
     */
    public function validate(): ValidationResult
    {
        $result = parent::validate();
        if (!$this->TicketID || !in_array($this->Reason, TicketReminderReason::all(), true) || !$this->Episode) {
            $result->addError(_t(
                __CLASS__ . '.INVALID_STATE',
                'Ticket reminder state requires a ticket, known reason, and episode.'
            ));
        }
        return $result;
    }

    /**
     * Hides technical state fields from editable CMS relation tabs.
     *
     * @return FieldList
     */
    public function getCMSFields(): FieldList
    {
        return FieldList::create();
    }

    /**
     * Technical episode state is only visible to site administrators.
     *
     * @param mixed $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /**
     * Only internal task code creates episode state.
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
     * Technical episode state cannot be edited through the CMS.
     *
     * @param mixed $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        return false;
    }

    /**
     * Technical episode state cannot be deleted through the CMS.
     *
     * @param mixed $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return false;
    }
}
