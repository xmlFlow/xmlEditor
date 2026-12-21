<?php

use APP\plugins\generic\xmlEditor\PubreadyActor;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyActor.php';

/** The acting OJS user sent to pubReady (contract §2.3). */
class PubreadyActorTest extends TestCase
{
    public function testEncodesCompactJsonInKeyOrderAsBase64UrlWithoutPadding(): void
    {
        $actor = PubreadyActor::create(17, 'Jana Novak', 'author');

        $this->assertSame('eyJvanNVc2VySWQiOjE3LCJuYW1lIjoiSmFuYSBOb3ZhayIsInJvbGUiOiJhdXRob3IifQ', $actor->header());
        $this->assertSame('{"ojsUserId":17,"name":"Jana Novak","role":"author"}', base64_decode(strtr($actor->header(), '-_', '+/')));
    }

    public function testRefusesAnUnknownRole(): void
    {
        $this->assertNull(PubreadyActor::create(1, 'A', 'reviewer'));
        $this->assertNull(PubreadyActor::create(1, 'A', 'Author'));
    }

    public function testRefusesAnOutOfRangeUserId(): void
    {
        $this->assertNull(PubreadyActor::create(0, 'A', 'author'));
        $this->assertNull(PubreadyActor::create(2147483648, 'A', 'author'));
        $this->assertNotNull(PubreadyActor::create(2147483647, 'A', 'author'));
    }

    public function testRemovesControlCharactersAndTrims(): void
    {
        $this->assertSame("Anna O'Brien", PubreadyActor::create(1, "  Ann\x00a O'Brien\x7F ", 'editor')->name());
        // Line breaks and tabs separate words; they become a space.
        $this->assertSame("Anna O'Brien", PubreadyActor::create(1, "Anna\tO'Brien\n", 'editor')->name());
    }

    public function testCutsTheNameTo255CodePoints(): void
    {
        $actor = PubreadyActor::create(1, str_repeat('ü', 300), 'author');

        $this->assertSame(255, mb_strlen($actor->name(), 'UTF-8'));
    }

    public function testInvalidUtf8IsRepairedSoTheJsonEncodes(): void
    {
        $actor = PubreadyActor::create(1, "Jo\xC3", 'author');

        $this->assertNotNull($actor);
        $this->assertTrue(mb_check_encoding($actor->name(), 'UTF-8'));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/D', $actor->header());
    }

    public function testAnEmptyNameIsRefused(): void
    {
        $this->assertNull(PubreadyActor::create(1, " \x01 ", 'author'));
    }
}
