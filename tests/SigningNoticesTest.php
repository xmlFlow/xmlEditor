<?php

namespace APP\plugins\generic\xmlEditor\tests;

use APP\plugins\generic\xmlEditor\SigningNotices;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../SigningNotices.php';

/**
 * The two read-only blocks the plugin adds to OJS pages. Both land inside a
 * Vue template, so the markup must be inert for HTML and for Vue.
 */
class SigningNoticesTest extends TestCase
{
    public function testWizardNoticeEscapesItsText(): void
    {
        $html = SigningNotices::wizardNotice('After <b>you</b> submit & "sign"');

        $this->assertStringContainsString('After &lt;b&gt;you&lt;/b&gt; submit &amp; &quot;sign&quot;', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }

    public function testWizardNoticeIsInertForVue(): void
    {
        $html = SigningNotices::wizardNotice('{{ constructor.constructor("alert(1)")() }}');

        $this->assertStringContainsString(' v-pre', $html);
    }

    public function testWizardNoticeHasNoFormControl(): void
    {
        // The notice informs only. It must never be able to block the submit.
        $html = SigningNotices::wizardNotice('Text');

        $this->assertDoesNotMatchRegularExpression('/<(input|button|form|select|textarea|script|a)\b/i', $html);
        $this->assertStringNotContainsString('required', $html);
    }

    public function testEmptyWizardTextGivesNothing(): void
    {
        $this->assertSame('', SigningNotices::wizardNotice('  '));
    }

    public function testAgreementTabEscapesLabelAndText(): void
    {
        $html = SigningNotices::agreementTab('Agree"ment <x>', 'signed on <i>2026</i>');

        $this->assertStringStartsWith('<tab id="xmlEditorAgreement" label="Agree&quot;ment &lt;x&gt;">', $html);
        $this->assertStringContainsString('signed on &lt;i&gt;2026&lt;/i&gt;', $html);
        $this->assertStringContainsString(' v-pre', $html);
        $this->assertStringEndsWith('</tab>', $html);
    }

    public function testLatestSignedDayPicksTheNewestValidDay(): void
    {
        $this->assertSame('2026-11-17', SigningNotices::latestSignedDay(['2026-03-01', '2026-11-17', '2025-12-31']));
    }

    public function testLatestSignedDayIgnoresAnythingThatIsNotADay(): void
    {
        $this->assertSame('2026-03-01', SigningNotices::latestSignedDay([null, '', '<script>', '2026-02-30', '9999-99-99', 5, '2026-03-01']));
        $this->assertNull(SigningNotices::latestSignedDay([]));
        $this->assertNull(SigningNotices::latestSignedDay([null, 'x']));
    }

    public function testFormatDayUsesAPhpDateFormat(): void
    {
        $this->assertSame('17.11.2026', SigningNotices::formatDay('2026-11-17', 'd.m.Y'));
    }

    public function testFormatDayFallsBackToTheIsoDay(): void
    {
        // A strftime format (older installs) or no format at all.
        $this->assertSame('2026-11-17', SigningNotices::formatDay('2026-11-17', '%Y-%m-%d'));
        $this->assertSame('2026-11-17', SigningNotices::formatDay('2026-11-17', ''));
        $this->assertSame('2026-11-17', SigningNotices::formatDay('2026-11-17', null));
    }
}
