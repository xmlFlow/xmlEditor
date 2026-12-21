<?php

use APP\plugins\generic\xmlEditor\PubreadyTransport;

require_once dirname(__FILE__) . '/../../PubreadyTransport.php';

/** Records every request and answers with a canned response. */
class RecordingPubreadyTransport implements PubreadyTransport
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string, options: array}> */
    public array $requests = [];

    public function __construct(private int $status = 200, private string $responseBody = '{}', private ?\Throwable $failure = null)
    {
    }

    public function send(string $method, string $url, array $headers, string $body, array $options): array
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body, 'options' => $options];
        if ($this->failure !== null) {
            throw $this->failure;
        }
        return ['status' => $this->status, 'body' => $this->responseBody];
    }
}
