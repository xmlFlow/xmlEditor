<?php

use APP\plugins\generic\xmlEditor\PubreadyActor;
use APP\plugins\generic\xmlEditor\PubreadyCommentsClient;
use APP\plugins\generic\xmlEditor\PubreadyTransport;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyTransport.php';
require_once dirname(__FILE__) . '/../PubreadyActor.php';
require_once dirname(__FILE__) . '/../PubreadyResult.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsClient.php';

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

/**
 * The signing contract (pubReady docs/ojs-author-comments-contract.md §2): the
 * fixture holds six vectors computed with node:crypto and re-checked with PHP
 * and Python. Every one must come out byte for byte.
 */
class PubreadyCommentsClientTest extends TestCase
{
    private const JOURNAL = 'jrnl-test-0001';
    private const BASE = 'https://pubready.example';

    /** @return array<string, array{0: array}> */
    public static function vectors(): array
    {
        $data = json_decode((string) file_get_contents(__DIR__ . '/fixtures/pubready-comments-hmac-vectors.json'), true, 512, JSON_THROW_ON_ERROR);
        $out = [];
        foreach ($data['vectors'] as $vector) {
            $out[$vector['name']] = [$vector];
        }
        return $out;
    }

    private function actorOf(array $vector): PubreadyActor
    {
        $actor = PubreadyActor::create($vector['actor']['ojsUserId'], $vector['actor']['name'], $vector['actor']['role']);
        $this->assertNotNull($actor);
        return $actor;
    }

    private function client(array $vector, PubreadyTransport $transport): PubreadyCommentsClient
    {
        return new PubreadyCommentsClient(
            self::BASE,
            $vector['journalId'],
            $vector['secret'],
            $transport,
            fn () => (int) $vector['timestamp'],
            fn () => $vector['nonce']
        );
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testActorHeaderMatchesTheVector(array $vector): void
    {
        $this->assertSame($vector['actorHeader'], $this->actorOf($vector)->header());
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testBodyHashMatchesTheVector(array $vector): void
    {
        $this->assertSame($vector['bodySha256'], PubreadyCommentsClient::bodySha256($vector['body']));
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testCanonicalStringMatchesTheVector(array $vector): void
    {
        $this->assertSame($vector['canonical'], PubreadyCommentsClient::canonical(
            $vector['method'],
            $vector['path'],
            $vector['timestamp'],
            $vector['nonce'],
            $vector['actorHeader'],
            $vector['bodySha256']
        ));
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testSignatureMatchesTheVector(array $vector): void
    {
        $key = PubreadyCommentsClient::decodeSecret($vector['secret']);
        $this->assertNotNull($key);
        $this->assertSame(32, strlen($key));
        $this->assertSame($vector['signature'], PubreadyCommentsClient::sign($key, $vector['canonical']));
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testSignedRequestCarriesTheVectorHeaders(array $vector): void
    {
        $request = $this->client($vector, new RecordingPubreadyTransport())
            ->signedRequest($vector['method'], $vector['path'], $this->actorOf($vector), $vector['body']);

        $this->assertSame(self::BASE . $vector['path'], $request['url']);
        $this->assertSame($vector['body'], $request['body']);
        $this->assertSame($vector['journalId'], $request['headers']['X-Pubready-Journal']);
        $this->assertSame($vector['timestamp'], $request['headers']['X-Pubready-Timestamp']);
        $this->assertSame($vector['nonce'], $request['headers']['X-Pubready-Nonce']);
        $this->assertSame($vector['actorHeader'], $request['headers']['X-Pubready-Actor']);
        $this->assertSame($vector['signature'], $request['headers']['X-Pubready-Signature']);
        $this->assertSame('application/json', $request['headers']['Accept']);
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testOneChangedByteChangesTheSignature(array $vector): void
    {
        $key = PubreadyCommentsClient::decodeSecret($vector['secret']);
        $sign = fn (string $path, string $actor, string $body) => PubreadyCommentsClient::sign($key, PubreadyCommentsClient::canonical(
            $vector['method'],
            $path,
            $vector['timestamp'],
            $vector['nonce'],
            $actor,
            PubreadyCommentsClient::bodySha256($body)
        ));

        $this->assertSame($vector['signature'], $sign($vector['path'], $vector['actorHeader'], $vector['body']));
        $this->assertNotSame($vector['signature'], $sign(rtrim($vector['path'], '/'), $vector['actorHeader'], $vector['body']));
        $this->assertNotSame($vector['signature'], $sign($vector['path'], $vector['actorHeader'] . 'A', $vector['body']));
        $this->assertNotSame($vector['signature'], $sign($vector['path'], $vector['actorHeader'], $vector['body'] . ' '));
    }

    /** The real calls build exactly the vector bodies (built once, hashed, sent). */
    public function testEndpointCallsSendTheVectorBodies(): void
    {
        $vectors = array_column(self::vectors(), 0);
        $byName = [];
        foreach ($vectors as $v) {
            $byName[$v['name']] = $v;
        }
        $comment = '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11';

        $v = $byName['GET list, author, empty body'];
        $t = new RecordingPubreadyTransport(200, '{"submissionId":42,"openCount":0,"comments":[]}');
        $this->client($v, $t)->listComments(42, $this->actorOf($v));
        $this->assertSame('GET', $t->requests[0]['method']);
        $this->assertSame($v['signature'], $t->requests[0]['headers']['X-Pubready-Signature']);

        $v = $byName['POST reply, non-ASCII content (umlaut, sharp s, en dash, micro sign)'];
        $t = new RecordingPubreadyTransport(201, '{"comment":{}}');
        $this->client($v, $t)->reply(42, $comment, $this->actorOf($v), 'Danke für den Hinweis – die Größe ist jetzt 5 µm.');
        $this->assertSame(self::BASE . $v['path'], $t->requests[0]['url']);
        $this->assertSame($v['body'], $t->requests[0]['body']);
        $this->assertSame($v['signature'], $t->requests[0]['headers']['X-Pubready-Signature']);
        $this->assertSame('application/json', $t->requests[0]['headers']['Content-Type']);

        $v = $byName['POST reopen, editor whose name has double and single quotes'];
        $t = new RecordingPubreadyTransport(200, '{"comment":{}}');
        $this->client($v, $t)->reopen(1907, $comment, $this->actorOf($v));
        $this->assertSame(self::BASE . $v['path'], $t->requests[0]['url']);
        $this->assertSame('{}', $t->requests[0]['body']);
        $this->assertSame($v['signature'], $t->requests[0]['headers']['X-Pubready-Signature']);
    }

    public function testResolveWithoutNoteSendsAnEmptyObjectAndWithNoteSendsIt(): void
    {
        $v = array_column(self::vectors(), 0)[0];
        $t = new RecordingPubreadyTransport(200, '{"comment":{}}');
        $client = $this->client($v, $t);
        $client->resolve(42, 'abc', $this->actorOf($v), null);
        $client->resolve(42, 'abc', $this->actorOf($v), 'Done </script>');

        $this->assertSame('{}', $t->requests[0]['body']);
        $this->assertSame('{"note":"Done </script>"}', $t->requests[1]['body']);
        $this->assertSame(self::BASE . '/api/ojs-plugin/v1/submissions/42/comments/abc/resolve/', $t->requests[0]['url']);
    }

    public function testHttpOptionsAreFixed(): void
    {
        $v = array_column(self::vectors(), 0)[0];
        $t = new RecordingPubreadyTransport(200, '{"submissionId":42,"openCount":0,"comments":[]}');
        $this->client($v, $t)->listComments(42, $this->actorOf($v));

        $options = $t->requests[0]['options'];
        $this->assertSame(5.0, $options['timeout']);
        $this->assertSame(5.0, $options['connect_timeout']);
        $this->assertFalse($options['allow_redirects']);
        $this->assertTrue($options['verify']);
        $this->assertFalse($options['http_errors']);
    }

    public function testAShorterTimeoutCanBeAskedForTheDashboardCount(): void
    {
        $v = array_column(self::vectors(), 0)[0];
        $t = new RecordingPubreadyTransport(200, '{"submissionId":42,"openCount":3,"comments":[]}');
        $result = $this->client($v, $t)->listComments(42, $this->actorOf($v), 2.0);

        $this->assertSame(2.0, $t->requests[0]['options']['timeout']);
        $this->assertSame(2.0, $t->requests[0]['options']['connect_timeout']);
        $this->assertTrue($result->ok);
        $this->assertSame(3, $result->data['openCount']);
    }

    public function testEveryRequestGetsAFreshNonceByDefault(): void
    {
        $t = new RecordingPubreadyTransport(200, '{"submissionId":42,"openCount":0,"comments":[]}');
        $client = new PubreadyCommentsClient(self::BASE, self::JOURNAL, rtrim(strtr(base64_encode(str_repeat('k', 32)), '+/', '-_'), '='), $t);
        $actor = PubreadyActor::create(1, 'A', 'author');
        $client->listComments(1, $actor);
        $client->listComments(1, $actor);

        $a = $t->requests[0]['headers']['X-Pubready-Nonce'];
        $b = $t->requests[1]['headers']['X-Pubready-Nonce'];
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $a);
        $this->assertNotSame($a, $b);
        $this->assertMatchesRegularExpression('/^[1-9][0-9]{0,11}$/D', $t->requests[0]['headers']['X-Pubready-Timestamp']);
    }

    public function testDecodeSecretAcceptsOnly32Bytes(): void
    {
        $this->assertNull(PubreadyCommentsClient::decodeSecret(''));
        $this->assertNull(PubreadyCommentsClient::decodeSecret('abc'));
        $this->assertNull(PubreadyCommentsClient::decodeSecret(str_repeat('A', 42)));
        // Standard base64 alphabet and padding are not base64url without padding.
        $this->assertNull(PubreadyCommentsClient::decodeSecret('B6cNFdr+OOaR9aBoKOvuitQ2e1anaSg8/CpRm5WnaSQ'));
        $this->assertNull(PubreadyCommentsClient::decodeSecret('B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ='));
        $this->assertNull(PubreadyCommentsClient::decodeSecret(' B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ'));
        $this->assertSame(32, strlen((string) PubreadyCommentsClient::decodeSecret('B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ')));
    }

    public function testAnUnusableSecretMakesNoCall(): void
    {
        $t = new RecordingPubreadyTransport();
        $client = new PubreadyCommentsClient(self::BASE, self::JOURNAL, 'not-a-secret', $t);
        $result = $client->listComments(42, PubreadyActor::create(1, 'A', 'author'));

        $this->assertFalse($result->ok);
        $this->assertSame('not_configured', $result->error);
        $this->assertSame([], $t->requests);
    }

    public function testAMalformedJournalIdMakesNoCall(): void
    {
        $t = new RecordingPubreadyTransport();
        $client = new PubreadyCommentsClient(self::BASE, "j\nx", 'B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ', $t);
        $result = $client->listComments(42, PubreadyActor::create(1, 'A', 'author'));

        $this->assertSame('not_configured', $result->error);
        $this->assertSame([], $t->requests);
    }

    public function testBadPathParametersMakeNoCall(): void
    {
        $v = array_column(self::vectors(), 0)[0];
        $t = new RecordingPubreadyTransport();
        $client = $this->client($v, $t);
        $actor = $this->actorOf($v);

        $this->assertSame('invalid_request', $client->listComments(0, $actor)->error);
        $this->assertSame('invalid_request', $client->reply(42, '../x', $actor, 'Hi')->error);
        $this->assertSame('invalid_request', $client->reopen(42, str_repeat('a', 37), $actor)->error);
        $this->assertSame([], $t->requests);
    }

    public function testInvalidContentAndNoteMakeNoCall(): void
    {
        $v = array_column(self::vectors(), 0)[0];
        $t = new RecordingPubreadyTransport();
        $client = $this->client($v, $t);
        $actor = $this->actorOf($v);

        $this->assertSame('invalid_content', $client->reply(42, 'c1', $actor, '   ')->error);
        $this->assertSame('invalid_content', $client->reply(42, 'c1', $actor, str_repeat('ä', 5001))->error);
        $this->assertSame('invalid_content', $client->reply(42, 'c1', $actor, "a\x00b")->error);
        $this->assertSame('invalid_note', $client->resolve(42, 'c1', $actor, " \n ")->error);
        $this->assertSame('invalid_note', $client->resolve(42, 'c1', $actor, str_repeat('x', 2001))->error);
        $this->assertSame([], $t->requests);
    }

    public function testContentRulesAtTheLimits(): void
    {
        $this->assertTrue(PubreadyCommentsClient::isValidText(str_repeat('ä', 5000), 5000));
        $this->assertTrue(PubreadyCommentsClient::isValidText("line\r\n\tnext", 5000));
        $this->assertFalse(PubreadyCommentsClient::isValidText("a\x7Fb", 5000));
        $this->assertFalse(PubreadyCommentsClient::isValidText("a\x0Bb", 5000));
        $this->assertFalse(PubreadyCommentsClient::isValidText("\xC3", 5000), 'invalid UTF-8');
        $this->assertFalse(PubreadyCommentsClient::isValidText('', 5000));
    }

    public function testExpectedStatusWithAJsonObjectIsOk(): void
    {
        $v = array_column(self::vectors(), 0)[0];
        $result = $this->client($v, new RecordingPubreadyTransport(201, '{"comment":{"id":"c1"}}'))
            ->reply(42, 'c1', $this->actorOf($v), 'Hi');

        $this->assertTrue($result->ok);
        $this->assertSame(201, $result->status);
        $this->assertSame(['comment' => ['id' => 'c1']], $result->data);
    }

    public function testAnUnexpectedSuccessStatusIsAFailure(): void
    {
        $v = array_column(self::vectors(), 0)[0];
        // A reply answers 201; a 200 is not what the contract promises.
        $result = $this->client($v, new RecordingPubreadyTransport(200, '{"comment":{}}'))
            ->reply(42, 'c1', $this->actorOf($v), 'Hi');

        $this->assertFalse($result->ok);
    }

    public function testErrorBodiesGiveTheirCode(): void
    {
        $v = array_column(self::vectors(), 0)[0];
        $result = $this->client($v, new RecordingPubreadyTransport(409, '{"error":"comment_not_open"}'))
            ->resolve(42, 'c1', $this->actorOf($v), null);

        $this->assertFalse($result->ok);
        $this->assertSame(409, $result->status);
        $this->assertSame('comment_not_open', $result->error);
    }

    public function testAnErrorCodeThatIsNotATokenIsNotPassedOn(): void
    {
        $v = array_column(self::vectors(), 0)[0];
        $result = $this->client($v, new RecordingPubreadyTransport(400, '{"error":"<b>x</b>"}'))
            ->reply(42, 'c1', $this->actorOf($v), 'Hi');

        $this->assertSame('http_error', $result->error);
    }

    public function testInvalidJsonIsAFailure(): void
    {
        $v = array_column(self::vectors(), 0)[0];
        $result = $this->client($v, new RecordingPubreadyTransport(200, '<html>'))->listComments(42, $this->actorOf($v));

        $this->assertFalse($result->ok);
        $this->assertSame('invalid_response', $result->error);
    }

    public function testANetworkFailureIsAFailureNotAnException(): void
    {
        $v = array_column(self::vectors(), 0)[0];
        $result = $this->client($v, new RecordingPubreadyTransport(0, '', new \RuntimeException('cURL error 28 secret-ish detail')))
            ->listComments(42, $this->actorOf($v));

        $this->assertFalse($result->ok);
        $this->assertSame(0, $result->status);
        $this->assertSame('unreachable', $result->error);
    }

    public function testTheLogLineNamesSubmissionStatusAndCodeButNoSecret(): void
    {
        $v = array_column(self::vectors(), 0)[0];
        $t = new RecordingPubreadyTransport(404, '{"error":"not_found"}');
        $result = $this->client($v, $t)->listComments(42, $this->actorOf($v));
        $line = PubreadyCommentsClient::logLine('list', 42, $result);

        $this->assertStringContainsString('42', $line);
        $this->assertStringContainsString('404', $line);
        $this->assertStringContainsString('not_found', $line);
        $this->assertStringContainsString('check the pubReady journal id and secret', $line);
        $this->assertStringNotContainsString($v['secret'], $line);
        $this->assertStringNotContainsString($t->requests[0]['headers']['X-Pubready-Signature'], $line);
    }

    public function testTheLogLineAsksToCheckTheClockOnATimestampError(): void
    {
        $v = array_column(self::vectors(), 0)[0];
        $result = $this->client($v, new RecordingPubreadyTransport(401, '{"error":"timestamp_out_of_window"}'))
            ->listComments(42, $this->actorOf($v));

        $this->assertStringContainsString('check the server clock', PubreadyCommentsClient::logLine('list', 42, $result));
    }
}
