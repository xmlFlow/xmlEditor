<?php

use APP\plugins\generic\xmlEditor\comments\CommentsSettings;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../../comments/PubreadyCommentsClient.php';
require_once dirname(__FILE__) . '/../../comments/CommentsSettings.php';

/** Settings rules of contract §5: an https origin, a journal id, a 32-byte secret. */
class CommentsSettingsTest extends TestCase
{
    private const SECRET = 'ekEa8YrO33F-mknIW9BlaHcxAkspLTsogieqOo7tfJ4';

    public function testBaseUrlIsStoredAsABareHttpsOrigin(): void
    {
        $this->assertSame('https://www.pubready.app', CommentsSettings::normaliseBaseUrl('https://www.pubready.app'));
        $this->assertSame('https://www.pubready.app', CommentsSettings::normaliseBaseUrl(' https://www.pubready.app/ '));
        $this->assertSame('https://pubready.example:8443', CommentsSettings::normaliseBaseUrl('https://pubready.example:8443/'));
        $this->assertSame('https://www.pubready.app', CommentsSettings::normaliseBaseUrl('HTTPS://WWW.PubReady.app'));
    }

    public function testPlainHttpOnlyForLocalDevelopment(): void
    {
        $this->assertSame('http://localhost:3000', CommentsSettings::normaliseBaseUrl('http://localhost:3000'));
        $this->assertSame('http://127.0.0.1:3000', CommentsSettings::normaliseBaseUrl('http://127.0.0.1:3000/'));
        $this->assertNull(CommentsSettings::normaliseBaseUrl('http://www.pubready.app'));
    }

    public function testRefusesAnythingButAnOrigin(): void
    {
        foreach ([
            '', 'www.pubready.app', 'ftp://pubready.app', 'https://', 'https://pubready.app/api',
            'https://pubready.app?x=1', 'https://pubready.app#x', 'https://user:pw@pubready.app',
            'javascript:alert(1)', "https://pubready.app\n", 'https://pubready.app:99999', '//pubready.app',
        ] as $bad) {
            $this->assertNull(CommentsSettings::normaliseBaseUrl($bad), var_export($bad, true));
        }
    }

    public function testJournalIdRule(): void
    {
        $this->assertTrue(CommentsSettings::isJournalId('jrnl-test_0001'));
        $this->assertTrue(CommentsSettings::isJournalId(str_repeat('a', 64)));
        foreach (['', str_repeat('a', 65), 'a b', 'ä', 'a/b', "a\n"] as $bad) {
            $this->assertFalse(CommentsSettings::isJournalId($bad), var_export($bad, true));
        }
    }

    public function testConfiguredOnlyWhenAllThreeAreValid(): void
    {
        $this->assertTrue(CommentsSettings::isConfigured('https://p.example', 'j1', self::SECRET));
        $this->assertFalse(CommentsSettings::isConfigured('', '', ''));
        $this->assertFalse(CommentsSettings::isConfigured('https://p.example', 'j1', ''));
        $this->assertFalse(CommentsSettings::isConfigured('https://p.example', '', self::SECRET));
        $this->assertFalse(CommentsSettings::isConfigured('http://p.example', 'j1', self::SECRET));
        $this->assertFalse(CommentsSettings::isConfigured('https://p.example', 'j1', substr(self::SECRET, 1)));
        $this->assertFalse(CommentsSettings::isConfigured(null, null, null));
    }

    public function testValidateNamesEachBadFieldAndAllowsAllEmpty(): void
    {
        $this->assertSame([], CommentsSettings::validate('', '', '', false));
        $this->assertSame([], CommentsSettings::validate('https://p.example', 'j1', self::SECRET, false));
        // A blank secret keeps the stored one.
        $this->assertSame([], CommentsSettings::validate('https://p.example', 'j1', '', true));
        $this->assertSame(
            ['pubreadyBaseUrl', 'pubreadyJournalId', 'pubreadyCommentsSecret'],
            CommentsSettings::validate('http://p.example', 'a b', 'short', true)
        );
        $this->assertSame(['pubreadyCommentsSecret'], CommentsSettings::validate('https://p.example', 'j1', '', false), 'no secret stored, none given');
        $this->assertSame(['pubreadyJournalId'], CommentsSettings::validate('https://p.example', '', self::SECRET, false), 'partial set-up is refused');
    }
}
