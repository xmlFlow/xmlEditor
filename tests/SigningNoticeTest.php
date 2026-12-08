<?php

use APP\plugins\generic\xmlEditor\SigningNotice;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../SigningNotice.php';

class SigningNoticeTest extends TestCase
{
    public function testRendersNothingWhenTheSettingIsOff(): void
    {
        $this->assertSame('', SigningNotice::reviewSectionHtml(false, SigningNotice::REVIEW_STEP, 'Text'));
    }

    public function testRendersOnceOnTheLastReviewStepOnly(): void
    {
        foreach (['details', 'files', 'contributors', 'reviewerSuggestions', ''] as $step) {
            $this->assertSame('', SigningNotice::reviewSectionHtml(true, $step, 'Text'), $step);
        }
        $this->assertStringContainsString('Text', SigningNotice::reviewSectionHtml(true, 'editors', 'Text'));
    }

    public function testEscapesTheTextAndCarriesNoVueSyntax(): void
    {
        $html = SigningNotice::reviewSectionHtml(true, 'editors', '<script>x</script> {{ evil }} & "q"');

        $this->assertStringNotContainsString('<script>', $html);
        // The hook output lands inside a Vue-compiled template; v-pre keeps
        // Vue from reading the text as a template expression.
        $this->assertMatchesRegularExpression('/^<div[^>]* v-pre[ >]/', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('&amp;', $html);
    }

    public function testFallsBackToEnglishWhenTheLocaleKeyIsMissing(): void
    {
        $this->assertSame(SigningNotice::DEFAULT_TEXT, SigningNotice::text('##plugins.generic.xmlEditor.signingNotice.review##'));
        $this->assertSame(SigningNotice::DEFAULT_TEXT, SigningNotice::text(''));
        $this->assertSame('Übersetzt', SigningNotice::text('Übersetzt'));
    }

    public function testDefaultTextIsTheAgreedWording(): void
    {
        $this->assertSame(
            'After you submit, the publisher will send you the publishing agreement for electronic signature by e-mail.',
            SigningNotice::DEFAULT_TEXT
        );
    }
}
