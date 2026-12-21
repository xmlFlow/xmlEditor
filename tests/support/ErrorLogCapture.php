<?php

/**
 * Runs code with error_log() pointed at a temp file and returns what it wrote.
 *
 * Set and restored around the call itself, not in setUp(): PHPUnit 12 points
 * error_log at its own capture file between setUp() and the test body, which
 * silently replaced a target set in setUp() (the log read back as '').
 */
trait ErrorLogCapture
{
    /**
     * @param callable $run
     * @return string everything error_log() wrote while $run ran
     */
    private static function errorLogOf(callable $run): string
    {
        $file = tempnam(sys_get_temp_dir(), 'xmleditor-log');
        $previous = ini_set('error_log', $file);
        try {
            $run();
        } finally {
            ini_set('error_log', (string) $previous);
        }
        $text = (string) file_get_contents($file);
        @unlink($file);
        return $text;
    }
}
