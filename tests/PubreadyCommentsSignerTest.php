<?php

use APP\plugins\generic\xmlEditor\PubreadyCommentsSigner;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyCommentsSigner.php';

/**
 * The signing must match pubReady byte for byte. The vectors are a copy of
 * pubReady's src/__tests__/fixtures/ojs-plugin-comments/hmac-vectors.json
 * (computed with node:crypto, re-checked with PHP and Python).
 */
class PubreadyCommentsSignerTest extends TestCase
{
    /** @return array<string, array{0: array}> */
    public static function vectors(): array
    {
        $data = json_decode(
            file_get_contents(dirname(__FILE__) . '/fixtures/pubready-comments/hmac-vectors.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $out = [];
        foreach ($data['vectors'] as $vector) {
            $out[$vector['name']] = [$vector];
        }
        return $out;
    }

    public function testThereAreSixVectors(): void
    {
        $this->assertCount(6, self::vectors());
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testActorHeaderMatches(array $v): void
    {
        $this->assertSame($v['actorHeader'], PubreadyCommentsSigner::actorHeader($v['actor']['ojsUserId'], $v['actor']['name'], $v['actor']['role']));
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testBodyHashMatches(array $v): void
    {
        $this->assertSame($v['bodySha256'], PubreadyCommentsSigner::bodySha256($v['body']));
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testCanonicalMatches(array $v): void
    {
        $this->assertSame(
            $v['canonical'],
            PubreadyCommentsSigner::canonical($v['method'], $v['path'], $v['timestamp'], $v['nonce'], $v['actorHeader'], $v['body'])
        );
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testSignatureMatches(array $v): void
    {
        $key = PubreadyCommentsSigner::decodeSecret($v['secret']);
        $this->assertNotNull($key);
        $this->assertSame($v['signature'], PubreadyCommentsSigner::sign($key, $v['canonical']));
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testHeadersCarryEveryValue(array $v): void
    {
        $headers = PubreadyCommentsSigner::headers(
            PubreadyCommentsSigner::decodeSecret($v['secret']),
            $v['journalId'],
            $v['method'],
            $v['path'],
            $v['timestamp'],
            $v['nonce'],
            $v['actor'],
            $v['body']
        );
        $this->assertSame($v['journalId'], $headers['X-Pubready-Journal']);
        $this->assertSame($v['timestamp'], $headers['X-Pubready-Timestamp']);
        $this->assertSame($v['nonce'], $headers['X-Pubready-Nonce']);
        $this->assertSame($v['actorHeader'], $headers['X-Pubready-Actor']);
        $this->assertSame($v['signature'], $headers['X-Pubready-Signature']);
        $this->assertSame('application/json', $headers['Accept']);
        if ($v['method'] === 'POST') {
            $this->assertSame('application/json', $headers['Content-Type']);
        } else {
            $this->assertArrayNotHasKey('Content-Type', $headers);
        }
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testOneChangedByteChangesTheSignature(array $v): void
    {
        $key = PubreadyCommentsSigner::decodeSecret($v['secret']);
        $sig = fn (string $path, string $actor, string $body) => PubreadyCommentsSigner::sign(
            $key,
            PubreadyCommentsSigner::canonical($v['method'], $path, $v['timestamp'], $v['nonce'], $actor, $body)
        );
        $this->assertSame($v['signature'], $sig($v['path'], $v['actorHeader'], $v['body']));
        $this->assertNotSame($v['signature'], $sig($v['path'] . 'x', $v['actorHeader'], $v['body']));
        $this->assertNotSame($v['signature'], $sig($v['path'], $v['actorHeader'] . 'A', $v['body']));
        $this->assertNotSame($v['signature'], $sig($v['path'], $v['actorHeader'], $v['body'] . ' '));
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testCanonicalIsSixLfSeparatedLinesWithoutTrailingNewline(array $v): void
    {
        $canonical = PubreadyCommentsSigner::canonical($v['method'], $v['path'], $v['timestamp'], $v['nonce'], $v['actorHeader'], $v['body']);
        $this->assertSame(bin2hex($v['canonical']), bin2hex($canonical), 'exact bytes');
        $this->assertSame(5, substr_count($canonical, "\n"));
        $this->assertStringNotContainsString("\r", $canonical);
        $this->assertStringEndsNotWith("\n", $canonical);
        $this->assertSame(
            [$v['method'], $v['path'], $v['timestamp'], $v['nonce'], $v['actorHeader'], $v['bodySha256']],
            explode("\n", $canonical)
        );
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testMethodIsUppercasedInTheCanonicalAndTheHeaders(array $v): void
    {
        $lower = strtolower($v['method']);
        $this->assertSame($v['canonical'], PubreadyCommentsSigner::canonical($lower, $v['path'], $v['timestamp'], $v['nonce'], $v['actorHeader'], $v['body']));
        $headers = PubreadyCommentsSigner::headers(PubreadyCommentsSigner::decodeSecret($v['secret']), $v['journalId'], $lower, $v['path'], $v['timestamp'], $v['nonce'], $v['actor'], $v['body']);
        $this->assertSame($v['signature'], $headers['X-Pubready-Signature']);
        $this->assertSame($v['method'] === 'POST', isset($headers['Content-Type']));
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testTheKeyIsTheDecodedBytesNeverTheSecretText(array $v): void
    {
        $this->assertNotSame($v['signature'], PubreadyCommentsSigner::sign($v['secret'], $v['canonical']));
        $this->assertSame(32, strlen(PubreadyCommentsSigner::decodeSecret($v['secret'])));
    }

    /** §2.4: the journal id is not signed; the key is per journal. */
    public function testTheJournalIdIsNotPartOfTheSignature(): void
    {
        $v = self::vectors()['GET list, author, empty body'][0];
        $key = PubreadyCommentsSigner::decodeSecret($v['secret']);
        $a = PubreadyCommentsSigner::headers($key, 'journal-a', 'GET', $v['path'], $v['timestamp'], $v['nonce'], $v['actor'], '');
        $b = PubreadyCommentsSigner::headers($key, 'journal-b', 'GET', $v['path'], $v['timestamp'], $v['nonce'], $v['actor'], '');
        $this->assertSame($a['X-Pubready-Signature'], $b['X-Pubready-Signature']);
        $this->assertSame('journal-b', $b['X-Pubready-Journal']);
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testActorHeaderIsUnpaddedBase64UrlOfTheCompactJson(array $v): void
    {
        $header = PubreadyCommentsSigner::actorHeader($v['actor']['ojsUserId'], $v['actor']['name'], $v['actor']['role']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/D', $header);
        $json = base64_decode(strtr($header, '-_', '+/'), true);
        $this->assertSame(['ojsUserId', 'name', 'role'], array_keys(json_decode($json, true)));
        $this->assertStringNotContainsString('": ', $json, 'compact');
        $this->assertStringNotContainsString(', "', $json, 'compact');
        $this->assertStringNotContainsString('\\u', $json, 'non-ASCII stays raw UTF-8');
        $this->assertStringNotContainsString('\\/', $json);
    }

    public function testNoHeaderValueCarriesTheSecretOrTheKey(): void
    {
        foreach (self::vectors() as [$v]) {
            $key = PubreadyCommentsSigner::decodeSecret($v['secret']);
            $headers = PubreadyCommentsSigner::headers($key, $v['journalId'], $v['method'], $v['path'], $v['timestamp'], $v['nonce'], $v['actor'], $v['body']);
            $all = implode("\n", array_keys($headers)) . "\n" . implode("\n", $headers);
            foreach ([$v['secret'], $key, bin2hex($key), base64_encode($key)] as $secretForm) {
                $this->assertStringNotContainsString($secretForm, $all);
            }
        }
    }

    /**
     * With zend.exception_ignore_args off (php.ini-development), a stack
     * trace lists every argument. The key bytes must show as
     * SensitiveParameterValue there, as they already do in the Config.
     */
    public function testEveryKeyBytesParameterIsMarkedSensitive(): void
    {
        foreach ((new ReflectionClass(PubreadyCommentsSigner::class))->getMethods() as $method) {
            foreach ($method->getParameters() as $param) {
                if ($param->getName() === 'keyBytes') {
                    $this->assertNotEmpty($param->getAttributes(\SensitiveParameter::class), $method->getName() . '($keyBytes) must be #[\SensitiveParameter]');
                }
            }
        }
    }

    public function testAnExceptionTraceFromSigningNeverHoldsTheKey(): void
    {
        if (PHP_VERSION_ID < 80200) {
            $this->markTestSkipped('#[\\SensitiveParameter] takes effect from PHP 8.2.');
        }
        $v = self::vectors()['GET list, author, empty body'][0];
        $key = PubreadyCommentsSigner::decodeSecret($v['secret']);
        $previous = ini_set('zend.exception_ignore_args', '0');
        try {
            PubreadyCommentsSigner::headers($key, 'j1', 'GET', $v['path'], $v['timestamp'], $v['nonce'], ['ojsUserId' => 1, 'name' => "\xff", 'role' => 'author'], '');
            $this->fail('invalid UTF-8 in the actor must throw');
        } catch (\JsonException $e) {
            $this->assertStringNotContainsString($key, print_r($e->getTrace(), true));
            $this->assertStringNotContainsString($key, $e->getTraceAsString());
            $this->assertStringNotContainsString($key, (string) $e);
        } finally {
            ini_set('zend.exception_ignore_args', (string) $previous);
        }
    }

    public function testEmptyBodyHashIsTheSha256OfNothing(): void
    {
        $this->assertSame('e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855', PubreadyCommentsSigner::bodySha256(''));
    }

    public function testSecretMustDecodeToExactly32Bytes(): void
    {
        $this->assertSame(32, strlen(PubreadyCommentsSigner::decodeSecret(rtrim(strtr(base64_encode(str_repeat("\x01", 32)), '+/', '-_'), '='))));
        $this->assertNull(PubreadyCommentsSigner::decodeSecret(''));
        $this->assertNull(PubreadyCommentsSigner::decodeSecret('short'));
        $this->assertNull(PubreadyCommentsSigner::decodeSecret(rtrim(strtr(base64_encode(str_repeat("\x01", 31)), '+/', '-_'), '=')));
        $this->assertNull(PubreadyCommentsSigner::decodeSecret(rtrim(strtr(base64_encode(str_repeat("\x01", 33)), '+/', '-_'), '=')));
        // Standard base64 alphabet or padding is not the shown form.
        $this->assertNull(PubreadyCommentsSigner::decodeSecret(base64_encode(str_repeat("\xfb", 32))));
        $this->assertNull(PubreadyCommentsSigner::decodeSecret('B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ='));
        $this->assertNull(PubreadyCommentsSigner::decodeSecret(' B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ'));
    }

    public function testNonceIs32LowercaseHexChars(): void
    {
        $a = PubreadyCommentsSigner::nonce();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $a);
        $this->assertNotSame($a, PubreadyCommentsSigner::nonce());
    }
}
