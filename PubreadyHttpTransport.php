<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyHttpTransport.php
 *
 * @class PubreadyHttpTransport
 *
 * @brief The one HTTP call the pubReady comments client makes. An interface so
 * the client is tested without Guzzle; GuzzlePubreadyTransport is the real one.
 */

namespace APP\plugins\generic\xmlEditor;

interface PubreadyHttpTransport
{
    /**
     * Send one request without following redirects.
     *
     * @param array<string, string> $headers
     *
     * @throws \RuntimeException when no HTTP answer arrives (DNS, TLS, timeout).
     *
     * @return array{status: int, body: string}
     */
    public function send(string $method, string $url, array $headers, string $body, float $timeout): array;
}
