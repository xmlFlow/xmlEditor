<?php

/**
 * @file plugins/generic/xmlEditor/SigningNotices.php
 *
 * @class SigningNotices
 *
 * @brief Markup of the two read-only signing blocks: the author notice in the
 *  submission wizard review step and the agreement tab in the editor workflow.
 *
 * Free of any OJS dependency so it can be tested on its own. Both blocks are
 * rendered inside a Vue template, so every block carries v-pre: text that
 * looks like a Vue expression is shown, never evaluated.
 */

namespace APP\plugins\generic\xmlEditor;

class SigningNotices
{
    public static function wizardNotice(string $text): string
    {
        if (trim($text) === '') {
            return '';
        }
        return '<div class="xmlEditorSigningNotice" v-pre role="note"'
            . ' style="margin:1rem 0;padding:0.75rem 1rem;border-left:4px solid #006798;background:#f3f8fb">'
            . self::escape($text)
            . '</div>';
    }

    public static function agreementTab(string $label, string $text): string
    {
        return '<tab id="xmlEditorAgreement" label="' . self::escape($label) . '">'
            . '<div class="xmlEditorAgreementStatus" v-pre style="padding:1rem">'
            . '<p>' . self::escape($text) . '</p>'
            . '</div>'
            . '</tab>';
    }

    /**
     * The newest valid calendar day (Y-m-d) of a list of stored values.
     *
     * @param array $values Values read from library_file_settings; anything goes.
     */
    public static function latestSignedDay(array $values): ?string
    {
        $latest = null;
        foreach ($values as $value) {
            if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m)) {
                continue;
            }
            if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                continue;
            }
            if ($latest === null || strcmp($value, $latest) > 0) {
                $latest = $value;
            }
        }
        return $latest;
    }

    /**
     * Format a validated Y-m-d day with the journal's PHP date format. A
     * strftime-style format (left over on older installs) or no format at all
     * gives the ISO day, which every reader understands.
     */
    public static function formatDay(string $day, ?string $format): string
    {
        if ($format === null || trim($format) === '' || strpos($format, '%') !== false) {
            return $day;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        return $date === false ? $day : $date->format($format);
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
