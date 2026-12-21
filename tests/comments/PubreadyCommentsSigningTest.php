<?php

use APP\plugins\generic\xmlEditor\comments\PubreadyCommentsClient;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../../comments/PubreadyCommentsClient.php';

/**
 * The signing rules are the contract with pubReady
 * (docs/ojs-author-comments-contract.md §2). The vectors were computed with
 * node:crypto, PHP hash_hmac and Python hmac; this side must reproduce every
 * one byte for byte or pubReady answers 404 to every request.
 */
class PubreadyCommentsSigningTest extends TestCase
{
    /** @return array<string, array{0: array}> */
    public static function vectors(): array
    {
        $file = dirname(__FILE__) . '/../fixtures/ojs-plugin-comments/hmac-vectors.json';
        $data = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $cases = [];
        foreach ($data['vectors'] as $vector) {
            $cases[$vector['name']] = [$vector];
        }
        return $cases;
    }

    public function testTheFixtureHoldsTheSixContractVectors(): void
    {
        $this->assertCount(6, self::vectors());
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testRebuildsTheActorHeader(array $v): void
    {
        $this->assertSame($v['actorHeader'], PubreadyCommentsClient::actorHeader($v['actor']));
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testRebuildsTheBodyHash(array $v): void
    {
        $this->assertSame($v['bodySha256'], PubreadyCommentsClient::bodySha256($v['body']));
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testRebuildsTheCanonicalString(array $v): void
    {
        $canonical = PubreadyCommentsClient::canonical(
            $v['method'],
            $v['path'],
            $v['timestamp'],
            $v['nonce'],
            PubreadyCommentsClient::actorHeader($v['actor']),
            $v['body']
        );
        $this->assertSame($v['canonical'], $canonical);
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testRebuildsTheSignature(array $v): void
    {
        $key = PubreadyCommentsClient::decodeSecret($v['secret']);
        $this->assertNotNull($key);
        $this->assertSame($v['signature'], PubreadyCommentsClient::sign($key, $v['canonical']));
    }

    /** @dataProvider vectors */
    #[\PHPUnit\Framework\Attributes\DataProvider('vectors')]
    public function testOneChangedByteGivesAnotherSignature(array $v): void
    {
        $key = PubreadyCommentsClient::decodeSecret($v['secret']);
        $actor = PubreadyCommentsClient::actorHeader($v['actor']);
        $variants = [
            'body' => PubreadyCommentsClient::canonical($v['method'], $v['path'], $v['timestamp'], $v['nonce'], $actor, $v['body'] . ' '),
            'path' => PubreadyCommentsClient::canonical($v['method'], rtrim($v['path'], '/'), $v['timestamp'], $v['nonce'], $actor, $v['body']),
            'actor' => PubreadyCommentsClient::canonical($v['method'], $v['path'], $v['timestamp'], $v['nonce'], $actor . 'A', $v['body']),
        ];
        foreach ($variants as $what => $canonical) {
            $this->assertNotSame($v['signature'], PubreadyCommentsClient::sign($key, $canonical), "a changed $what must not verify");
        }
    }

    public function testEmptyBodyHashIsTheContractConstant(): void
    {
        $this->assertSame('e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855', PubreadyCommentsClient::bodySha256(''));
    }

    public function testDecodeSecretAcceptsOnlyThirtyTwoBytesOfUnpaddedBase64Url(): void
    {
        $valid = rtrim(strtr(base64_encode(str_repeat("\xfb", 32)), '+/', '-_'), '=');
        $this->assertSame(43, strlen($valid));
        $this->assertSame(str_repeat("\xfb", 32), PubreadyCommentsClient::decodeSecret($valid));

        foreach ([
            '',
            $valid . '=',                                   // padding is not part of the format
            substr($valid, 0, 42),                          // too short
            $valid . 'A',                                   // too long
            $valid . "\n",                                  // trailing newline
            strtr($valid, '-_', '+/'),                      // standard base64 alphabet
            str_repeat('*', 43),                            // not base64 at all
            rtrim(strtr(base64_encode(str_repeat('a', 31)), '+/', '-_'), '='), // 31 bytes
        ] as $bad) {
            $this->assertNull(PubreadyCommentsClient::decodeSecret($bad), "secret '$bad' must be refused");
        }
    }

    public function testEncodesJsonBodiesWithoutEscapingUnicodeOrSlashes(): void
    {
        $this->assertSame(
            '{"content":"Danke für den Hinweis – die Größe ist jetzt 5 µm. a/b"}',
            PubreadyCommentsClient::encodeBody(['content' => 'Danke für den Hinweis – die Größe ist jetzt 5 µm. a/b'])
        );
        // An empty body object must stay an object, never "[]".
        $this->assertSame('{}', PubreadyCommentsClient::encodeBody([]));
    }
}
