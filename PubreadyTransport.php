<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyTransport.php
 *
 * @class PubreadyTransport
 *
 * @brief The one HTTP call PubreadyCommentsClient needs. Kept as an interface
 *  so the client can be tested without OJS or Guzzle.
 */

namespace APP\plugins\generic\xmlEditor;

interface PubreadyTransport
{
    /**
     * Send one request and return its status and raw body.
     *
     * @param array<string, string> $headers
     * @param array{timeout: float, connect_timeout: float, allow_redirects: false, verify: true, http_errors: false} $options
     *
     * @return array{status: int, body: string}
     *
     * @throws \Throwable when no answer arrived (connect error, timeout, TLS)
     */
    public function send(string $method, string $url, array $headers, string $body, array $options): array;
}
