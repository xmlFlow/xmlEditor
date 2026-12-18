<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/SigningNotice.inc.php';

/**
 * The one line added to the submission acknowledgement e-mail.
 * Pure: no OJS classes are loaded.
 */
class SigningNoticeTest extends TestCase
{
    private const LINE = 'The publisher will send you the publishing agreement for electronic signature by e-mail.';

    public function testOnlyTheSubmissionAcknowledgementIsAnnotated(): void
    {
        $this->assertTrue(SigningNotice::appliesTo('SUBMISSION_ACK'));

        foreach (['SUBMISSION_ACK_NOT_USER', 'EDITOR_DECISION_ACCEPT', 'submission_ack', '', null, 12] as $key) {
            $this->assertFalse(SigningNotice::appliesTo($key));
        }
    }

    public function testAppendsOneEscapedParagraph(): void
    {
        $body = 'Dear Ada,<br/>thank you.';

        $this->assertSame(
            $body . '<br/><br/>' . self::LINE,
            SigningNotice::appendTo($body, self::LINE)
        );
    }

    public function testTheLineIsEscapedForHtml(): void
    {
        $out = SigningNotice::appendTo('Body', 'A <b>bold</b> & "quoted" line');

        $this->assertSame('Body<br/><br/>A &lt;b&gt;bold&lt;/b&gt; &amp; &quot;quoted&quot; line', $out);
    }

    public function testDoesNotAppendTwice(): void
    {
        $once = SigningNotice::appendTo('Body', self::LINE);

        $this->assertSame($once, SigningNotice::appendTo($once, self::LINE));
    }

    public function testAnEmptyLineChangesNothing(): void
    {
        $this->assertSame('Body', SigningNotice::appendTo('Body', ''));
        $this->assertSame('Body', SigningNotice::appendTo('Body', '   '));
        $this->assertSame('Body', SigningNotice::appendTo('Body', null));
    }

    public function testAnUntranslatedKeyIsNeverMailed(): void
    {
        // OJS returns "##key##" for a locale key it cannot resolve.
        $this->assertSame('Body', SigningNotice::appendTo('Body', '##plugins.generic.xmlEditor.signing.authorNotice##'));
    }
}
