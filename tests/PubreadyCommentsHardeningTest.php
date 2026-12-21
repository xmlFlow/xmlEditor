<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/PubreadyRequestSigner.inc.php';
require_once dirname(__FILE__) . '/../classes/PubreadyCommentsClient.inc.php';
require_once dirname(__FILE__) . '/../classes/PubreadyCommentsSettings.inc.php';
require_once dirname(__FILE__) . '/../classes/PubreadyCommentsView.inc.php';
require_once dirname(__FILE__) . '/../classes/PubreadyCommentsAccess.inc.php';
require_once dirname(__FILE__) . '/support/ErrorLogCapture.php';

/** Records every request and answers with $next (a response, a Throwable or a callable). */
class HardeningFakeHttp
{
    /** @var array[] */
    public $calls = [];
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

class HardeningFakeResponse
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

/**
 * What a security reviewer asks of the pubReady comments code that runs
 * without OJS: exact signing bytes, a secret that never leaves the signer,
 * path parameters that cannot inject, untrusted answers that are never
 * believed, and settings that only accept an https origin.
 */
class PubreadyCommentsHardeningTest extends TestCase
{
    use ErrorLogCapture;

    /** TEST-ONLY secret of the shared vectors. */
    private const SECRET = 'B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ';
    private const COMMENT_ID = '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11';
    private const ACTOR = ['ojsUserId' => 17, 'name' => 'Jana Novak', 'role' => 'author'];

    /** @var HardeningFakeHttp */
    private $http;
    /** @var string[] */
    private $logged = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->http = new HardeningFakeHttp();
        $this->http->next = new HardeningFakeResponse(200, '{"openCount":0,"comments":[]}');
        $this->logged = [];
    }

    /** @return array[] */
    private static function vectors(): array
    {
        $data = json_decode(file_get_contents(dirname(__FILE__) . '/fixtures/pubready-comments-hmac-vectors.json'), true);
        return $data['vectors'];
    }

    private function client($secret = self::SECRET, $withLog = true): PubreadyCommentsClient
    {
        $logged = & $this->logged;
        return new PubreadyCommentsClient(
            $this->http,
            'https://www.pubready.app',
            'jrnl-test-0001',
            $secret,
            function () {
                return 1766300000;
            },
            null,
            $withLog ? function ($line) use (&$logged) {
                $logged[] = $line;
            } : null
        );
    }

    /** Every form the secret could leak in. */
    private static function secretForms(): array
    {
        $key = (string) PubreadyRequestSigner::decodeSecret(self::SECRET);
        return [self::SECRET, bin2hex($key), base64_encode($key), $key];
    }

    private function assertNoSecretIn($text, $what): void
    {
        foreach (self::secretForms() as $form) {
            $this->assertStringNotContainsString($form, (string) $text, $what . ' carries the secret');
        }
    }

    /**
     * Server side of contract §2.4, written from the contract (not from the
     * signer): rebuild the canonical string from what went over the wire.
     */
    private static function verifies(array $call, $secret = self::SECRET): bool
    {
        $h = $call['options']['headers'];
        $path = (string) parse_url($call['url'], PHP_URL_PATH);
        $body = isset($call['options']['body']) ? $call['options']['body'] : '';
        $canonical = $call['method'] . "\n" . $path . "\n" . $h['X-Pubready-Timestamp'] . "\n" . $h['X-Pubready-Nonce']
            . "\n" . $h['X-Pubready-Actor'] . "\n" . hash('sha256', $body);
        $padded = strtr($secret, '-_', '+/');
        $key = base64_decode($padded . str_repeat('=', (4 - strlen($padded) % 4) % 4), true);
        return hash_equals(hash_hmac('sha256', $canonical, $key), $h['X-Pubready-Signature']);
    }

    // --- signer: exact bytes ----------------------------------------------

    public function testTheCanonicalStringIsSixLfLinesWithNoTrailingNewlineForEveryVector(): void
    {
        foreach (self::vectors() as $v) {
            $canonical = PubreadyRequestSigner::canonical($v['method'], $v['path'], $v['timestamp'], $v['nonce'], $v['actorHeader'], $v['bodySha256']);

            $this->assertSame(bin2hex($v['canonical']), bin2hex($canonical), $v['name']);
            $this->assertSame(5, substr_count($canonical, "\n"), $v['name']);
            $this->assertStringNotContainsString("\r", $canonical);
            $this->assertStringEndsNotWith("\n", $canonical);
            $this->assertSame(
                [$v['method'], $v['path'], $v['timestamp'], $v['nonce'], $v['actorHeader'], $v['bodySha256']],
                explode("\n", $canonical)
            );
        }
    }

    public function testTheMethodIsUppercasedSoALowercaseCallSignsTheSame(): void
    {
        $v = self::vectors()[0];
        $this->assertSame(
            $v['canonical'],
            PubreadyRequestSigner::canonical(strtolower($v['method']), $v['path'], $v['timestamp'], $v['nonce'], $v['actorHeader'], $v['bodySha256'])
        );
    }

    public function testTheKeyIsTheDecodedBytesNeverTheSecretString(): void
    {
        foreach (self::vectors() as $v) {
            $this->assertNotSame($v['signature'], PubreadyRequestSigner::sign($v['secret'], $v['canonical']), $v['name']);
        }
    }

    public function testEverySignatureIs64LowercaseHexAndTheHeadersAreExactlyTheFive(): void
    {
        foreach (self::vectors() as $v) {
            $headers = PubreadyRequestSigner::headers(
                $v['journalId'],
                PubreadyRequestSigner::decodeSecret($v['secret']),
                $v['method'],
                $v['path'],
                $v['timestamp'],
                $v['nonce'],
                $v['actorHeader'],
                $v['body']
            );
            $this->assertSame(
                ['X-Pubready-Journal', 'X-Pubready-Timestamp', 'X-Pubready-Nonce', 'X-Pubready-Actor', 'X-Pubready-Signature'],
                array_keys($headers)
            );
            $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $headers['X-Pubready-Signature']);
            foreach ($headers as $name => $value) {
                $this->assertNoSecretIn($value, $name);
            }
        }
    }

    public function testTheActorHeaderIsUnpaddedBase64urlOfExactlyTheThreeKeys(): void
    {
        $header = PubreadyRequestSigner::actorHeader('17', "Anna \"Ann\" O'Brien / \u{00FC}", 'editor');

        $this->assertMatchesRegularExpression('/\A[A-Za-z0-9_-]+\z/', $header);
        $json = base64_decode(strtr($header, '-_', '+/'), false);
        $this->assertSame('{"ojsUserId":17,"name":"Anna \"Ann\" O\'Brien / ' . "\u{00FC}" . '","role":"editor"}', $json);
    }

    public function testTheLongestAllowedNameStaysWithinTheActorHeaderLimit(): void
    {
        // 255 four-byte code points, the worst case Access::actor() lets through.
        $actor = PubreadyCommentsAccess::actor(2147483647, str_repeat("\u{1F600}", 400), 'u', 'editor');
        $header = PubreadyRequestSigner::actorHeader($actor['ojsUserId'], $actor['name'], $actor['role']);

        $this->assertSame(255, mb_strlen($actor['name'], 'UTF-8'));
        $this->assertLessThanOrEqual(2048, strlen($header));
    }

    public function testANameThatIsNotUtf8HasNoActorHeader(): void
    {
        $this->assertNull(PubreadyRequestSigner::actorHeader(17, "bad \xC3\x28", 'author'));
    }

    public function testEvery43CharBase64urlStringIsAKeyOf32Bytes(): void
    {
        // Why decodeSecret's "not 32 bytes" branch cannot be reached: the
        // regex fixes 43 chars, and 43 base64 chars always decode to 32 bytes.
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
        mt_srand(3);
        for ($i = 0; $i < 200; $i++) {
            $s = '';
            for ($j = 0; $j < 43; $j++) {
                $s .= $alphabet[mt_rand(0, 63)];
            }
            $this->assertSame(32, strlen((string) PubreadyRequestSigner::decodeSecret($s)), $s);
        }
    }

    // --- client: what goes over the wire ------------------------------------

    public function testWhatIsSentVerifiesWithTheSecretAndCarriesTheTextUnchanged(): void
    {
        $content = " </script> \"quoted\" back\\slash /path \u{1F600}\nline two\t ";
        $client = $this->client();

        $client->reply(42, self::COMMENT_ID, $content, self::ACTOR);
        $client->resolve(42, self::COMMENT_ID, "  note \u{00E4} ", self::ACTOR);
        $client->reopen(42, self::COMMENT_ID, self::ACTOR);
        $client->listComments(42, self::ACTOR);

        $this->assertCount(4, $this->http->calls);
        foreach ($this->http->calls as $call) {
            $this->assertTrue(self::verifies($call), $call['url']);
            $this->assertFalse(self::verifies($call, 'ekEa8YrO33F-mknIW9BlaHcxAkspLTsogieqOo7tfJ4'), 'another journal\'s key verifies');
        }
        $this->assertSame(['content' => $content], json_decode($this->http->calls[0]['options']['body'], true));
        $this->assertStringContainsString('</script>', $this->http->calls[0]['options']['body'], 'slashes are not escaped');
        $this->assertSame(['note' => "  note \u{00E4} "], json_decode($this->http->calls[1]['options']['body'], true));
        $this->assertSame('{}', $this->http->calls[2]['options']['body']);
    }

    public function testEveryUrlIsTheOriginPlusTheContractPathWithATrailingSlashAndNoQuery(): void
    {
        $client = $this->client();
        $client->listComments(2147483647, self::ACTOR);
        $client->reply(1, 'A-1', 'x', self::ACTOR);
        $client->resolve(1, 'A-1', null, self::ACTOR);
        $client->reopen(1, 'A-1', self::ACTOR);

        $this->assertSame([
            'https://www.pubready.app/api/ojs-plugin/v1/submissions/2147483647/comments/',
            'https://www.pubready.app/api/ojs-plugin/v1/submissions/1/comments/A-1/replies/',
            'https://www.pubready.app/api/ojs-plugin/v1/submissions/1/comments/A-1/resolve/',
            'https://www.pubready.app/api/ojs-plugin/v1/submissions/1/comments/A-1/reopen/',
        ], array_column($this->http->calls, 'url'));
    }

    public function testASubmissionIdOutsideTheContractNeverReachesPubready(): void
    {
        $client = $this->client();
        foreach (['42', '42/../1', 42.0, -1, 0, 2147483648, PHP_INT_MAX, true, null, [42]] as $id) {
            $this->assertSame('invalid_argument', $client->listComments($id, self::ACTOR)['error'], var_export($id, true));
            $this->assertSame('invalid_argument', $client->reply($id, 'abc', 'x', self::ACTOR)['error']);
            $this->assertSame('invalid_argument', $client->resolve($id, 'abc', null, self::ACTOR)['error']);
            $this->assertSame('invalid_argument', $client->reopen($id, 'abc', self::ACTOR)['error']);
        }
        $this->assertSame([], $this->http->calls);
    }

    public function testACommentIdThatCouldChangeThePathNeverReachesPubready(): void
    {
        $client = $this->client();
        $bad = ['', '..', '../x', 'a/b', 'a\\b', 'a?b=1', 'a#b', 'a%2Fb', 'a b', "a\n", "a\x00", "\u{00E4}", 'a.b', str_repeat('a', 37), null, 42, ['a']];
        foreach ($bad as $id) {
            $this->assertSame('invalid_argument', $client->reply(42, $id, 'x', self::ACTOR)['error'], var_export($id, true));
            $this->assertSame('invalid_argument', $client->resolve(42, $id, 'x', self::ACTOR)['error']);
            $this->assertSame('invalid_argument', $client->reopen(42, $id, self::ACTOR)['error']);
        }
        $this->assertSame([], $this->http->calls);

        $this->assertTrue($client->reopen(42, str_repeat('a', 36), self::ACTOR)['ok']);
    }

    public function testAnActorThatCannotBeEncodedNeverReachesPubready(): void
    {
        $result = $this->client()->listComments(42, ['ojsUserId' => 17, 'name' => "bad \xC3\x28", 'role' => 'author']);

        $this->assertSame(['ok' => false, 'status' => 0, 'data' => null, 'error' => 'invalid_argument'], $result);
        $this->assertSame([], $this->http->calls);
    }

    public function testEveryRequestHasATimestampFromTheClockAndAFreshNonceEvenAfterAFailure(): void
    {
        $this->http->next = new HardeningFakeResponse(503, '');
        $client = $this->client();
        $client->listComments(42, self::ACTOR);
        $this->http->next = new HardeningFakeResponse(200, '{"comments":[]}');
        $client->listComments(42, self::ACTOR);

        $a = $this->http->calls[0]['options']['headers'];
        $b = $this->http->calls[1]['options']['headers'];
        $this->assertSame('1766300000', $a['X-Pubready-Timestamp']);
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $a['X-Pubready-Nonce']);
        $this->assertNotSame($a['X-Pubready-Nonce'], $b['X-Pubready-Nonce']);
    }

    // --- client: untrusted answers ------------------------------------------

    public function testOnlyA200Or201WithAJsonObjectIsSuccess(): void
    {
        $cases = [
            [200, '5'], [200, '"text"'], [200, 'null'], [201, ''], [200, '{"a":1'],
            [204, ''], [202, '{"comments":[]}'], [301, '{"comments":[]}'], [308, ''],
        ];
        foreach ($cases as [$status, $body]) {
            $this->http->next = new HardeningFakeResponse($status, $body);
            $result = $this->client()->listComments(42, self::ACTOR);
            $this->assertFalse($result['ok'], "$status $body");
            $this->assertNull($result['data']);
            $this->assertNull($result['error']);
        }
        $this->assertSame([false], array_unique(array_map(function ($call) {
            return $call['options']['allow_redirects'];
        }, $this->http->calls)));
    }

    public function testAnErrorCodeIsReadOnlyFromA4xxAndOnlyInTheContractShape(): void
    {
        $cases = [
            [500, '{"error":"internal_error"}', null],
            [503, '{"error":"comment_not_open"}', null],
            [409, '{"error":"Comment_Not_Open"}', null],
            [409, '{"error":"' . str_repeat('a', 65) . '"}', null],
            [409, '{"error":["comment_not_open"]}', null],
            [409, '{"error":"<b>x</b>"}', null],
            [400, '["invalid_content"]', null],
            [429, '{"error":"rate_limited"}', 'rate_limited'],
            [401, '{"error":"nonce_reused"}', 'nonce_reused'],
            [409, '{"error":"' . str_repeat('a', 64) . '"}', str_repeat('a', 64)],
        ];
        foreach ($cases as [$status, $body, $code]) {
            $this->http->next = new HardeningFakeResponse($status, $body);
            $result = $this->client()->resolve(42, 'abc', null, self::ACTOR);
            $this->assertSame($status, $result['status']);
            $this->assertSame($code, $result['error'], "$status $body");
        }
    }

    public function testAWrongSignatureAnswerIsAFailureWithTheAdminHintOnlyOnTheList(): void
    {
        // pubReady answers every authentication failure with this 404.
        $this->http->next = new HardeningFakeResponse(404, '{"error":"not_found"}');
        $client = $this->client();

        $this->assertFalse($client->listComments(42, self::ACTOR)['ok']);
        $this->assertFalse($client->reply(42, 'abc', 'x', self::ACTOR)['ok']);

        $this->assertStringContainsString('check the pubReady journal id and secret', $this->logged[0]);
        $this->assertStringNotContainsString('check the pubReady journal id', $this->logged[1]);
    }

    public function testTheDefaultLogIsErrorLogAndCarriesNoSecretSignatureOrText(): void
    {
        $this->http->next = new HardeningFakeResponse(409, '{"error":"comment_not_open"}');
        $log = self::errorLogOf(function () {
            $this->client(self::SECRET, false)->reply(42, 'abc', 'THE AUTHOR TEXT', self::ACTOR);
        });

        $this->assertStringContainsString('XML Editor pubReady comments: submission 42, status 409: comment_not_open', $log);
        $this->assertNoSecretIn($log, 'the log');
        $this->assertStringNotContainsString('THE AUTHOR TEXT', $log);
        $this->assertStringNotContainsString($this->http->calls[0]['options']['headers']['X-Pubready-Signature'], $log);
        $this->assertStringNotContainsString($this->http->calls[0]['options']['headers']['X-Pubready-Actor'], $log);
    }

    public function testATransportErrorIsLoggedByClassOnlyAndNeverReturned(): void
    {
        $this->http->next = new \RuntimeException('cURL error 7 for https://www.pubready.app/?k=' . self::SECRET . ' ana@example.org');
        $result = $this->client()->listComments(42, self::ACTOR);

        $this->assertSame(['ok' => false, 'status' => 0, 'data' => null, 'error' => null], $result);
        $this->assertSame(['XML Editor pubReady comments: submission 42, status 0: unreachable (RuntimeException)'], $this->logged);
    }

    public function testNoFailureResultOrLogLineEverCarriesTheSecret(): void
    {
        $answers = [
            new \RuntimeException(self::SECRET),
            new HardeningFakeResponse(500, self::SECRET),
            new HardeningFakeResponse(400, '{"error":"' . self::SECRET . '"}'),
            new HardeningFakeResponse(200, 'x' . self::SECRET),
        ];
        foreach ($answers as $answer) {
            $this->http->next = $answer;
            $this->assertNoSecretIn(var_export($this->client()->listComments(42, self::ACTOR), true), 'a result');
        }
        $this->assertNoSecretIn(var_export($this->client('short')->listComments(42, self::ACTOR), true), 'a result');
        $this->assertNoSecretIn(implode("\n", $this->logged), 'the log');
        $this->assertCount(5, $this->logged);
    }

    // --- settings: only an https origin ------------------------------------

    public function testAPortOutsideOneTo65535IsRefused(): void
    {
        $this->assertNull(PubreadyCommentsSettings::normaliseBaseUrl('https://www.pubready.app:0'));
        $this->assertNull(PubreadyCommentsSettings::normaliseBaseUrl('https://www.pubready.app:65536'));
        $this->assertNull(PubreadyCommentsSettings::normaliseBaseUrl('https://www.pubready.app:99999'));
        $this->assertNull(PubreadyCommentsSettings::normaliseBaseUrl('https://www.pubready.app:123456'));
        $this->assertSame('https://www.pubready.app:65535', PubreadyCommentsSettings::normaliseBaseUrl('https://www.pubready.app:65535'));
        $this->assertSame('https://www.pubready.app:1', PubreadyCommentsSettings::normaliseBaseUrl('https://www.pubready.app:1'));
    }

    public function testOnlyHttpsOrLocalHttpOriginsAreAccepted(): void
    {
        $this->assertSame('http://[::1]:3000', PubreadyCommentsSettings::normaliseBaseUrl('http://[::1]:3000'));
        $this->assertSame('http://localhost', PubreadyCommentsSettings::normaliseBaseUrl('HTTP://LOCALHOST/'));
        $this->assertSame('https://[2001:db8::1]', PubreadyCommentsSettings::normaliseBaseUrl('https://[2001:db8::1]'));
        foreach ([
            'file:///etc/passwd', 'gopher://www.pubready.app', 'data:text/html,x', '//www.pubready.app', 'https:/www.pubready.app',
            'https://www.pubready.app\\@evil.example', 'https://evil.example#@www.pubready.app', 'https://www.pubready.app//',
            'https://www.pubready.app/..', "https://www.pubready.app\r\nX-Evil: 1", 'http://[::2]', 'http://127.0.0.2',
            'http://0.0.0.0', "https://www.pub\x00ready.app", 'https://www.pubready.app:', 'https://www.pub_ready.app',
        ] as $value) {
            $this->assertNull(PubreadyCommentsSettings::normaliseBaseUrl($value), var_export($value, true));
        }
    }

    public function testTheSavedSecretIsTheTrimmedInputAndAnInvalidOneNeverReplacesTheStoredOne(): void
    {
        $result = PubreadyCommentsSettings::resolveSave('https://www.pubready.app', 'j1', "\t" . self::SECRET . "\n", null);
        $this->assertSame(self::SECRET, $result['values']['pubreadyCommentsSecret']);

        $result = PubreadyCommentsSettings::resolveSave('https://www.pubready.app', 'j1', 'not-a-secret', self::SECRET);
        $this->assertNull($result['values']);
        $this->assertSame(['pubreadyCommentsSecret'], array_keys($result['errors']));
        $this->assertNoSecretIn(var_export($result['errors'], true), 'the errors');
    }

    public function testNonStringInputsAreTreatedAsBlank(): void
    {
        $this->assertSame(
            ['pubreadyBaseUrl' => '', 'pubreadyJournalId' => '', 'pubreadyCommentsSecret' => ''],
            PubreadyCommentsSettings::resolveSave(['x'], null, ['y'], self::SECRET)['values']
        );
    }

    // --- view: untrusted list answer -----------------------------------------

    public function testOnlyAnIso8601UtcTimeIsShown(): void
    {
        $at = function ($createdAt) {
            return PubreadyCommentsView::fromList(['comments' => [['id' => 'a', 'status' => 'open', 'createdAt' => $createdAt]]])['comments'][0]['createdAt'];
        };
        $this->assertSame('2026-12-21 09:30 UTC', $at('2026-12-21T09:30:59Z'));
        $this->assertSame('2026-12-21 09:30 UTC', $at('2026-12-21T09:30:00.5Z'));
        foreach (['2026-12-21T09:30:00+01:00', '2026-12-21', '<b>2026</b>', "2026-12-21T09:30:00Z\n", 1766300000, null] as $bad) {
            $this->assertSame('', $at($bad), var_export($bad, true));
        }
    }

    public function testMarkupInAnAnswerIsKeptAsTextForTheTemplateToEscape(): void
    {
        $view = PubreadyCommentsView::fromList(['openCount' => 1, 'comments' => [[
            'id' => 'a',
            'status' => 'open',
            'content' => '<script>alert(1)</script>',
            'authorName' => '<img src=x onerror=alert(1)>',
            'quotedText' => '"><svg onload=alert(1)>',
            'sectionId' => '{{ constructor }}',
            'replies' => [['content' => '<a href="javascript:alert(1)">x</a>', 'authorName' => '<i>']],
        ]]]);
        $c = $view['comments'][0];

        // fromList never builds HTML: the strings stay as they came.
        $this->assertSame('<script>alert(1)</script>', $c['content']);
        $this->assertSame('<img src=x onerror=alert(1)>', $c['authorName']);
        $this->assertSame('{{ constructor }}', $c['sectionId']);
        $this->assertSame('<a href="javascript:alert(1)">x</a>', $c['replies'][0]['content']);
    }

    public function testAnOpenCommentNeverShowsAResolution(): void
    {
        $view = PubreadyCommentsView::fromList(['comments' => [[
            'id' => 'a', 'status' => 'open', 'resolved' => ['byName' => 'X', 'at' => '2026-12-21T09:30:00Z', 'note' => 'n'],
        ]]]);
        $this->assertNull($view['comments'][0]['resolved']);
    }

    public function testTheEntryCountIsAlwaysANumber(): void
    {
        $html = PubreadyCommentsView::entryHtml('https://x', 'C ({$count})', 'C', 'Open', 'u', 12);
        $this->assertStringContainsString('label="C (12)"', $html);
        $this->assertStringContainsString('<a href="https://x">Open</a>', $html);
    }
}
