<?php

declare(strict_types=1);

namespace Clesson\TicketSystem\Tests\Forms;

use Clesson\TicketSystem\Constant\CommentVisibility;
use Clesson\TicketSystem\Form\GridFieldConfig_CommentsInTicket;
use Clesson\TicketSystem\Model\Project;
use Clesson\TicketSystem\Model\Ticket;
use Clesson\TicketSystem\Model\TicketComment;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldDataColumns;

/**
 * Writes comments through the forms of the CMS, where a mistake would show an internal text to the customer.
 */
class CommentFormTest extends FunctionalTest
{
    protected $usesDatabase = true;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logInWithPermission('ADMIN');
        $project = Project::create(['Name' => 'Website', 'Key' => 'WEB', 'Description' => 'Text']);
        $project->write();
        $this->ticket = Ticket::create(['Summary' => 'Broken', 'Description' => 'Text', 'ProjectID' => $project->ID]);
        $this->ticket->write();
    }

    /** A ticket without any comment accepts the first one. */
    public function testNewCommentOnTheTicket(): void
    {
        $this->assertSame(200, $this->get($this->listUrl() . '/item/new')->getStatusCode());
        $this->submit($this->listUrl(), 'Only for us', CommentVisibility::INTERNAL);
        $this->submit($this->listUrl(), 'For the customer', CommentVisibility::CUSTOMER);

        $this->assertSame([0, 1], $this->stored('Only for us', 'For the customer'));
        $this->assertSame((int) $this->ticket->ID, (int) TicketComment::get()->find('Comment', 'Only for us')->TicketID);
    }

    public function testNothingIsPreselectedAndTheChoiceIsRequired(): void
    {
        foreach ([$this->listUrl(), $this->repliesUrl($this->comment(true))] as $url) {
            $options = $this->options($url . '/item/new');
            $this->assertCount(2, $options);
            $this->assertStringNotContainsString('checked', implode('', $options));
            $this->submit($url, 'Forgotten', null);
            $this->assertNull(TicketComment::get()->find('Comment', 'Forgotten'));
        }
    }

    public function testRepliesToAVisibleComment(): void
    {
        $url = $this->repliesUrl($this->comment(true));
        $this->submit($url, 'Only for us', CommentVisibility::INTERNAL);
        $this->submit($url, 'For the customer', CommentVisibility::CUSTOMER);
        $this->assertSame([0, 1], $this->stored('Only for us', 'For the customer'));
    }

    /** There is nothing to choose, and a manipulated request changes nothing. */
    public function testReplyToAnInternalCommentStaysInternal(): void
    {
        $url = $this->repliesUrl($this->comment(false));
        $this->assertSame([], $this->options($url . '/item/new'));
        $this->submit($url, 'Plain', null);
        $this->submit($url, 'Manipulated', CommentVisibility::CUSTOMER);
        $this->assertSame([0, 0], $this->stored('Plain', 'Manipulated'));
    }

    public function testStoredChoiceIsShownAndCanBeChanged(): void
    {
        $comment = $this->comment(true);
        $url = $this->listUrl() . '/item/' . $comment->ID;
        $checked = array_values(array_filter($this->options($url), static fn (string $option): bool => str_contains($option, 'checked')));
        $this->assertCount(1, $checked);
        $this->assertStringContainsString(CommentVisibility::CUSTOMER, $checked[0]);

        $this->post($url . '/ItemEditForm', ['Comment' => 'Changed', 'Visibility' => CommentVisibility::INTERNAL, 'action_doSave' => 1]);
        $this->assertSame([0], $this->stored('Changed'));
    }

    public function testListKeepsTheTreeAndMarksInternalComments(): void
    {
        $first = $this->comment(true, 'First');
        $this->comment(false, 'Second');
        $this->comment(true, 'Reply to the first', (int) $first->ID);
        $list = $this->ticket->getTreeOrderedComments();
        $this->assertSame(['First', 'Reply to the first', 'Second'], $list->column('Comment'));

        $grid = GridField::create('Comments', '', $list, GridFieldConfig_CommentsInTicket::create());
        $columns = $grid->getConfig()->getComponentByType(GridFieldDataColumns::class);
        $marked = [];
        foreach ($list as $comment) {
            $marked[] = str_contains((string) $columns->getColumnContent($grid, $comment, 'CommentDisplay'), '>' . _t(TicketComment::class . '.INTERNAL', 'Internal') . '<');
        }
        $this->assertSame([false, false, true], $marked);
    }

    private function comment(bool $visible, string $text = 'Parent', int $parentID = 0): TicketComment
    {
        $comment = TicketComment::create(['Comment' => $text, 'TicketID' => $this->ticket->ID, 'CustomerVisible' => $visible, 'ParentCommentID' => $parentID]);
        $comment->write();

        return $comment;
    }

    private function listUrl(): string
    {
        return 'admin/tickets/EditForm/field/AllTickets/item/' . $this->ticket->ID . '/ItemEditForm/field/Comments';
    }

    private function repliesUrl(TicketComment $parent): string
    {
        return $this->listUrl() . '/item/' . $parent->ID . '/ItemEditForm/field/Replies';
    }

    private function submit(string $url, string $text, ?string $visibility): void
    {
        $this->post($url . '/item/new/ItemEditForm', array_filter(['Comment' => $text, 'Visibility' => $visibility, 'action_doSave' => 1]));
    }

    /**
     * @return list<string> The radio buttons of the choice
     */
    private function options(string $url): array
    {
        preg_match_all('/<input[^>]*name="Visibility"[^>]*>/', (string) $this->get($url)->getBody(), $matches);

        return $matches[0];
    }

    /**
     * @return list<int>
     */
    private function stored(string ...$texts): array
    {
        return array_map(static fn (string $text): int => (int) TicketComment::get()->find('Comment', $text)?->CustomerVisible, array_values($texts));
    }
}
