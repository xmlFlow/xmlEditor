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
