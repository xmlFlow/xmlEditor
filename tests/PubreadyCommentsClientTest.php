<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/PubreadyRequestSigner.inc.php';
require_once dirname(__FILE__) . '/../classes/PubreadyCommentsClient.inc.php';

/** A PSR-7-like response: only what the client reads. */
class FakePubreadyResponse
{
    private $status;
    private $body;

    public function __construct($status, $body)
    {
        $this->status = $status;
        $this->body = $body;
    }

    public function getStatusCode()
    {
        return $this->status;
    }

    public function getBody()
    {
        return $this->body;
    }
}

/** Stands in for OJS's Guzzle client; records every request. */
class FakePubreadyHttp
{
    /** @var array[] */
    public $calls = [];
    /** @var mixed response, Throwable, or callable(): response */
    public $next;

    public function request($method, $url, array $options = [])
    {
        $this->calls[] = ['method' => $method, 'url' => $url, 'options' => $options];
        if ($this->next instanceof \Throwable) {
            throw $this->next;
        }
        return $this->next;
    }
}

class PubreadyCommentsClientTest extends TestCase
{
    /** @var FakePubreadyHttp */
    private $http;
    /** @var string[] */
    private $logged;

    protected function setUp(): void
    {
        parent::setUp();
        $this->http = new FakePubreadyHttp();
        $this->http->next = new FakePubreadyResponse(200, '{"submissionId":42,"openCount":0,"comments":[]}');
        $this->logged = [];
    }

    private static function vector($index): array
    {
        $data = json_decode(file_get_contents(dirname(__FILE__) . '/fixtures/pubready-comments-hmac-vectors.json'), true);
        return $data['vectors'][$index];
    }

    /** @return array{0: int, 1: string|null} submission id and comment id from the vector path */
    private static function idsOf(array $v): array
    {
        preg_match('#/submissions/([0-9]+)/comments/(?:([A-Za-z0-9-]+)/)?#', $v['path'], $m);
        return [(int) $m[1], isset($m[2]) ? $m[2] : null];
    }

    private function clientFor(array $v, $baseUrl = 'https://www.pubready.app'): PubreadyCommentsClient
    {
        $logged = & $this->logged;
        return new PubreadyCommentsClient(
            $this->http,
            $baseUrl,
            $v['journalId'],
            $v['secret'],
            function () use ($v) {
                return (int) $v['timestamp'];
            },
            function () use ($v) {
                return $v['nonce'];
            },
            function ($line) use (&$logged) {
                $logged[] = $line;
            }
        );
    }

    private function assertSentVector(array $v, $index = 0): void
    {
        $call = $this->http->calls[$index];
        $this->assertSame($v['method'], $call['method']);
        $this->assertSame('https://www.pubready.app' . $v['path'], $call['url']);
        $headers = $call['options']['headers'];
        $this->assertSame($v['journalId'], $headers['X-Pubready-Journal']);
        $this->assertSame($v['timestamp'], $headers['X-Pubready-Timestamp']);
        $this->assertSame($v['nonce'], $headers['X-Pubready-Nonce']);
        $this->assertSame($v['actorHeader'], $headers['X-Pubready-Actor']);
        $this->assertSame($v['signature'], $headers['X-Pubready-Signature']);
        $this->assertSame('application/json', $headers['Accept']);
        if ($v['method'] === 'POST') {
            $this->assertSame('application/json', $headers['Content-Type']);
            $this->assertSame($v['body'], $call['options']['body']);
        } else {
            $this->assertArrayNotHasKey('body', $call['options']);
            $this->assertArrayNotHasKey('Content-Type', $headers);
        }
    }

    public function testListSignsVectorOne(): void
    {
        $v = self::vector(0);
        $result = $this->clientFor($v)->listComments(42, $v['actor']);

        $this->assertTrue($result['ok']);
        $this->assertSame(200, $result['status']);
        $this->assertSame(0, $result['data']['openCount']);
        $this->assertSentVector($v);
    }

    public function testListSignsVectorSixWithANonAsciiEditor(): void
    {
        $v = self::vector(5);
        $this->clientFor($v)->listComments(self::idsOf($v)[0], $v['actor']);
        $this->assertSentVector($v);
    }

    public function testReplySignsVectorTwoWithNonAsciiContent(): void
    {
        $v = self::vector(1);
        $this->http->next = new FakePubreadyResponse(201, '{"comment":{"id":"x"}}');
        $content = json_decode($v['body'], true)['content'];

        $result = $this->clientFor($v)->reply(42, '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11', $content, $v['actor']);

        $this->assertTrue($result['ok']);
        $this->assertSame(201, $result['status']);
        $this->assertSentVector($v);
    }

    public function testResolveSignsVectorThreeWithAnEmptyNote(): void
    {
        $v = self::vector(2);
        $this->clientFor($v)->resolve(42, '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11', '', $v['actor']);
        $this->assertSentVector($v);
    }

    public function testResolveWithoutANoteSendsAnEmptyObject(): void
    {
        $v = self::vector(2);
        $this->clientFor($v)->resolve(42, 'abc', null, $v['actor']);
        $this->assertSame('{}', $this->http->calls[0]['options']['body']);
    }

    public function testReopenSignsVectorFiveWithQuotesInTheName(): void
    {
        $v = self::vector(4);
        list($submissionId, $commentId) = self::idsOf($v);
        $this->clientFor($v)->reopen($submissionId, $commentId, $v['actor']);
        $this->assertSentVector($v);
    }

    public function testEveryRequestIsBoundedAndNeverFollowsARedirect(): void
    {
        $v = self::vector(0);
        $this->clientFor($v)->listComments(42, $v['actor']);
        $options = $this->http->calls[0]['options'];

        $this->assertSame(5, $options['timeout']);
        $this->assertSame(5, $options['connect_timeout']);
        $this->assertFalse($options['allow_redirects']);
        $this->assertTrue($options['verify']);
        $this->assertFalse($options['http_errors']);
    }

    public function testTheListTimeoutCanBeShortenedForTheDashboardCount(): void
    {
        $v = self::vector(0);
        $this->clientFor($v)->listComments(42, $v['actor'], 2);
        $this->assertSame(2, $this->http->calls[0]['options']['timeout']);
        $this->assertSame(2, $this->http->calls[0]['options']['connect_timeout']);
    }

    public function testATrailingSlashOnTheBaseUrlIsNotDoubled(): void
    {
        $v = self::vector(0);
        $this->clientFor($v, 'https://www.pubready.app/')->listComments(42, $v['actor']);
        $this->assertSame('https://www.pubready.app' . $v['path'], $this->http->calls[0]['url']);
    }

    public function testAPubreadyErrorIsReportedByCodeAndLoggedWithoutSecrets(): void
    {
        $v = self::vector(1);
        $this->http->next = new FakePubreadyResponse(409, '{"error":"comment_not_open"}');

        $result = $this->clientFor($v)->resolve(42, 'abc', null, $v['actor']);

        $this->assertFalse($result['ok']);
        $this->assertSame(409, $result['status']);
        $this->assertSame('comment_not_open', $result['error']);
        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('42', $this->logged[0]);
        $this->assertStringContainsString('409', $this->logged[0]);
        $this->assertStringContainsString('comment_not_open', $this->logged[0]);
        $this->assertStringNotContainsString($v['secret'], $this->logged[0]);
    }

    public function testA404OnTheListAsksTheAdminToCheckIdAndSecret(): void
    {
        $v = self::vector(0);
        $this->http->next = new FakePubreadyResponse(404, '{"error":"not_found"}');
        $result = $this->clientFor($v)->listComments(42, $v['actor']);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('check the pubReady journal id and secret', $this->logged[0]);
    }

    public function testAClockErrorAsksTheAdminToCheckTheServerClock(): void
    {
        $v = self::vector(0);
        $this->http->next = new FakePubreadyResponse(401, '{"error":"timestamp_out_of_window"}');
        $this->clientFor($v)->listComments(42, $v['actor']);
        $this->assertStringContainsString('check the server clock', $this->logged[0]);
    }

    public function testAnUnexpectedBodyIsNeverParsedOnAnError(): void
    {
        $v = self::vector(0);
        $this->http->next = new FakePubreadyResponse(502, '<html>Bad gateway: secret stuff</html>');
        $result = $this->clientFor($v)->listComments(42, $v['actor']);

        $this->assertFalse($result['ok']);
        $this->assertSame(502, $result['status']);
        $this->assertNull($result['error']);
        $this->assertStringNotContainsString('secret stuff', $this->logged[0]);
    }

    public function testInvalidJsonOnSuccessIsAFailure(): void
    {
        $v = self::vector(0);
        $this->http->next = new FakePubreadyResponse(200, 'not json');
        $result = $this->clientFor($v)->listComments(42, $v['actor']);

        $this->assertFalse($result['ok']);
        $this->assertNull($result['data']);
    }

    public function testATransportFailureIsCaughtAndLogged(): void
    {
        $v = self::vector(0);
        $this->http->next = new \RuntimeException('cURL error 28: timed out');
        $result = $this->clientFor($v)->listComments(42, $v['actor']);

        $this->assertFalse($result['ok']);
        $this->assertSame(0, $result['status']);
        $this->assertCount(1, $this->logged);
    }

    public function testBadPathParametersNeverReachPubready(): void
    {
        $v = self::vector(0);
        $client = $this->clientFor($v);

        $this->assertFalse($client->listComments(0, $v['actor'])['ok']);
        $this->assertFalse($client->reply(42, '../x', 'hi', $v['actor'])['ok']);
        $this->assertFalse($client->reopen(42, str_repeat('a', 37), $v['actor'])['ok']);
        $this->assertFalse($client->resolve(42, '', null, $v['actor'])['ok']);
        $this->assertCount(0, $this->http->calls);
    }

    public function testAnInvalidSecretNeverReachesPubready(): void
    {
        $v = self::vector(0);
        $v['secret'] = 'too-short';
        $result = $this->clientFor($v)->listComments(42, $v['actor']);

        $this->assertFalse($result['ok']);
        $this->assertCount(0, $this->http->calls);
    }

    public function testEveryRequestGetsAFreshNonceByDefault(): void
    {
        $v = self::vector(0);
        $client = new PubreadyCommentsClient($this->http, 'https://www.pubready.app', $v['journalId'], $v['secret'], null, null, function () {
        });
        $client->listComments(42, $v['actor']);
        $client->listComments(42, $v['actor']);

        $this->assertNotSame(
            $this->http->calls[0]['options']['headers']['X-Pubready-Nonce'],
            $this->http->calls[1]['options']['headers']['X-Pubready-Nonce']
        );
        $this->assertMatchesRegularExpression('/\A[1-9][0-9]*\z/', $this->http->calls[0]['options']['headers']['X-Pubready-Timestamp']);
    }

    public function testReplyContentRules(): void
    {
        $this->assertTrue(PubreadyCommentsClient::isValidText('Danke – 5 µm', 5000));
        $this->assertTrue(PubreadyCommentsClient::isValidText("line one\n\tline two\r\n", 5000));
        $this->assertTrue(PubreadyCommentsClient::isValidText(str_repeat('ü', 5000), 5000));

        $this->assertFalse(PubreadyCommentsClient::isValidText(str_repeat('ü', 5001), 5000));
        $this->assertFalse(PubreadyCommentsClient::isValidText('', 5000));
        $this->assertFalse(PubreadyCommentsClient::isValidText(" \n\t ", 5000));
        $this->assertFalse(PubreadyCommentsClient::isValidText("bell\x07", 5000));
        $this->assertFalse(PubreadyCommentsClient::isValidText("del\x7F", 5000));
        $this->assertFalse(PubreadyCommentsClient::isValidText("bad \xC3\x28 utf8", 5000));
        $this->assertFalse(PubreadyCommentsClient::isValidText(null, 5000));
    }

    public function testInvalidReplyContentNeverReachesPubready(): void
    {
        $v = self::vector(1);
        $result = $this->clientFor($v)->reply(42, 'abc', '   ', $v['actor']);

        $this->assertFalse($result['ok']);
        $this->assertSame('invalid_content', $result['error']);
        $this->assertCount(0, $this->http->calls);
    }

    public function testAnInvalidNoteNeverReachesPubready(): void
    {
        $v = self::vector(2);
        $result = $this->clientFor($v)->resolve(42, 'abc', str_repeat('x', 2001), $v['actor']);

        $this->assertFalse($result['ok']);
        $this->assertSame('invalid_note', $result['error']);
        $this->assertCount(0, $this->http->calls);
    }
}
