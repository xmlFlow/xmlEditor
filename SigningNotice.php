<?php

/**
 * @file plugins/generic/xmlEditor/SigningNotice.php
 *
 * @class SigningNotice
 *
 * @brief Author notice on the submission wizard's review step: the publisher
 * will send the publishing agreement for electronic signature by e-mail.
 *
 * Kept free of PKP classes so it is testable without an OJS bootstrap.
 */

namespace APP\plugins\generic\xmlEditor;

final class SigningNotice
{
    /** Plugin setting (bool, per journal). Off unless a manager turns it on. */
    public const SETTING = 'signingNoticeEnabled';

    public const LOCALE_KEY = 'plugins.generic.xmlEditor.signingNotice.review';

    /** Used when the locale file is not loaded (e.g. no matching locale folder). */
    public const DEFAULT_TEXT = 'After you submit, the publisher will send you the publishing agreement for electronic signature by e-mail.';

    /**
     * The hook fires once per review step. "editors" (For the Editors) is
     * the last core step, so the notice appears once, just above Submit.
     */
    public const REVIEW_STEP = 'editors';

    public static function text(string $translated): string
    {
        // PKP returns "##key##" for a key it cannot find.
        if ($translated === '' || preg_match('/^##.*##$/s', $translated) === 1) {
            return self::DEFAULT_TEXT;
        }
        return $translated;
    }

    public static function reviewSectionHtml(bool $enabled, string $step, string $text): string
    {
        if (!$enabled || $step !== self::REVIEW_STEP) {
            return '';
        }
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<div class="submissionWizard__reviewPanel xmlEditor__signingNotice" v-pre>'
            . '<div class="submissionWizard__reviewPanel__body"><p>' . $escaped . '</p></div>'
            . '</div>';
    }
}
