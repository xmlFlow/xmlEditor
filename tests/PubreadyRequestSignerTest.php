<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/PubreadyRequestSigner.inc.php';

/**
 * Request signing for the pubReady comments API (contract v1, section 2).
 * Every shared test vector must be reproduced byte for byte. The vectors are
 * a copy of pubReady's src/__tests__/fixtures/ojs-plugin-comments/hmac-vectors.json;
 * their keys are TEST-ONLY.
 */
class PubreadyRequestSignerTest extends TestCase
{
    /** @return array<string, array{0: array}> */
    public static function vectors(): array
    {
        $data = json_decode(file_get_contents(dirname(__FILE__) . '/fixtures/pubready-comments-hmac-vectors.json'), true);
        $out = [];
        foreach ($data['vectors'] as $vector) {
            $out[$vector['name']] = [$vector];
        }
        return $out;
    }

    public function testTheFixtureHoldsTheSixContractVectors(): void
    {
        $this->assertCount(6, self::vectors());
    }

    /** @dataProvider vectors */
    public function testRebuildsEveryPartOfTheVector(array $v): void
    {
        $actor = PubreadyRequestSigner::actorHeader($v['actor']['ojsUserId'], $v['actor']['name'], $v['actor']['role']);
        $this->assertSame($v['actorHeader'], $actor);

        $bodySha = PubreadyRequestSigner::bodySha256($v['body']);
        $this->assertSame($v['bodySha256'], $bodySha);

        $canonical = PubreadyRequestSigner::canonical($v['method'], $v['path'], $v['timestamp'], $v['nonce'], $actor, $bodySha);
        $this->assertSame($v['canonical'], $canonical);

        $key = PubreadyRequestSigner::decodeSecret($v['secret']);
        $this->assertNotNull($key);
        $this->assertSame(32, strlen($key));
        $this->assertSame($v['signature'], PubreadyRequestSigner::sign($key, $canonical));
    }

    /** @dataProvider vectors */
    public function testHeadersCarryTheVectorSignature(array $v): void
    {
        $key = PubreadyRequestSigner::decodeSecret($v['secret']);
        $headers = PubreadyRequestSigner::headers(
            $v['journalId'],
            $key,
            $v['method'],
            $v['path'],
            $v['timestamp'],
            $v['nonce'],
            $v['actorHeader'],
            $v['body']
        );

        $this->assertSame([
            'X-Pubready-Journal' => $v['journalId'],
            'X-Pubready-Timestamp' => $v['timestamp'],
            'X-Pubready-Nonce' => $v['nonce'],
            'X-Pubready-Actor' => $v['actorHeader'],
            'X-Pubready-Signature' => $v['signature'],
        ], $headers);
    }

    /** @dataProvider vectors */
    public function testOneChangedByteChangesTheSignature(array $v): void
    {
        $key = PubreadyRequestSigner::decodeSecret($v['secret']);
        $sign = function ($path, $actor, $body) use ($v, $key) {
            return PubreadyRequestSigner::sign($key, PubreadyRequestSigner::canonical(
                $v['method'],
                $path,
                $v['timestamp'],
                $v['nonce'],
                $actor,
                PubreadyRequestSigner::bodySha256($body)
            ));
        };

        $this->assertSame($v['signature'], $sign($v['path'], $v['actorHeader'], $v['body']));
        $this->assertNotSame($v['signature'], $sign($v['path'], $v['actorHeader'], $v['body'] . ' '));
        $this->assertNotSame($v['signature'], $sign(rtrim($v['path'], '/'), $v['actorHeader'], $v['body']));
        $this->assertNotSame($v['signature'], $sign($v['path'], $v['actorHeader'] . 'A', $v['body']));
    }

    public function testTheEmptyBodyHash(): void
    {
        $this->assertSame('e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855', PubreadyRequestSigner::bodySha256(''));
    }

    public function testTheSecretMustDecodeToExactly32Bytes(): void
    {
        $valid = 'B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ';
        $this->assertSame(32, strlen((string) PubreadyRequestSigner::decodeSecret($valid)));

        $this->assertNull(PubreadyRequestSigner::decodeSecret(''));
        $this->assertNull(PubreadyRequestSigner::decodeSecret(null));
        $this->assertNull(PubreadyRequestSigner::decodeSecret(substr($valid, 0, 42)));
        $this->assertNull(PubreadyRequestSigner::decodeSecret($valid . 'A'));
        // Padding and the standard alphabet are not base64url.
        $this->assertNull(PubreadyRequestSigner::decodeSecret($valid . '='));
        $this->assertNull(PubreadyRequestSigner::decodeSecret(strtr($valid, '_', '/')));
        $this->assertNull(PubreadyRequestSigner::decodeSecret(' ' . $valid));
    }

    public function testTheNonceIs32LowercaseHexChars(): void
    {
        $a = PubreadyRequestSigner::newNonce();
        $b = PubreadyRequestSigner::newNonce();
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $a);
        $this->assertNotSame($a, $b);
    }
}
