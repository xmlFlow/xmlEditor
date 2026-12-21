<?php

/**
 * @file plugins/generic/xmlEditor/GuzzlePubreadyTransport.php
 *
 * @class GuzzlePubreadyTransport
 *
 * @brief PubreadyTransport over OJS's own HTTP client, so the install's proxy
 *  settings and User-Agent apply. The options PubreadyCommentsClient passes
 *  (timeouts, no redirects, TLS verification, no exceptions on 4xx/5xx)
 *  override the client defaults per request.
 */

namespace APP\plugins\generic\xmlEditor;

use APP\core\Application;

final class GuzzlePubreadyTransport implements PubreadyTransport
{
    public function send(string $method, string $url, array $headers, string $body, array $options): array
    {
        $requestOptions = $options + ['headers' => $headers];
        if ($body !== '') {
            $requestOptions['body'] = $body;
        }
        $response = Application::get()->getHttpClient()->request($method, $url, $requestOptions);
        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getBody()];
    }
}
