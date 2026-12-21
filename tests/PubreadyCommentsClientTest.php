<?php

use APP\plugins\generic\xmlEditor\PubreadyCommentsClient;
use APP\plugins\generic\xmlEditor\PubreadyCommentsConfig;
use APP\plugins\generic\xmlEditor\PubreadyCommentsSigner;
use APP\plugins\generic\xmlEditor\PubreadyHttpTransport;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyCommentsSigner.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsConfig.php';
require_once dirname(__FILE__) . '/../PubreadyHttpTransport.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsClient.php';

/** Records every request and answers with a queued response or throws. */
final class FakePubreadyTransport implements PubreadyHttpTransport
{
    /** @var list<array{method: string, url: string, headers: array, body: string, timeout: float}> */
    public array $sent = [];

    /** @param list<array{status: int, body: string}|\RuntimeException> $responses */
    public function __construct(private array $responses)
    {
    }

    public function send(string $method, string $url, array $headers, string $body, float $timeout): array
    {
        $this->sent[] = compact('method', 'url', 'headers', 'body', 'timeout');
        $next = array_shift($this->responses);
        if ($next instanceof \RuntimeException) {
            throw $next;
        }
        return $next ?? ['status' => 500, 'body' => ''];
    }
}

class PubreadyCommentsClientTest extends TestCase
{
    private const ACTOR = ['ojsUserId' => 17, 'name' => 'Jürgen Müller', 'role' => 'author'];
    private const COMMENT_ID = '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11';

    private static function vector(int $index): array
    {
        $data = json_decode(file_get_contents(dirname(__FILE__) . '/fixtures/pubready-comments/hmac-vectors.json'), true);
        return $data['vectors'][$index];
    }

    private function client(FakePubreadyTransport $transport, array $vector): PubreadyCommentsClient
    {
        $config = new PubreadyCommentsConfig('https://pubready.example', $vector['journalId'], PubreadyCommentsSigner::decodeSecret($vector['secret']));
        return new PubreadyCommentsClient(
            $config,
            $transport,
            fn () => (int) $vector['timestamp'],
            fn () => $vector['nonce']
        );
    }

    private static function listBody(): string
    {
        return json_encode(['submissionId' => 42, 'openCount' => 1, 'comments' => [['id' => self::COMMENT_ID, 'status' => 'open']]]);
    }

    public function testListSendsTheSignedRequestOfVectorOne(): void
    {
        $v = self::vector(0);
        $transport = new FakePubreadyTransport([['status' => 200, 'body' => self::listBody()]]);
        $result = $this->client($transport, $v)->listComments(42, $v['actor']);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['data']['openCount']);
        $this->assertCount(1, $transport->sent);
        $req = $transport->sent[0];
        $this->assertSame('GET', $req['method']);
        $this->assertSame('https://pubready.example' . $v['path'], $req['url']);
        $this->assertSame('', $req['body']);
        $this->assertSame($v['signature'], $req['headers']['X-Pubready-Signature']);
        $this->assertSame(5.0, $req['timeout']);
    }

    public function testReplySignsTheExactBodyItSends(): void
    {
        $v = self::vector(1);
        $transport = new FakePubreadyTransport([['status' => 201, 'body' => '{"comment":{"id":"x"}}']]);
        $result = $this->client($transport, $v)->reply(42, self::COMMENT_ID, $v['actor'], 'Danke für den Hinweis – die Größe ist jetzt 5 µm.');

        $this->assertTrue($result['ok']);
        $this->assertSame(201, $result['status']);
        $req = $transport->sent[0];
        $this->assertSame('POST', $req['method']);
        $this->assertSame($v['body'], $req['body']);
        $this->assertSame('https://pubready.example' . $v['path'], $req['url']);
        $this->assertSame($v['signature'], $req['headers']['X-Pubready-Signature']);
        $this->assertSame('application/json', $req['headers']['Content-Type']);
    }

    public function testResolveWithoutANoteSendsAnEmptyObject(): void
    {
        $v = self::vector(0);
        $transport = new FakePubreadyTransport([['status' => 200, 'body' => '{"comment":{}}'], ['status' => 200, 'body' => '{"comment":{}}']]);
        $client = $this->client($transport, $v);
        $client->resolve(42, self::COMMENT_ID, self::ACTOR, null);
        $client->resolve(42, self::COMMENT_ID, self::ACTOR, '');
        $this->assertSame('{}', $transport->sent[0]['body']);
        $this->assertSame('{}', $transport->sent[1]['body']);
        $this->assertStringEndsWith('/api/ojs-plugin/v1/submissions/42/comments/' . self::COMMENT_ID . '/resolve/', $transport->sent[0]['url']);
    }

    public function testResolveWithANoteAndReopen(): void
    {
        $v = self::vector(0);
        $transport = new FakePubreadyTransport([['status' => 200, 'body' => '{"comment":{}}'], ['status' => 200, 'body' => '{"comment":{}}']]);
        $client = $this->client($transport, $v);
        $client->resolve(42, self::COMMENT_ID, self::ACTOR, 'Fixed in "v2" </b>');
        $client->reopen(42, self::COMMENT_ID, self::ACTOR);
        $this->assertSame('{"note":"Fixed in \"v2\" </b>"}', $transport->sent[0]['body']);
        $this->assertSame('{}', $transport->sent[1]['body']);
        $this->assertStringEndsWith('/reopen/', $transport->sent[1]['url']);
    }

    public function testEveryRequestGetsAFreshNonceByDefault(): void
    {
        $v = self::vector(0);
        $transport = new FakePubreadyTransport([['status' => 200, 'body' => self::listBody()], ['status' => 200, 'body' => self::listBody()]]);
        $client = new PubreadyCommentsClient(
            new PubreadyCommentsConfig('https://pubready.example', 'j1', PubreadyCommentsSigner::decodeSecret($v['secret'])),
            $transport
        );
        $client->listComments(42, self::ACTOR);
        $client->listComments(42, self::ACTOR);
        $a = $transport->sent[0]['headers'];
        $b = $transport->sent[1]['headers'];
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $a['X-Pubready-Nonce']);
        $this->assertNotSame($a['X-Pubready-Nonce'], $b['X-Pubready-Nonce']);
        $this->assertMatchesRegularExpression('/^[1-9][0-9]{0,11}$/D', $a['X-Pubready-Timestamp']);
    }

    public function testListTimeoutCanBeShortened(): void
    {
        $v = self::vector(0);
        $transport = new FakePubreadyTransport([['status' => 200, 'body' => self::listBody()]]);
        $this->client($transport, $v)->listComments(42, self::ACTOR, 2.0);
        $this->assertSame(2.0, $transport->sent[0]['timeout']);
    }

    public function testPubreadyErrorCodeIsReturnedNotThrown(): void
    {
        $v = self::vector(0);
        $transport = new FakePubreadyTransport([['status' => 409, 'body' => '{"error":"comment_not_open"}']]);
        $result = $this->client($transport, $v)->resolve(42, self::COMMENT_ID, self::ACTOR, null);
        $this->assertFalse($result['ok']);
        $this->assertSame(409, $result['status']);
        $this->assertSame('comment_not_open', $result['error']);
    }

    public function testNetworkFailureAndBadJsonAreFailures(): void
    {
        $v = self::vector(0);
        $transport = new FakePubreadyTransport([
            new \RuntimeException('cURL error 28: timed out'),
            ['status' => 200, 'body' => '<html>'],
            ['status' => 200, 'body' => '[]'],
            ['status' => 302, 'body' => ''],
        ]);
        $client = $this->client($transport, $v);
        $this->assertSame(['ok' => false, 'status' => 0, 'data' => null, 'error' => 'unreachable'], $client->listComments(42, self::ACTOR));
        $this->assertSame('invalid_response', $client->listComments(42, self::ACTOR)['error']);
        $this->assertSame('invalid_response', $client->listComments(42, self::ACTOR)['error']);
        $redirect = $client->listComments(42, self::ACTOR);
        $this->assertFalse($redirect['ok']);
        $this->assertSame(302, $redirect['status']);
    }

    public function testAnUnknownErrorCodeIsNotPassedOn(): void
    {
        $v = self::vector(0);
        $transport = new FakePubreadyTransport([['status' => 418, 'body' => '{"error":"<script>"}']]);
        $this->assertSame('http_418', $this->client($transport, $v)->listComments(42, self::ACTOR)['error']);
    }

    public function testBadPathParametersNeverReachPubready(): void
    {
        $v = self::vector(0);
        $transport = new FakePubreadyTransport([]);
        $client = $this->client($transport, $v);
        $this->assertSame('invalid_request', $client->listComments(0, self::ACTOR)['error']);
        $this->assertSame('invalid_request', $client->listComments(2147483648, self::ACTOR)['error']);
        $this->assertSame('invalid_request', $client->reply(42, '../../x', self::ACTOR, 'hi')['error']);
        $this->assertSame('invalid_request', $client->reopen(42, str_repeat('a', 37), self::ACTOR)['error']);
        $this->assertSame('invalid_request', $client->resolve(42, '', self::ACTOR, null)['error']);
        $this->assertSame('invalid_request', $client->reply(42, self::COMMENT_ID, ['ojsUserId' => 1, 'name' => 'A', 'role' => 'admin'], 'hi')['error']);
        $this->assertSame([], $transport->sent);
    }

    public function testInvalidUtf8ContentIsRefusedLocally(): void
    {
        $v = self::vector(0);
        $transport = new FakePubreadyTransport([]);
        $this->assertSame('invalid_content', $this->client($transport, $v)->reply(42, self::COMMENT_ID, self::ACTOR, "bad \xff byte")['error']);
        $this->assertSame([], $transport->sent);
    }

    public function testErrorLogLineNamesTheSubmissionAndStatusOnly(): void
    {
        $line = PubreadyCommentsClient::logLine('list', 42, ['ok' => false, 'status' => 404, 'data' => null, 'error' => 'not_found']);
        $this->assertStringContainsString('submission 42', $line);
        $this->assertStringContainsString('404', $line);
        $this->assertStringContainsString('check the pubReady journal id and secret', $line);

        $clock = PubreadyCommentsClient::logLine('reply', 7, ['ok' => false, 'status' => 401, 'data' => null, 'error' => 'timestamp_out_of_window']);
        $this->assertStringContainsString('check the server clock', $clock);
    }
}
