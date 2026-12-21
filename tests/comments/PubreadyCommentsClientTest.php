<?php

use APP\plugins\generic\xmlEditor\comments\PubreadyCommentsClient;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../../comments/PubreadyCommentsClient.php';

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

class PubreadyCommentsClientTest extends TestCase
{
    private const SECRET_FILE = '/../fixtures/ojs-plugin-comments/hmac-vectors.json';

    private static function vector(int $index): array
    {
        return json_decode(file_get_contents(dirname(__FILE__) . self::SECRET_FILE), true)['vectors'][$index];
    }

    private static function client(FakePubreadyHttp $http, array $v, string $baseUrl = 'https://pubready.example'): PubreadyCommentsClient
    {
        return new PubreadyCommentsClient(
            $http,
            $baseUrl,
            $v['journalId'],
            PubreadyCommentsClient::decodeSecret($v['secret']),
            fn () => (int) $v['timestamp'],
            fn () => $v['nonce']
        );
    }

    public function testListSendsTheSignedHeadersOfVectorOne(): void
    {
        $v = self::vector(0);
        $http = new FakePubreadyHttp(200, '{"submissionId":42,"openCount":0,"comments":[]}');
        $result = self::client($http, $v, 'https://pubready.example/')->listComments(42, $v['actor']);

        $this->assertTrue($result['ok']);
        $this->assertSame(0, $result['data']['openCount']);
        $this->assertCount(1, $http->calls);
        $call = $http->calls[0];
        $this->assertSame('GET', $call['method']);
        $this->assertSame('https://pubready.example' . $v['path'], $call['url'], 'base URL + contract path, trailing slash kept, no double slash');
        $this->assertSame([
            'Accept' => 'application/json',
            'X-Pubready-Journal' => $v['journalId'],
            'X-Pubready-Timestamp' => $v['timestamp'],
            'X-Pubready-Nonce' => $v['nonce'],
            'X-Pubready-Actor' => $v['actorHeader'],
            'X-Pubready-Signature' => $v['signature'],
        ], $call['options']['headers']);
        $this->assertArrayNotHasKey('body', $call['options'], 'a GET sends no body');
    }

    public function testReplySendsExactlyTheSignedBodyOfVectorTwo(): void
    {
        $v = self::vector(1);
        $http = new FakePubreadyHttp(201, '{"comment":{"id":"x"}}');
        $content = json_decode($v['body'], true)['content'];
        $result = self::client($http, $v)->reply(42, '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11', $v['actor'], $content);

        $this->assertTrue($result['ok']);
        $call = $http->calls[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame('https://pubready.example' . $v['path'], $call['url']);
        $this->assertSame($v['body'], $call['options']['body']);
        $this->assertSame($v['signature'], $call['options']['headers']['X-Pubready-Signature']);
        $this->assertSame('application/json', $call['options']['headers']['Content-Type']);
    }

    public function testResolveWithoutNoteSendsAnEmptyObject(): void
    {
        $v = self::vector(0);
        $http = new FakePubreadyHttp(200, '{"comment":{"id":"x"}}');
        self::client($http, $v)->resolve(42, 'abc', $v['actor'], '');
        self::client($http, $v)->resolve(42, 'abc', $v['actor'], null);
        self::client($http, $v)->resolve(42, 'abc', $v['actor'], 'Done – thanks');
        $this->assertSame('{}', $http->calls[0]['options']['body']);
        $this->assertSame('{}', $http->calls[1]['options']['body']);
        $this->assertSame('{"note":"Done – thanks"}', $http->calls[2]['options']['body']);
        $this->assertStringEndsWith('/api/ojs-plugin/v1/submissions/42/comments/abc/resolve/', $http->calls[0]['url']);
    }

    public function testReopenMatchesVectorFive(): void
    {
        $v = self::vector(4);
        $http = new FakePubreadyHttp(200, '{"comment":{"id":"x"}}');
        self::client($http, $v)->reopen(1907, '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11', $v['actor']);
        $this->assertSame($v['body'], $http->calls[0]['options']['body']);
        $this->assertSame($v['signature'], $http->calls[0]['options']['headers']['X-Pubready-Signature']);
    }

    public function testUsesShortTimeoutsNoRedirectsAndTlsVerification(): void
    {
        $v = self::vector(0);
        $http = new FakePubreadyHttp();
        self::client($http, $v)->listComments(42, $v['actor']);
        $options = $http->calls[0]['options'];
        $this->assertSame(5.0, (float) $options['timeout']);
        $this->assertSame(5.0, (float) $options['connect_timeout']);
        $this->assertFalse($options['allow_redirects']);
        $this->assertTrue($options['verify']);
        $this->assertFalse($options['http_errors']);
    }

    public function testEveryRequestGetsAFreshNonce(): void
    {
        $v = self::vector(0);
        $http = new FakePubreadyHttp();
        $client = new PubreadyCommentsClient($http, 'https://p.example', 'j1', PubreadyCommentsClient::decodeSecret($v['secret']));
        $client->listComments(42, $v['actor']);
        $client->listComments(42, $v['actor']);
        $first = $http->calls[0]['options']['headers']['X-Pubready-Nonce'];
        $second = $http->calls[1]['options']['headers']['X-Pubready-Nonce'];
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $first);
        $this->assertNotSame($first, $second);
        $this->assertMatchesRegularExpression('/^[1-9][0-9]{0,11}$/', $http->calls[0]['options']['headers']['X-Pubready-Timestamp']);
    }

    public function testBadPathParametersNeverReachPubready(): void
    {
        $v = self::vector(0);
        $http = new FakePubreadyHttp();
        $client = self::client($http, $v);
        $results = [
            $client->listComments(0, $v['actor']),
            $client->reply(42, '../../x', $v['actor'], 'hi'),
            $client->resolve(42, str_repeat('a', 37), $v['actor'], null),
            $client->reopen(42, '', $v['actor']),
        ];
        foreach ($results as $result) {
            $this->assertFalse($result['ok']);
            $this->assertSame(PubreadyCommentsClient::ERROR_INVALID_REQUEST, $result['error']);
        }
        $this->assertCount(0, $http->calls);
    }

    public function testATransportFailureIsUnreachableAndCarriesNoExceptionText(): void
    {
        $v = self::vector(0);
        $http = new FakePubreadyHttp(0, '', new \RuntimeException('cURL error 28 at https://pubready.example'));
        $result = self::client($http, $v)->listComments(42, $v['actor']);
        $this->assertSame(['ok' => false, 'status' => 0, 'data' => null, 'error' => 'unreachable'], $result);
    }

    public function testAContractErrorCodeIsPassedOnForTheLog(): void
    {
        $v = self::vector(0);
        $result = self::client(new FakePubreadyHttp(409, '{"error":"comment_not_open"}'), $v)->resolve(42, 'abc', $v['actor'], null);
        $this->assertSame(['ok' => false, 'status' => 409, 'data' => null, 'error' => 'comment_not_open'], $result);
    }

    public function testNonJsonOrUnexpectedAnswersAreInvalid(): void
    {
        $v = self::vector(0);
        foreach ([[200, '<html>'], [200, '[1,2]'], [302, ''], [500, '{"error":"Stack trace: <b>x</b>"}'], [201, '{}']] as [$status, $body]) {
            $result = self::client(new FakePubreadyHttp($status, $body), $v)->listComments(42, $v['actor']);
            $this->assertFalse($result['ok'], "status $status body $body");
            $this->assertSame('invalid_response', $result['error']);
        }
    }

    public function testTheKeyNeverShowsInADump(): void
    {
        $v = self::vector(0);
        $client = self::client(new FakePubreadyHttp(), $v);
        $dump = print_r($client, true) . var_export($client->__debugInfo(), true);
        $key = PubreadyCommentsClient::decodeSecret($v['secret']);
        $this->assertStringNotContainsString($key, $dump);
        $this->assertStringNotContainsString(bin2hex($key), $dump);
    }

    public function testRefusesAKeyThatIsNotThirtyTwoBytes(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new PubreadyCommentsClient(new FakePubreadyHttp(), 'https://p.example', 'j1', 'short');
    }
}
