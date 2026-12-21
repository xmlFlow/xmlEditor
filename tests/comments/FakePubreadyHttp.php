<?php

/** Records every request; answers with a queued status/body or throws. */
class FakePubreadyHttp
{
    /** @var array<int, array{method: string, url: string, options: array}> */
    public array $calls = [];

    public function __construct(private int $status = 200, private string $body = '{}', private ?\Throwable $throw = null)
    {
    }

    public function request(string $method, string $url, array $options = []): object
    {
        $this->calls[] = ['method' => $method, 'url' => $url, 'options' => $options];
        if ($this->throw) {
            throw $this->throw;
        }
        $status = $this->status;
        $body = $this->body;
        return new class ($status, $body) {
            public function __construct(private int $status, private string $body)
            {
            }
            public function getStatusCode(): int
            {
                return $this->status;
            }
            public function getBody(): string
            {
                return $this->body;
            }
        };
    }
}
