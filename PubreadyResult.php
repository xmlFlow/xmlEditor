<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyResult.php
 *
 * @class PubreadyResult
 *
 * @brief What one call to pubReady gave: the parsed JSON object on success,
 *  else an error code for the log. The code is never shown to the user.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyResult
{
    /**
     * @param int $status HTTP status; 0 when no answer arrived or no call was made
     * @param array<string, mixed>|null $data the JSON object of a successful answer
     * @param string|null $error contract error code or a local one
     *  (not_configured, invalid_request, invalid_content, invalid_note,
     *  unreachable, invalid_response, http_error)
     */
    public function __construct(
        public bool $ok,
        public int $status,
        public ?array $data,
        public ?string $error,
    ) {
    }

    public static function success(int $status, array $data): self
    {
        return new self(true, $status, $data, null);
    }

    public static function failure(int $status, string $error): self
    {
        return new self(false, $status, null, $error);
    }
}
