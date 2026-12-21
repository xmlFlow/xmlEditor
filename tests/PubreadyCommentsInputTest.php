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

    /** @return array<string, array{0: mixed}> */
    public static function badCommentIds(): array
    {
        return [
            'slash' => ['a/b'],
            'query' => ['a?b'],
            'fragment' => ['a#b'],
            'encoded' => ['a%2Fb'],
            'newline' => ["abc\n"],
            'crlf' => ["a\r\nb"],
            'space' => ['a b'],
            'quote' => ['a"b'],
            'angle' => ['<b>'],
            'umlaut' => ['ä'],
            '37 chars' => [str_repeat('a', 37)],
            'int' => [5],
            'null' => [null],
            'array' => [['a']],
        ];
    }

    /** @dataProvider badCommentIds */
    #[\PHPUnit\Framework\Attributes\DataProvider('badCommentIds')]
    public function testACommentIdOutsideTheContractIsRefusedForEveryAction(mixed $commentId): void
    {
        foreach (['reply', 'resolve', 'reopen'] as $action) {
            $result = PubreadyCommentsInput::parse(['action' => $action, 'commentId' => $commentId, 'content' => 'x', 'note' => 'y']);
            $this->assertSame(['ok' => false, 'errorKey' => 'plugins.generic.xmlEditor.pubreadyComments.error.request'], $result);
        }
    }

    public function testLimitsCountCodePointsNotBytes(): void
    {
        $this->assertTrue(PubreadyCommentsInput::parse(['action' => 'reply', 'commentId' => self::ID, 'content' => str_repeat("\u{1F600}", 5000)])['ok']);
        $this->assertFalse(PubreadyCommentsInput::parse(['action' => 'reply', 'commentId' => self::ID, 'content' => str_repeat("\u{1F600}", 5001)])['ok']);
        $this->assertTrue(PubreadyCommentsInput::parse(['action' => 'resolve', 'commentId' => self::ID, 'note' => str_repeat('ß', 2000)])['ok']);
        $this->assertFalse(PubreadyCommentsInput::parse(['action' => 'resolve', 'commentId' => self::ID, 'note' => str_repeat('ß', 2001)])['ok']);
    }

    /** HTML is just text: it passes unchanged (the template escapes it on output). */
    public function testHtmlInATextIsKeptAsText(): void
    {
        $html = '<script>alert(1)</script> {{ 7*7 }} <a href="javascript:x">x</a>';
        $this->assertSame($html, PubreadyCommentsInput::parse(['action' => 'reply', 'commentId' => self::ID, 'content' => $html])['text']);
        $this->assertSame($html, PubreadyCommentsInput::parse(['action' => 'resolve', 'commentId' => self::ID, 'note' => $html])['text']);
    }

    public function testAnInvalidUtf8NoteIsRefused(): void
    {
        $this->assertSame(
            ['ok' => false, 'errorKey' => 'plugins.generic.xmlEditor.pubreadyComments.error.note'],
            PubreadyCommentsInput::parse(['action' => 'resolve', 'commentId' => self::ID, 'note' => "bad \xff"])
        );
    }

    public function testMoreSubmissionIdShapesAreRefused(): void
    {
        foreach ([['+1'], ['1.0'], ['0x1F'], ['１'], ["1\n"], ['4294967338'], ['99999999999'], [42], [null], ['42', 'extra']] as $args) {
            $result = PubreadyCommentsInput::submissionId($args);
            if ($args === ['42', 'extra']) {
                $this->assertSame(42, $result, 'only the first path part is the id');
                continue;
            }
            $this->assertNull($result, var_export($args, true));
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
