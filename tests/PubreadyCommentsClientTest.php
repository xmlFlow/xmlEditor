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

    /**
     * The client "never throws": a caller-side actor with invalid UTF-8 made
     * Signer::actorHeader throw a JsonException out of listComments().
     */
    public function testAnActorNameWithInvalidUtf8IsRefusedLocallyNotThrown(): void
    {
        $v = self::vector(0);
        $transport = new FakePubreadyTransport([]);
        $client = $this->client($transport, $v);
        $actor = ['ojsUserId' => 17, 'name' => "J\xffrgen", 'role' => 'author'];
        $this->assertSame(['ok' => false, 'status' => 0, 'data' => null, 'error' => 'invalid_request'], $client->listComments(42, $actor));
        $this->assertSame('invalid_request', $client->reopen(42, self::COMMENT_ID, $actor)['error']);
        $this->assertSame([], $transport->sent);
    }

    public function testResolveWithAnInvalidUtf8NoteIsRefusedLocally(): void
    {
        $v = self::vector(0);
        $transport = new FakePubreadyTransport([]);
        $this->assertSame(
            ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'invalid_note'],
            $this->client($transport, $v)->resolve(42, self::COMMENT_ID, self::ACTOR, "bad \xff byte")
        );
        $this->assertSame([], $transport->sent);
    }

    /** @return array<string, array{0: array}> */
    public static function invalidActors(): array
    {
        return [
            'id as string' => [['ojsUserId' => '17', 'name' => 'A', 'role' => 'author']],
            'id zero' => [['ojsUserId' => 0, 'name' => 'A', 'role' => 'author']],
            'id negative' => [['ojsUserId' => -3, 'name' => 'A', 'role' => 'author']],
            'id too large' => [['ojsUserId' => 2147483648, 'name' => 'A', 'role' => 'author']],
            'id float' => [['ojsUserId' => 17.0, 'name' => 'A', 'role' => 'author']],
            'blank name' => [['ojsUserId' => 17, 'name' => " \t ", 'role' => 'author']],
            'name not a string' => [['ojsUserId' => 17, 'name' => ['A'], 'role' => 'author']],
            'role in capitals' => [['ojsUserId' => 17, 'name' => 'A', 'role' => 'Author']],
            'role admin' => [['ojsUserId' => 17, 'name' => 'A', 'role' => 'admin']],
            'missing role' => [['ojsUserId' => 17, 'name' => 'A']],
            'empty' => [[]],
        ];
    }

    /** @dataProvider invalidActors */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidActors')]
    public function testAnInvalidActorIsNeverSigned(array $actor): void
    {
        $transport = new FakePubreadyTransport([]);
        $client = $this->client($transport, self::vector(0));
        $this->assertSame('invalid_request', $client->listComments(42, $actor)['error']);
        $this->assertSame('invalid_request', $client->reply(42, self::COMMENT_ID, $actor, 'hi')['error']);
        $this->assertSame('invalid_request', $client->resolve(42, self::COMMENT_ID, $actor, null)['error']);
        $this->assertSame('invalid_request', $client->reopen(42, self::COMMENT_ID, $actor)['error']);
        $this->assertSame([], $transport->sent);
    }

    /** @return array<string, array{0: string}> */
    public static function injectedCommentIds(): array
    {
        return [
            'slash' => ['abc/def'],
            'dot dot' => ['..'],
            'query' => ['abc?x=1'],
            'fragment' => ['abc#x'],
            'encoded slash' => ['abc%2Fdef'],
            'space' => ['abc def'],
            'newline' => ["abc\n"],
            'crlf header' => ["abc\r\nX-Evil: 1"],
            'nul' => ["abc\x00"],
            'umlaut' => ['äbc'],
            'underscore' => ['abc_def'],
            'backslash' => ['abc\\def'],
            '37 chars' => [str_repeat('a', 37)],
            'empty' => [''],
        ];
    }

    /** @dataProvider injectedCommentIds */
    #[\PHPUnit\Framework\Attributes\DataProvider('injectedCommentIds')]
    public function testACommentIdOutsideTheContractNeverReachesTheUrl(string $commentId): void
    {
        $transport = new FakePubreadyTransport([]);
        $client = $this->client($transport, self::vector(0));
        $this->assertSame('invalid_request', $client->reply(42, $commentId, self::ACTOR, 'hi')['error']);
        $this->assertSame('invalid_request', $client->resolve(42, $commentId, self::ACTOR, 'n')['error']);
        $this->assertSame('invalid_request', $client->reopen(42, $commentId, self::ACTOR)['error']);
        $this->assertSame([], $transport->sent);
    }

    public function testTheLongestAndShortestValidCommentIdsAreSent(): void
    {
        $transport = new FakePubreadyTransport([['status' => 200, 'body' => '{"comment":{}}'], ['status' => 200, 'body' => '{"comment":{}}']]);
        $client = $this->client($transport, self::vector(0));
        $this->assertTrue($client->reopen(42, str_repeat('Z', 36), self::ACTOR)['ok']);
        $this->assertTrue($client->reopen(42, '0', self::ACTOR)['ok']);
        $this->assertStringEndsWith('/comments/' . str_repeat('Z', 36) . '/reopen/', $transport->sent[0]['url']);
        $this->assertStringEndsWith('/comments/0/reopen/', $transport->sent[1]['url']);
    }

    public function testSubmissionIdBoundsForEveryAction(): void
    {
        $transport = new FakePubreadyTransport([['status' => 200, 'body' => self::listBody()]]);
        $client = $this->client($transport, self::vector(0));
        foreach ([0, -1, 2147483648, PHP_INT_MAX, PHP_INT_MIN] as $id) {
            $this->assertSame('invalid_request', $client->listComments($id, self::ACTOR)['error']);
            $this->assertSame('invalid_request', $client->reply($id, self::COMMENT_ID, self::ACTOR, 'x')['error']);
            $this->assertSame('invalid_request', $client->resolve($id, self::COMMENT_ID, self::ACTOR, null)['error']);
            $this->assertSame('invalid_request', $client->reopen($id, self::COMMENT_ID, self::ACTOR)['error']);
        }
        $this->assertSame([], $transport->sent);
        $this->assertTrue($client->listComments(2147483647, self::ACTOR)['ok']);
        $this->assertStringEndsWith('/submissions/2147483647/comments/', $transport->sent[0]['url']);
    }

    /**
     * Contract §1: every path ends with "/", no query string, the signed path
     * is exactly the path of the URL sent.
     */
    public function testEveryRequestUrlIsTheBaseUrlPlusTheSignedPathWithoutQuery(): void
    {
        $ok = ['status' => 200, 'body' => '{"comment":{}}'];
        $transport = new FakePubreadyTransport([['status' => 200, 'body' => self::listBody()], $ok, $ok, $ok]);
        $client = $this->client($transport, self::vector(0));
        $client->listComments(42, self::ACTOR);
        $client->reply(42, self::COMMENT_ID, self::ACTOR, 'x');
        $client->resolve(42, self::COMMENT_ID, self::ACTOR, 'n');
        $client->reopen(42, self::COMMENT_ID, self::ACTOR);
        $this->assertCount(4, $transport->sent);
        foreach ($transport->sent as $req) {
            $parts = parse_url($req['url']);
            $this->assertSame('https', $parts['scheme']);
            $this->assertSame('pubready.example', $parts['host']);
            $this->assertArrayNotHasKey('query', $parts);
            $this->assertArrayNotHasKey('fragment', $parts);
            $this->assertStringStartsWith('/api/ojs-plugin/v1/submissions/42/comments/', $parts['path']);
            $this->assertStringEndsWith('/', $parts['path']);
        }
    }

    /**
     * Re-verify every sent request the way pubReady does (§2.4): the
     * signature over the headers as sent, the path of the URL and the body
     * bytes as sent. A client that signed one string and sent another fails.
     */
    public function testEverySentRequestVerifiesAgainstWhatWasSent(): void
    {
        $v = self::vector(0);
        $key = PubreadyCommentsSigner::decodeSecret($v['secret']);
        $ok = ['status' => 200, 'body' => '{"comment":{}}'];
        $transport = new FakePubreadyTransport([['status' => 200, 'body' => self::listBody()], $ok, $ok, $ok, $ok]);
        $client = new PubreadyCommentsClient(
            new PubreadyCommentsConfig('https://pubready.example', 'jrnl-1', $key),
            $transport,
            fn () => 1766309400
        );
        $client->listComments(42, self::ACTOR);
        $client->reply(42, self::COMMENT_ID, self::ACTOR, "Größe </textarea> {{ x }}\r\n\"q\" \\ /");
        $client->resolve(42, self::COMMENT_ID, self::ACTOR, 'note ✓');
        $client->resolve(42, self::COMMENT_ID, self::ACTOR, null);
        $client->reopen(42, self::COMMENT_ID, self::ACTOR);
        $this->assertCount(5, $transport->sent);
        foreach ($transport->sent as $req) {
            $h = $req['headers'];
            $canonical = PubreadyCommentsSigner::canonical($req['method'], parse_url($req['url'], PHP_URL_PATH), $h['X-Pubready-Timestamp'], $h['X-Pubready-Nonce'], $h['X-Pubready-Actor'], $req['body']);
            $this->assertSame(hash_hmac('sha256', $canonical, $key), $h['X-Pubready-Signature']);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $h['X-Pubready-Signature']);
            $this->assertSame('jrnl-1', $h['X-Pubready-Journal']);
            $this->assertSame('1766309400', $h['X-Pubready-Timestamp']);
            $this->assertSame(PubreadyCommentsSigner::actorHeader(17, 'Jürgen Müller', 'author'), $h['X-Pubready-Actor']);
            $this->assertSame(5.0, $req['timeout']);
            if ($req['method'] === 'POST') {
                $this->assertIsArray(json_decode($req['body'], true, 512, JSON_THROW_ON_ERROR));
            }
        }
        $this->assertSame(['content' => "Größe </textarea> {{ x }}\r\n\"q\" \\ /"], json_decode($transport->sent[1]['body'], true));
        $this->assertSame('{"note":"note ✓"}', $transport->sent[2]['body']);
    }

    /** @return array<string, array{0: int, 1: string, 2: string}> */
    public static function failedAnswers(): array
    {
        return [
            'bad signature (§2.5: 404 not_found)' => [404, '{"error":"not_found"}', 'not_found'],
            'clock' => [401, '{"error":"timestamp_out_of_window"}', 'timestamp_out_of_window'],
            'nonce' => [401, '{"error":"nonce_reused"}', 'nonce_reused'],
            'actor' => [400, '{"error":"invalid_actor"}', 'invalid_actor'],
            'ambiguous' => [409, '{"error":"submission_ambiguous"}', 'submission_ambiguous'],
            'too large' => [413, '{"error":"body_too_large"}', 'body_too_large'],
            'rate limited' => [429, '{"error":"rate_limited"}', 'rate_limited'],
            'not migrated' => [501, '{"error":"ojs_comments_unavailable"}', 'ojs_comments_unavailable'],
            '500 generic' => [500, '{"error":"internal_error"}', 'internal_error'],
            '502 html from a proxy' => [502, '<html>Bad gateway</html>', 'http_502'],
            '503 empty' => [503, '', 'http_503'],
            '500 list body' => [500, '["internal_error"]', 'http_500'],
            'error not a string' => [400, '{"error":{"code":"x"}}', 'http_400'],
            'redirect' => [308, '', 'http_308'],
            'informational' => [100, '', 'http_100'],
        ];
    }

    /** @dataProvider failedAnswers */
    #[\PHPUnit\Framework\Attributes\DataProvider('failedAnswers')]
    public function testEveryFailedAnswerIsAResultWithNoData(int $status, string $body, string $error): void
    {
        $transport = new FakePubreadyTransport([['status' => $status, 'body' => $body], ['status' => $status, 'body' => $body]]);
        $client = $this->client($transport, self::vector(0));
        $this->assertSame(['ok' => false, 'status' => $status, 'data' => null, 'error' => $error], $client->listComments(42, self::ACTOR));
        $this->assertSame(['ok' => false, 'status' => $status, 'data' => null, 'error' => $error], $client->reply(42, self::COMMENT_ID, self::ACTOR, 'x'));
    }

    public function testASuccessStatusWithoutAJsonObjectIsInvalid(): void
    {
        foreach (['', 'null', '1', '"x"', '[]', '[{"id":"a"}]', '{"a":1', "\xff"] as $body) {
            $transport = new FakePubreadyTransport([['status' => 200, 'body' => $body]]);
            $result = $this->client($transport, self::vector(0))->listComments(42, self::ACTOR);
            $this->assertSame(['ok' => false, 'status' => 200, 'data' => null, 'error' => 'invalid_response'], $result, var_export($body, true));
        }
        $transport = new FakePubreadyTransport([['status' => 299, 'body' => '{"a":1}']]);
        $this->assertTrue($this->client($transport, self::vector(0))->listComments(42, self::ACTOR)['ok']);
    }

    public function testLogLineHints(): void
    {
        $result = fn (int $status, string $error) => ['ok' => false, 'status' => $status, 'data' => null, 'error' => $error];
        $this->assertSame(
            'xmlEditor: pubReady comments count failed for submission 9: status 0, unreachable (pubReady could not be reached)',
            PubreadyCommentsClient::logLine('count', 9, $result(0, 'unreachable'))
        );
        // The journal-id hint is only for the list call; a reply 404 is a gone comment.
        $this->assertSame(
            'xmlEditor: pubReady comments reply failed for submission 9: status 404, not_found',
            PubreadyCommentsClient::logLine('reply', 9, $result(404, 'not_found'))
        );
        $this->assertSame(
            'xmlEditor: pubReady comments list failed for submission 9: status 500, internal_error',
            PubreadyCommentsClient::logLine('list', 9, $result(500, 'internal_error'))
        );
    }

    /**
     * Whatever pubReady answers, the secret (text, bytes, hex, base64) never
     * appears in a result, a log line, the URL or the body sent.
     */
    public function testTheSecretNeverLeavesTheClient(): void
    {
        $v = self::vector(0);
        $key = PubreadyCommentsSigner::decodeSecret($v['secret']);
        $forms = [$v['secret'], $key, bin2hex($key), base64_encode($key), rtrim(base64_encode($key), '=')];
        $transport = new FakePubreadyTransport([
            ['status' => 200, 'body' => self::listBody()],
            ['status' => 404, 'body' => '{"error":"not_found"}'],
            ['status' => 500, 'body' => '{"error":"internal_error","detail":"' . $v['secret'] . '"}'],
            new \RuntimeException('cURL error 28 with key ' . $v['secret']),
            ['status' => 200, 'body' => '<html>' . $v['secret']],
            ['status' => 401, 'body' => '{"error":"timestamp_out_of_window"}'],
        ]);
        $client = new PubreadyCommentsClient(
            new PubreadyCommentsConfig('https://pubready.example', 'j1', $key),
            $transport,
            fn () => 1766309400,
            fn () => '0123456789abcdef0123456789abcdef'
        );
        $results = [
            'list' => $client->listComments(42, self::ACTOR),
            'reply' => $client->reply(42, self::COMMENT_ID, self::ACTOR, 'x'),
            'resolve' => $client->resolve(42, self::COMMENT_ID, self::ACTOR, 'n'),
            'reopen' => $client->reopen(42, self::COMMENT_ID, self::ACTOR),
            'count' => $client->listComments(42, self::ACTOR, 2.0),
            'again' => $client->listComments(42, self::ACTOR),
            'local' => $client->reply(0, self::COMMENT_ID, self::ACTOR, 'x'),
        ];
        // print_r shows the client's config through its __debugInfo.
        $seen = var_export($results, true) . print_r($client, true);
        foreach ($results as $action => $result) {
            $seen .= PubreadyCommentsClient::logLine($action, 42, $result);
        }
        foreach ($forms as $form) {
            $this->assertStringNotContainsString($form, $seen);
        }
        foreach ($transport->sent as $req) {
            foreach ($forms as $form) {
                $this->assertStringNotContainsString($form, $req['url'] . $req['body'] . implode("\n", $req['headers']));
            }
        }
        $this->assertSame('unreachable', $results['reopen']['error']);
        $this->assertSame('http_500', 'http_' . $results['resolve']['status']);
        $this->assertNull($results['resolve']['data']);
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
