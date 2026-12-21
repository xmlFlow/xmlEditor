<?php

use APP\plugins\generic\xmlEditor\comments\CommentsInput;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../../comments/CommentsInput.php';

/**
 * Reply and note rules of contract §3.3/§3.4, checked in OJS before the call
 * so the user gets the message without a round trip. pubReady checks again.
 */
class CommentsInputTest extends TestCase
{
    public function testAcceptsAReplyAndKeepsItUnchanged(): void
    {
        $this->assertSame(['ok' => true, 'value' => "  Added µm.\r\n\tThanks  "], CommentsInput::content("  Added µm.\r\n\tThanks  "));
    }

    public function testCountsCodePointsNotBytes(): void
    {
        $this->assertTrue(CommentsInput::content(str_repeat('ü', 5000))['ok']);
        $this->assertFalse(CommentsInput::content(str_repeat('ü', 5001))['ok']);
        $this->assertTrue(CommentsInput::note(str_repeat('ß', 2000))['ok']);
        $this->assertFalse(CommentsInput::note(str_repeat('ß', 2001))['ok']);
    }

    public function testRefusesEmptyWhitespaceAndNonStrings(): void
    {
        foreach (['', "   \n\t", "\u{00A0}\u{3000}\u{FEFF}", null, 5, ['x']] as $bad) {
            $this->assertSame(['ok' => false, 'error' => 'invalid_content'], CommentsInput::content($bad));
        }
    }

    public function testRefusesControlCharactersButTabLineFeedAndReturn(): void
    {
        foreach (["a\x00", "a\x08", "a\x0B", "a\x0C", "a\x0E", "a\x1F", "a\x7F"] as $bad) {
            $this->assertFalse(CommentsInput::content($bad)['ok'], bin2hex($bad));
            $this->assertFalse(CommentsInput::note($bad)['ok'], bin2hex($bad));
        }
        $this->assertTrue(CommentsInput::content("a\tb\nc\rd")['ok']);
    }

    public function testRefusesInvalidUtf8(): void
    {
        $this->assertFalse(CommentsInput::content("caf\xE9")['ok']);
        $this->assertFalse(CommentsInput::note("caf\xE9")['ok']);
    }

    public function testAnEmptyNoteIsNoNote(): void
    {
        $this->assertSame(['ok' => true, 'value' => null], CommentsInput::note(null));
        $this->assertSame(['ok' => true, 'value' => null], CommentsInput::note(''));
        $this->assertSame(['ok' => true, 'value' => 'Done'], CommentsInput::note('Done'));
    }

    public function testAWhitespaceOnlyNoteIsRefused(): void
    {
        $this->assertSame(['ok' => false, 'error' => 'invalid_note'], CommentsInput::note("  \n"));
        $this->assertSame(['ok' => false, 'error' => 'invalid_note'], CommentsInput::note(['x']));
    }

    public function testCommentIdsFollowTheContract(): void
    {
        $this->assertTrue(CommentsInput::isCommentId('7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11'));
        foreach (['', str_repeat('a', 37), '../x', 'a b', 'ä', "abc\n", null, 12] as $bad) {
            $this->assertFalse(CommentsInput::isCommentId($bad), var_export($bad, true));
        }
    }

    public function testSubmissionIdsFromThePathMustBeCanonicalDecimals(): void
    {
        $this->assertSame(42, CommentsInput::submissionId('42'));
        $this->assertSame(2147483647, CommentsInput::submissionId('2147483647'));
        foreach (['', '0', '042', '-1', '1.0', '2147483648', '1e3', ' 42', "42\n", null, ['42']] as $bad) {
            $this->assertNull(CommentsInput::submissionId($bad), var_export($bad, true));
        }
    }
}
