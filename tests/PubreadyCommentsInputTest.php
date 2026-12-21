<?php

use APP\plugins\generic\xmlEditor\PubreadyCommentsInput;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyCommentsInput.php';

/**
 * The form posts of the comments page, checked with the contract's rules
 * (§3.3–3.5) before anything is sent, so a refused text stays in the form.
 */
class PubreadyCommentsInputTest extends TestCase
{
    private const ID = '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11';

    public function testReplyKeepsTheTextUnchanged(): void
    {
        $text = "  Danke – 5 µm.\r\nZweite Zeile\t ";
        $this->assertSame(
            ['ok' => true, 'action' => 'reply', 'commentId' => self::ID, 'text' => $text],
            PubreadyCommentsInput::parse(['action' => 'reply', 'commentId' => self::ID, 'content' => $text])
        );
    }

    public function testReplyNeedsRealText(): void
    {
        foreach (['', "  \n\t ", null, ['x'], str_repeat('ü', 5001), "bad\x07bell", "nul\x00", "del\x7f", "bad \xff utf8"] as $content) {
            $result = PubreadyCommentsInput::parse(['action' => 'reply', 'commentId' => self::ID, 'content' => $content]);
            $this->assertFalse($result['ok'], var_export($content, true));
            $this->assertSame('plugins.generic.xmlEditor.pubreadyComments.error.content', $result['errorKey']);
        }
        $this->assertTrue(PubreadyCommentsInput::parse(['action' => 'reply', 'commentId' => self::ID, 'content' => str_repeat('ü', 5000)])['ok']);
    }

    public function testResolveNoteIsOptional(): void
    {
        $this->assertSame(
            ['ok' => true, 'action' => 'resolve', 'commentId' => self::ID, 'text' => null],
            PubreadyCommentsInput::parse(['action' => 'resolve', 'commentId' => self::ID, 'note' => ''])
        );
        $this->assertNull(PubreadyCommentsInput::parse(['action' => 'resolve', 'commentId' => self::ID])['text']);
        $this->assertSame('Done.', PubreadyCommentsInput::parse(['action' => 'resolve', 'commentId' => self::ID, 'note' => 'Done.'])['text']);
    }

    public function testResolveNoteRules(): void
    {
        foreach ([' ', str_repeat('a', 2001), "x\x1b", ['a']] as $note) {
            $result = PubreadyCommentsInput::parse(['action' => 'resolve', 'commentId' => self::ID, 'note' => $note]);
            $this->assertFalse($result['ok']);
            $this->assertSame('plugins.generic.xmlEditor.pubreadyComments.error.note', $result['errorKey']);
        }
    }

    public function testReopenTakesNoText(): void
    {
        $this->assertSame(
            ['ok' => true, 'action' => 'reopen', 'commentId' => self::ID, 'text' => null],
            PubreadyCommentsInput::parse(['action' => 'reopen', 'commentId' => self::ID, 'content' => 'ignored'])
        );
    }

    public function testUnknownActionOrBadCommentIdIsRefused(): void
    {
        foreach ([
            ['action' => 'delete', 'commentId' => self::ID],
            ['action' => 'reopen', 'commentId' => '../x'],
            ['action' => 'reopen', 'commentId' => ''],
            ['action' => 'reopen'],
            ['action' => ['reopen'], 'commentId' => self::ID],
        ] as $post) {
            $result = PubreadyCommentsInput::parse($post);
            $this->assertFalse($result['ok']);
            $this->assertSame('plugins.generic.xmlEditor.pubreadyComments.error.request', $result['errorKey']);
        }
    }

    public function testSubmissionIdFromThePath(): void
    {
        $this->assertSame(42, PubreadyCommentsInput::submissionId(['42']));
        $this->assertSame(2147483647, PubreadyCommentsInput::submissionId(['2147483647']));
        foreach ([[], [''], ['0'], ['042'], ['-1'], ['1e3'], ['2147483648'], [' 4'], [['4']]] as $args) {
            $this->assertNull(PubreadyCommentsInput::submissionId($args), var_export($args, true));
        }
    }
}
