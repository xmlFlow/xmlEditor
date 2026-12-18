<?php

/**
 * The one line the plugin adds to the submission acknowledgement e-mail when
 * the journal has switched the signing notice on.
 *
 * Free of any OJS class so it can be tested with plain PHPUnit.
 */
class SigningNotice
{
    /** Key of the e-mail the submitting author receives. */
    public const EMAIL_KEY = 'SUBMISSION_ACK';

    /**
     * @param mixed $emailKey
     * @return bool true only for the acknowledgement sent to the submitting author
     */
    public static function appliesTo($emailKey)
    {
        return $emailKey === self::EMAIL_KEY;
    }

    /**
     * @param string $body the HTML body of the e-mail
     * @param mixed $line the translated notice, plain text
     * @return string the body, with the notice as its last paragraph
     */
    public static function appendTo($body, $line)
    {
        if (!is_string($line)) {
            return $body;
        }
        $line = trim($line);
        // "##key##" is what OJS returns for a locale key it cannot resolve.
        if ($line === '' || strncmp($line, '##', 2) === 0) {
            return $body;
        }
        $escaped = htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
        if (strpos((string) $body, $escaped) !== false) {
            return $body;
        }
        return $body . '<br/><br/>' . $escaped;
    }
}
