<?php

/**
 * The read-only "Publishing agreement" line shown in the editorial workflow
 * once a signed agreement is filed in the submission library.
 *
 * Free of any OJS class so it can be tested with plain PHPUnit.
 */
class AgreementStatus
{
    /**
     * @param string|null $date YYYY-MM-DD, or null when no date is stored
     * @param mixed $textWithDate translated text with a {$date} placeholder
     * @param mixed $textWithoutDate translated text without a date
     * @return string escaped HTML, or '' when the text is missing
     */
    public static function html($date, $textWithDate, $textWithoutDate)
    {
        $text = $date !== null ? $textWithDate : $textWithoutDate;
        if (!is_string($text) || trim($text) === '' || strncmp($text, '##', 2) === 0) {
            return '';
        }
        if ($date !== null) {
            $text = str_replace('{$date}', (string) $date, $text);
        }
        // v-pre: the workflow page is a Vue template, which would evaluate {{ }}.
        return '<div class="xmlEditor-agreement-status" v-pre><p>'
            . htmlspecialchars($text, ENT_QUOTES, 'UTF-8')
            . '</p></div>';
    }

    /**
     * @param mixed $args the requested path arguments of workflow/access/{id}
     * @return int|null
     */
    public static function submissionIdFromArgs($args)
    {
        if (!is_array($args) || !isset($args[0]) || !is_string($args[0])) {
            return null;
        }
        if (!preg_match('/\A[1-9][0-9]{0,9}\z/', $args[0])) {
            return null;
        }
        return (int) $args[0];
    }
}
