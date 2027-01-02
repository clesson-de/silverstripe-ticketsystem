<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Form;

use Clesson\Silverstripe\Forms\GridField\GridFieldTabLoader;
use Clesson\TicketSystem\Model\TicketComment;
use SilverStripe\Forms\GridField\GridFieldAddNewButton;
use SilverStripe\Forms\GridField\GridFieldButtonRow;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldDeleteAction;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\Forms\GridField\GridFieldEditButton;
use SilverStripe\Forms\GridField\GridFieldPaginator;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;
use SilverStripe\ORM\FieldType\DBField;

/**
 * GridField configuration for managing comments in a Ticket.
 *
 * Displays comments hierarchically with visual indentation for replies.
 *
 * @package Clesson\TicketSystem
 * @subpackage Form
 */
class GridFieldConfig_CommentsInTicket extends GridFieldConfig
{
    /**
     * Sets up all components for the comments GridField.
     */
    public function __construct()
    {
        parent::__construct();
        $this->addComponent(GridFieldTabLoader::create());

        $this->addComponent(GridFieldButtonRow::create('before'));
        $this->addComponent(GridFieldToolbarHeader::create());
        $this->addComponent($this->buildDataColumns());
        $this->addComponent(GridFieldAddNewButton::create('toolbar-header-right'));
        $this->addComponent(GridFieldEditButton::create());
        $this->addComponent(GridFieldDeleteAction::create());
        $this->addComponent(GridFieldDetailForm::create());
        $this->addComponent(GridFieldPaginator::create(30));
    }

    /**
     * Builds a single rendered column showing author, customer visibility, comment excerpt, and indent.
     *
     * @return GridFieldDataColumns
     */
    private function buildDataColumns(): GridFieldDataColumns
    {
        $dataColumns = GridFieldDataColumns::create();
        $dataColumns->setDisplayFields([
            'CommentDisplay' => [
                'title'    => '',
                'callback' => static function ($record, $column, $grid) {
                    /** @var TicketComment $record */
                    $level = $record->getNestingLevel();
                    $indent = $level * 24;

                    $author = htmlspecialchars($record->Author()?->getName() ?? '', ENT_QUOTES, 'UTF-8');
                    $excerpt = htmlspecialchars($record->getCommentExcerpt(), ENT_QUOTES, 'UTF-8');
                    $created = htmlspecialchars($record->obj('Created')->Nice(), ENT_QUOTES, 'UTF-8');
                    $replies = $record->Replies()->count();

                    $replyBadge = '';
                    if ($replies > 0) {
                        $replyLabel = _t(TicketComment::class . '.REPLIES_COUNT', 'Replies');
                        $replyBadge = ' <span style="font-size:0.75em;color:#555;background:#eee;padding:1px 6px;border-radius:3px;">'
                            . $replies . ' ' . $replyLabel
                            . '</span>';
                    }

                    $visibleBadge = self::buildVisibilityBadge($record);

                    $levelIndicator = $level > 0
                        ? '<span style="color:#aaa;margin-right:4px;">↳</span>'
                        : '';

                    $html = '<div style="padding:4px 0;margin-left:' . $indent . 'px;">'
                        . '<div>' . $levelIndicator . '<strong>' . $author . '</strong>' . $visibleBadge . $replyBadge . '</div>'
                        . '<div style="margin-top:2px;">' . $excerpt . '</div>'
                        . '<div style="font-size:0.8em;color:#888;margin-top:2px;">' . $created . '</div>'
                        . '</div>';

                    return DBField::create_field('HTMLFragment', $html);
                },
            ],
        ]);

        return $dataColumns;
    }

    /**
     * Marks every comment, so that a mistake is noticed in the list.
     *
     * @param TicketComment $comment
     * @return string
     */
    private static function buildVisibilityBadge(TicketComment $comment): string
    {
        [$label, $colors] = $comment->CustomerVisible
            ? [$comment->fieldLabel('CustomerVisible'), 'color:#0f5132;background:#d1e7dd']
            : [_t(TicketComment::class . '.INTERNAL', 'Internal'), 'color:#664d03;background:#fff3cd'];

        return sprintf(
            ' <span style="font-size:0.75em;%s;padding:1px 6px;border-radius:3px;">%s</span>',
            $colors,
            htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
        );
    }
}
