<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/AgreementStatus.inc.php';

/**
 * The read-only "Publishing agreement" line in the editorial workflow.
 * Pure: no OJS classes are loaded.
 */
class AgreementStatusTest extends TestCase
{
    public function testShowsTheSigningDate(): void
    {
        $html = AgreementStatus::html('2026-11-17', 'Publishing agreement: signed on {$date}, filed in the submission library.', 'unused');

        $this->assertSame(
            '<div class="xmlEditor-agreement-status" v-pre><p>Publishing agreement: signed on 2026-11-17, filed in the submission library.</p></div>',
            $html
        );
    }

    public function testFallsBackToTheTextWithoutADate(): void
    {
        $html = AgreementStatus::html(null, 'unused {$date}', 'Publishing agreement: signed, filed in the submission library.');

        $this->assertStringContainsString('<p>Publishing agreement: signed, filed in the submission library.</p>', $html);
    }

    public function testEverythingIsEscaped(): void
    {
        $html = AgreementStatus::html('<b>', '<script>x</script> {$date} {{ evil }}', 'x');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        // v-pre keeps Vue from evaluating {{ }} inside the workflow page.
        $this->assertStringContainsString(' v-pre>', $html);
    }

    public function testAnUntranslatedKeyRendersNothing(): void
    {
        $this->assertSame('', AgreementStatus::html('2026-11-17', '##plugins.generic.xmlEditor.agreement.signedOn##', 'x'));
        $this->assertSame('', AgreementStatus::html(null, 'x', '##plugins.generic.xmlEditor.agreement.signed##'));
        $this->assertSame('', AgreementStatus::html(null, 'x', ''));
    }

    public function testRequestedSubmissionIdIsAPositiveIntegerOrNull(): void
    {
        $this->assertSame(17, AgreementStatus::submissionIdFromArgs(['17']));
        $this->assertSame(17, AgreementStatus::submissionIdFromArgs(['17', '5']));
        $this->assertNull(AgreementStatus::submissionIdFromArgs([]));
        $this->assertNull(AgreementStatus::submissionIdFromArgs(['0']));
        $this->assertNull(AgreementStatus::submissionIdFromArgs(['17abc']));
        $this->assertNull(AgreementStatus::submissionIdFromArgs(['-3']));
        $this->assertNull(AgreementStatus::submissionIdFromArgs(null));
    }
}
