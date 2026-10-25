<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Model;

use Clesson\TicketSystem\Constant\ProjectRole;
use Clesson\TicketSystem\Service\TicketAccessPolicy;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\FieldList;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;

/**
 * Join model linking a Member to a Project with a specific role.
 *
 * @property string $Role
 * @property bool $NotifyOnOwnTicketStatusChange
 * @property bool $NotifyOnAssigned
 * @property bool $NotifyOnComment
 * @property bool $NotifyOnOverdue
 * @property bool $NotifyOnSlaEscalation
 * @property bool $NotifyOnWorklogReminder
 * @property bool $NotifyOnNewTicket
 * @property bool $NotifyOnLink
 * @property bool $NotifyOnWorkLog
 * @property int $ProjectID
 * @property int $MemberID
 *
 * @method Project Project()
 * @method Member Member()
 *
 * @property-read string $Title
 *
 * @package Clesson\TicketSystem
 * @subpackage Model
 */
class ProjectMember extends DataObject
{
    /**
     * @inheritdoc
     */
    private static string $table_name = 'TicketSystem_ProjectMember';

    /**
     * @inheritdoc
     */
    private static string $default_sort = '"Role" ASC';

    /**
     * @inheritdoc
     */
    private static string $singular_name = 'Project member';

    /**
     * @inheritdoc
     */
    private static string $plural_name = 'Project members';

    /**
     * @inheritdoc
     */
    private static array $db = [
        'Role'                          => 'Varchar(20)',
        'NotifyOnOwnTicketStatusChange' => 'Boolean',
        'NotifyOnAssigned'              => 'Boolean',
        'NotifyOnComment'               => 'Boolean',
        'NotifyOnOverdue'               => 'Boolean',
        'NotifyOnSlaEscalation'         => 'Boolean',
        'NotifyOnWorklogReminder'       => 'Boolean',
        'NotifyOnNewTicket'             => 'Boolean',
        'NotifyOnLink'                  => 'Boolean',
        'NotifyOnWorkLog'               => 'Boolean',
    ];

    /**
     * @inheritdoc
     */
    private static array $has_one = [
        'Project' => Project::class,
        'Member'  => Member::class,
    ];

    /**
     * @inheritdoc
     */
    private static array $summary_fields = [
        'Member.Name',
        'Member.Email',
        'RoleLabel',
    ];

    /**
     * @inheritdoc
     */
    public function populateDefaults(): void
    {
        parent::populateDefaults();
        $this->Role = ProjectRole::MEMBER;
        $this->NotifyOnOwnTicketStatusChange = true;
        $this->NotifyOnAssigned = true;
        $this->NotifyOnComment = true;
        $this->NotifyOnOverdue = true;
        $this->NotifyOnSlaEscalation = true;
        $this->NotifyOnWorklogReminder = true;
        $this->NotifyOnNewTicket = true;
        $this->NotifyOnLink = true;
        $this->NotifyOnWorkLog = true;
    }

    /**
     * Returns a display title.
     *
     * @return string
     */
    public function getTitle(): string
    {
        $name = $this->Member()?->getName() ?? '';
        return $name . ' (' . ProjectRole::label($this->Role) . ')';
    }

    /**
     * Returns the translated role label.
     *
     * @return string
     */
    public function getRoleLabel(): string
    {
        return ProjectRole::label($this->Role);
    }

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Role']                          = _t(__CLASS__ . '.ROLE', 'Role');
        $labels['RoleLabel']                     = _t(__CLASS__ . '.ROLE', 'Role');
        $labels['Member']                        = _t(__CLASS__ . '.MEMBER', 'Member');
        $labels['Member.Name']                   = _t(__CLASS__ . '.MEMBER', 'Member');
        $labels['Member.Email']                  = _t(__CLASS__ . '.EMAIL', 'Email');
        $labels['Project']                       = _t(__CLASS__ . '.PROJECT', 'Project');
        $labels['NotifyOnOwnTicketStatusChange'] = _t(__CLASS__ . '.NOTIFY_ON_OWN_TICKET_STATUS_CHANGE', 'Notify when my ticket changes status');
        $labels['NotifyOnAssigned']              = _t(__CLASS__ . '.NOTIFY_ON_ASSIGNED', 'Notify when a ticket is assigned to me');
        $labels['NotifyOnComment']               = _t(__CLASS__ . '.NOTIFY_ON_COMMENT', 'Notify on new comments');
        $labels['NotifyOnOverdue']               = _t(__CLASS__ . '.NOTIFY_ON_OVERDUE', 'Notify on overdue tickets');
        $labels['NotifyOnSlaEscalation']         = _t(__CLASS__ . '.NOTIFY_ON_SLA_ESCALATION', 'Notify on SLA escalation');
        $labels['NotifyOnWorklogReminder']       = _t(__CLASS__ . '.NOTIFY_ON_WORKLOG_REMINDER', 'Remind me to log work');
        $labels['NotifyOnNewTicket']             = _t(__CLASS__ . '.NOTIFY_ON_NEW_TICKET', 'Notify when a new ticket is created');
        $labels['NotifyOnLink']                  = _t(__CLASS__ . '.NOTIFY_ON_LINK', 'Notify when a ticket is linked');
        $labels['NotifyOnWorkLog']               = _t(__CLASS__ . '.NOTIFY_ON_WORK_LOG', 'Notify when work is logged');
        $labels['ID']                            = _t('Clesson\TicketSystem\Common.ID', 'ID');
        $labels['Created']                       = _t('Clesson\TicketSystem\Common.CREATED', 'Created');
        $labels['LastEdited']                    = _t('Clesson\TicketSystem\Common.LAST_EDITED', 'Last edited');
        return $labels;
    }

    /**
     * @inheritdoc
     */
    public function validate(): ValidationResult
    {
        $result = parent::validate();

        if (!$this->MemberID) {
            $result->addError(_t(
                'SilverStripe\Forms\Form.FIELDISREQUIRED',
                '{name} is required',
                ['name' => $this->fieldLabel('Member')]
            ));
        }

        if (!$this->Role) {
            $result->addError(_t(
                'SilverStripe\Forms\Form.FIELDISREQUIRED',
                '{name} is required',
                ['name' => $this->fieldLabel('Role')]
            ));
        }

        if (
            $this->isInDB()
            && !TicketAccessPolicy::isAdministrator()
            && (
                $this->isChanged('Role')
                || $this->isChanged('ProjectID')
                || $this->isChanged('MemberID')
            )
        ) {
            $result->addError(_t(
                __CLASS__ . '.MEMBERSHIP_ADMIN_ONLY',
                'Only ticket administrators may change project membership or role.'
            ));
        }

        return $result;
    }

    /**
     * @inheritdoc
     */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();

        $fields->removeByName([
            'ProjectID', 'MemberID', 'Role',
            'NotifyOnOwnTicketStatusChange', 'NotifyOnAssigned', 'NotifyOnComment',
            'NotifyOnOverdue', 'NotifyOnSlaEscalation', 'NotifyOnWorklogReminder',
            'NotifyOnNewTicket', 'NotifyOnLink', 'NotifyOnWorkLog',
        ]);

        /** @var CheckboxField $notifyOnOwnTicketStatusChangeField */
        $notifyOnOwnTicketStatusChangeField = CheckboxField::create(
            'NotifyOnOwnTicketStatusChange',
            $this->fieldLabel('NotifyOnOwnTicketStatusChange')
        );

        /** @var CheckboxField $notifyOnAssignedField */
        $notifyOnAssignedField = CheckboxField::create(
            'NotifyOnAssigned',
            $this->fieldLabel('NotifyOnAssigned')
        );

        /** @var CheckboxField $notifyOnCommentField */
        $notifyOnCommentField = CheckboxField::create(
            'NotifyOnComment',
            $this->fieldLabel('NotifyOnComment')
        );

        /** @var CheckboxField $notifyOnOverdueField */
        $notifyOnOverdueField = CheckboxField::create(
            'NotifyOnOverdue',
            $this->fieldLabel('NotifyOnOverdue')
        );

        /** @var CheckboxField $notifyOnSlaEscalationField */
        $notifyOnSlaEscalationField = CheckboxField::create(
            'NotifyOnSlaEscalation',
            $this->fieldLabel('NotifyOnSlaEscalation')
        );

        /** @var CheckboxField $notifyOnWorklogReminderField */
        $notifyOnWorklogReminderField = CheckboxField::create(
            'NotifyOnWorklogReminder',
            $this->fieldLabel('NotifyOnWorklogReminder')
        );

        /** @var CheckboxField $notifyOnNewTicketField */
        $notifyOnNewTicketField = CheckboxField::create(
            'NotifyOnNewTicket',
            $this->fieldLabel('NotifyOnNewTicket')
        );

        /** @var CheckboxField $notifyOnLinkField */
        $notifyOnLinkField = CheckboxField::create(
            'NotifyOnLink',
            $this->fieldLabel('NotifyOnLink')
        );

        /** @var CheckboxField $notifyOnWorkLogField */
        $notifyOnWorkLogField = CheckboxField::create(
            'NotifyOnWorkLog',
            $this->fieldLabel('NotifyOnWorkLog')
        );

        $fields->addFieldsToTab('Root.Main', [
            $notifyOnOwnTicketStatusChangeField,
            $notifyOnAssignedField,
            $notifyOnCommentField,
            $notifyOnOverdueField,
            $notifyOnSlaEscalationField,
            $notifyOnWorklogReminderField,
            $notifyOnNewTicketField,
            $notifyOnLinkField,
            $notifyOnWorkLogField,
        ]);

        return $fields;
    }

    /**
     * Only ticket administrators may add project members.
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
     * Only ticket administrators may edit project members.
     *
     * @param mixed $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        if (TicketAccessPolicy::isAdministrator($member)) {
            return true;
        }

        $currentMember = $member ?: Security::getCurrentUser();

        return $currentMember instanceof Member
            && (int) $currentMember->ID === (int) $this->MemberID
            && TicketAccessPolicy::canAccessProject((int) $this->ProjectID, $currentMember);
    }

    /**
     * Only ticket administrators may remove project members.
     * The project author cannot be removed.
     *
     * @param mixed $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        $project = $this->Project();

        if ($project && $project->exists() && $this->MemberID === $project->AuthorID) {
            return false;
        }

        return TicketAccessPolicy::isAdministrator($member)
            && TicketAccessPolicy::canAccessProject((int) $this->ProjectID, $member);
    }

    /**
     * Any ticket user or admin may view project members.
     *
     * @param mixed $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        return TicketAccessPolicy::canAccessProject((int) $this->ProjectID, $member);
    }
}
