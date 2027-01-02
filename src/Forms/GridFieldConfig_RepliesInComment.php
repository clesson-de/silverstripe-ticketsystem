<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form;

use Clesson\TicketSystem\Constant\CommentVisibility;
use Clesson\TicketSystem\Model\TicketComment;
use SilverStripe\Forms\GridField\GridFieldAddNewButton;
use SilverStripe\Forms\GridField\GridFieldButtonRow;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldDeleteAction;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\Forms\GridField\GridFieldEditButton;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;
use SilverStripe\ORM\FieldType\DBField;

/**
 * GridField configuration for managing replies in a TicketComment.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form
 */
class GridFieldConfig_RepliesInComment extends GridFieldConfig
{
    /**
     * Sets up all components for the replies GridField.
     */
    public function __construct()
    {
        parent::__construct();

        $this->addComponent(GridFieldButtonRow::create('before'));
        $this->addComponent(GridFieldToolbarHeader::create());
        $this->addComponent(GridFieldSortableHeader::create());
        $this->addComponent($this->buildDataColumns());
        $this->addComponent(GridFieldAddNewButton::create('toolbar-header-right'));
        $this->addComponent(GridFieldEditButton::create());
        $this->addComponent(GridFieldDeleteAction::create());
        $this->addComponent(GridFieldDetailForm::create());
    }

    /**
     * Builds the data columns component.
     *
     * @return GridFieldDataColumns
     */
    private function buildDataColumns(): GridFieldDataColumns
    {
        $dataColumns = GridFieldDataColumns::create();
        $dataColumns->setDisplayFields([
            'Author.Name' => [
                'title'    => _t(TicketComment::class . '.AUTHOR', 'Author'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->Author()?->getName() ?? '');
                },
            ],
            'CommentExcerpt' => [
                'title'    => _t(TicketComment::class . '.COMMENT', 'Comment'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', $record->getCommentExcerpt());
                },
            ],
            'CustomerVisible' => [
                'title'    => _t(TicketComment::class . '.VISIBILITY', 'Who may read this comment?'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('Varchar', CommentVisibility::label($record->getVisibility()));
                },
            ],
            'Created' => [
                'title'    => _t('Clesson\TicketSystem\Common.CREATED', 'Created'),
                'callback' => static function ($record, $column, $grid) {
                    return DBField::create_field('DBDatetime', $record->Created);
                },
            ],
        ]);

        return $dataColumns;
    }
}

