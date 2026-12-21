<?php

/**
 * @file plugins/generic/xmlEditor/GuzzlePubreadyTransport.php
 *
 * @class GuzzlePubreadyTransport
 *
 * @brief PubreadyHttpTransport over OJS's Guzzle client
 * (Application::get()->getHttpClient()). Redirects are never followed: a
 * redirect would send the signed request, and the journal id, to another URL.
 */

namespace APP\plugins\generic\xmlEditor;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

final class GuzzlePubreadyTransport implements PubreadyHttpTransport
{
    public function __construct(private ClientInterface $client)
    {
    }

    public function send(string $method, string $url, array $headers, string $body, float $timeout): array
    {
        $options = [
            'headers' => $headers,
            'timeout' => $timeout,
            'connect_timeout' => $timeout,
            'allow_redirects' => false,
            'verify' => true,
            'http_errors' => false,
        ];
        if ($body !== '') {
            $options['body'] = $body;
        }

        try {
            $response = $this->client->request($method, $url, $options);
        } catch (GuzzleException $e) {
            // The message can carry the URL; callers log only that it failed.
            throw new \RuntimeException('pubReady request failed', 0, $e);
        }

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getBody()];
    }
}
