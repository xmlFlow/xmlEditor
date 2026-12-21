<?php

use APP\plugins\generic\xmlEditor\PubreadySettings;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyTransport.php';
require_once dirname(__FILE__) . '/../PubreadyActor.php';
require_once dirname(__FILE__) . '/../PubreadyResult.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsClient.php';
require_once dirname(__FILE__) . '/../PubreadySettings.php';

/** The three plugin settings that connect a journal to pubReady comments. */
class PubreadySettingsTest extends TestCase
{
    private const SECRET = 'B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ';

    public function testAcceptsAnHttpsOriginAndDropsATrailingSlash(): void
    {
        $this->assertSame('https://www.pubready.app', PubreadySettings::normaliseBaseUrl('https://www.pubready.app'));
        $this->assertSame('https://www.pubready.app', PubreadySettings::normaliseBaseUrl(' https://www.pubready.app/ '));
        $this->assertSame('https://pubready.example:8443', PubreadySettings::normaliseBaseUrl('https://pubready.example:8443'));
        $this->assertSame('https://pubready.example', PubreadySettings::normaliseBaseUrl('HTTPS://PubReady.Example'));
    }

    public function testRefusesAnythingButAnOrigin(): void
    {
        foreach ([
            'http://www.pubready.app',
            'https://www.pubready.app/api',
            'https://www.pubready.app?x=1',
            'https://www.pubready.app#x',
            'https://user:pw@www.pubready.app',
            'ftp://www.pubready.app',
            'javascript:alert(1)',
            'https://',
            'www.pubready.app',
            "https://www.pubready.app\n",
            'https://www.pubready.app/\\evil',
        ] as $bad) {
            $this->assertNull(PubreadySettings::normaliseBaseUrl($bad), $bad);
        }
    }

    public function testAllowsPlainHttpOnlyForThisMachine(): void
    {
        $this->assertSame('http://localhost:3000', PubreadySettings::normaliseBaseUrl('http://localhost:3000'));
        $this->assertSame('http://127.0.0.1:3000', PubreadySettings::normaliseBaseUrl('http://127.0.0.1:3000'));
        $this->assertNull(PubreadySettings::normaliseBaseUrl('http://localhost.evil.example'));
        $this->assertNull(PubreadySettings::normaliseBaseUrl('http://10.0.0.5'));
    }

    public function testValidJournalIds(): void
    {
        $this->assertTrue(PubreadySettings::isJournalId('jrnl-test_0001'));
        $this->assertTrue(PubreadySettings::isJournalId(str_repeat('a', 64)));
        $this->assertFalse(PubreadySettings::isJournalId(str_repeat('a', 65)));
        $this->assertFalse(PubreadySettings::isJournalId('a b'));
        $this->assertFalse(PubreadySettings::isJournalId(''));
    }

    public function testAllEmptyTurnsTheFeatureOffAndClearsTheSecret(): void
    {
        $r = PubreadySettings::validate('', '', '', true);

        $this->assertSame([], $r['errors']);
        $this->assertSame(['pubreadyBaseUrl' => '', 'pubreadyJournalId' => '', 'pubreadyCommentsSecret' => ''], $r['values']);
    }

    public function testABlankSecretKeepsTheStoredOne(): void
    {
        $r = PubreadySettings::validate('https://www.pubready.app/', 'j1', '', true);

        $this->assertSame([], $r['errors']);
        $this->assertSame(['pubreadyBaseUrl' => 'https://www.pubready.app', 'pubreadyJournalId' => 'j1'], $r['values'], 'no secret key = keep the stored one');
    }

    public function testANewSecretIsStored(): void
    {
        $r = PubreadySettings::validate('https://www.pubready.app', 'j1', ' ' . self::SECRET . ' ', false);

        $this->assertSame([], $r['errors']);
        $this->assertSame(self::SECRET, $r['values']['pubreadyCommentsSecret']);
    }

    public function testASecretIsRequiredWhenNoneIsStored(): void
    {
        $r = PubreadySettings::validate('https://www.pubready.app', 'j1', '', false);

        $this->assertSame(['pubreadyCommentsSecret' => 'plugins.generic.xmlEditor.settings.pubready.secret.invalid'], $r['errors']);
    }

    public function testAWrongSecretBaseUrlOrJournalIdIsAnError(): void
    {
        $r = PubreadySettings::validate('http://pubready.example', 'bad id', 'short', false);

        $this->assertSame([
            'pubreadyBaseUrl' => 'plugins.generic.xmlEditor.settings.pubready.baseUrl.invalid',
            'pubreadyJournalId' => 'plugins.generic.xmlEditor.settings.pubready.journalId.invalid',
            'pubreadyCommentsSecret' => 'plugins.generic.xmlEditor.settings.pubready.secret.invalid',
        ], $r['errors']);
    }

    public function testOnlyOneOfUrlAndJournalIdIsAnError(): void
    {
        $this->assertArrayHasKey('pubreadyJournalId', PubreadySettings::validate('https://www.pubready.app', '', self::SECRET, false)['errors']);
        $this->assertArrayHasKey('pubreadyBaseUrl', PubreadySettings::validate('', 'j1', self::SECRET, false)['errors']);
    }

    public function testIsConfiguredNeedsAllThreeValid(): void
    {
        $this->assertTrue(PubreadySettings::isConfigured('https://www.pubready.app', 'j1', self::SECRET));
        $this->assertFalse(PubreadySettings::isConfigured('https://www.pubready.app', 'j1', ''));
        $this->assertFalse(PubreadySettings::isConfigured('', 'j1', self::SECRET));
        $this->assertFalse(PubreadySettings::isConfigured('https://www.pubready.app', '', self::SECRET));
        $this->assertFalse(PubreadySettings::isConfigured(null, null, null));
    }
}
