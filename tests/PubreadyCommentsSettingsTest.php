<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/PubreadyRequestSigner.inc.php';
require_once dirname(__FILE__) . '/../classes/PubreadyCommentsSettings.inc.php';

/**
 * The three pubReady settings (contract §5): base URL, journal id, secret.
 * The secret is never echoed back; a blank field keeps the stored one.
 */
class PubreadyCommentsSettingsTest extends TestCase
{
    /** TEST-ONLY secret from the shared vectors. */
    private const SECRET = 'B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ';
    private const OTHER_SECRET = 'ekEa8YrO33F-mknIW9BlaHcxAkspLTsogieqOo7tfJ4';

    public function testTheBaseUrlIsAnHttpsOrigin(): void
    {
        $this->assertSame('https://www.pubready.app', PubreadyCommentsSettings::normaliseBaseUrl('https://www.pubready.app'));
        $this->assertSame('https://www.pubready.app', PubreadyCommentsSettings::normaliseBaseUrl(' https://www.pubready.app/ '));
        $this->assertSame('https://pubready.example:8443', PubreadyCommentsSettings::normaliseBaseUrl('https://pubready.example:8443'));
        $this->assertSame('https://www.pubready.app', PubreadyCommentsSettings::normaliseBaseUrl('HTTPS://WWW.PUBREADY.APP'));
    }

    public function testPlainHttpOnlyForLocalhost(): void
    {
        $this->assertSame('http://localhost:3000', PubreadyCommentsSettings::normaliseBaseUrl('http://localhost:3000'));
        $this->assertSame('http://127.0.0.1:3000', PubreadyCommentsSettings::normaliseBaseUrl('http://127.0.0.1:3000/'));
        $this->assertNull(PubreadyCommentsSettings::normaliseBaseUrl('http://www.pubready.app'));
        $this->assertNull(PubreadyCommentsSettings::normaliseBaseUrl('http://localhost.evil.example'));
    }

    public function testAnythingButAnOriginIsRefused(): void
    {
        foreach ([
            '',
            'www.pubready.app',
            'ftp://www.pubready.app',
            'javascript:alert(1)',
            'https://www.pubready.app/api',
            'https://www.pubready.app/?x=1',
            'https://www.pubready.app/#x',
            'https://user:pass@www.pubready.app',
            'https://',
            "https://www.pub\nready.app",
            'https://www.pub ready.app',
            null,
            ['https://www.pubready.app'],
        ] as $value) {
            $this->assertNull(PubreadyCommentsSettings::normaliseBaseUrl($value), var_export($value, true));
        }
    }

    public function testTheJournalIdRule(): void
    {
        $this->assertTrue(PubreadyCommentsSettings::isValidJournalId('jrnl-test-0001'));
        $this->assertTrue(PubreadyCommentsSettings::isValidJournalId(str_repeat('a', 64)));
        $this->assertFalse(PubreadyCommentsSettings::isValidJournalId(str_repeat('a', 65)));
        $this->assertFalse(PubreadyCommentsSettings::isValidJournalId(''));
        $this->assertFalse(PubreadyCommentsSettings::isValidJournalId('a b'));
        $this->assertFalse(PubreadyCommentsSettings::isValidJournalId('a/b'));
        $this->assertFalse(PubreadyCommentsSettings::isValidJournalId(null));
    }

    public function testActiveOnlyWhenAllThreeAreValid(): void
    {
        $this->assertSame(
            ['baseUrl' => 'https://www.pubready.app', 'journalId' => 'j1', 'secret' => self::SECRET],
            PubreadyCommentsSettings::activeConfig('https://www.pubready.app', 'j1', self::SECRET)
        );
        $this->assertNull(PubreadyCommentsSettings::activeConfig('', '', ''));
        $this->assertNull(PubreadyCommentsSettings::activeConfig(null, null, null));
        $this->assertNull(PubreadyCommentsSettings::activeConfig('https://www.pubready.app', 'j1', ''));
        $this->assertNull(PubreadyCommentsSettings::activeConfig('https://www.pubready.app', '', self::SECRET));
        $this->assertNull(PubreadyCommentsSettings::activeConfig('http://www.pubready.app', 'j1', self::SECRET));
    }

    public function testSavingANewConfiguration(): void
    {
        $result = PubreadyCommentsSettings::resolveSave('https://www.pubready.app/', 'j1', self::SECRET, null);

        $this->assertSame([], $result['errors']);
        $this->assertSame(
            ['pubreadyBaseUrl' => 'https://www.pubready.app', 'pubreadyJournalId' => 'j1', 'pubreadyCommentsSecret' => self::SECRET],
            $result['values']
        );
    }

    public function testABlankSecretKeepsTheStoredOne(): void
    {
        $result = PubreadyCommentsSettings::resolveSave('https://www.pubready.app', 'j1', '', self::SECRET);
        $this->assertSame([], $result['errors']);
        $this->assertSame(self::SECRET, $result['values']['pubreadyCommentsSecret']);
    }

    public function testANewSecretReplacesTheStoredOne(): void
    {
        $result = PubreadyCommentsSettings::resolveSave('https://www.pubready.app', 'j1', ' ' . self::OTHER_SECRET . ' ', self::SECRET);
        $this->assertSame(self::OTHER_SECRET, $result['values']['pubreadyCommentsSecret']);
    }

    public function testClearingUrlAndJournalTurnsTheFeatureOffAndDropsTheSecret(): void
    {
        $result = PubreadyCommentsSettings::resolveSave('', '  ', '', self::SECRET);
        $this->assertSame([], $result['errors']);
        $this->assertSame(
            ['pubreadyBaseUrl' => '', 'pubreadyJournalId' => '', 'pubreadyCommentsSecret' => ''],
            $result['values']
        );
    }

    public function testEachBadFieldIsNamed(): void
    {
        $result = PubreadyCommentsSettings::resolveSave('http://www.pubready.app', 'a b', 'short', null);
        $this->assertSame([
            'pubreadyBaseUrl' => 'plugins.generic.xmlEditor.settings.pubready.baseUrlInvalid',
            'pubreadyJournalId' => 'plugins.generic.xmlEditor.settings.pubready.journalIdInvalid',
            'pubreadyCommentsSecret' => 'plugins.generic.xmlEditor.settings.pubready.secretInvalid',
        ], $result['errors']);
        $this->assertNull($result['values']);
    }

    public function testASecretIsRequiredWhenNoneIsStored(): void
    {
        $result = PubreadyCommentsSettings::resolveSave('https://www.pubready.app', 'j1', '', null);
        $this->assertSame(
            ['pubreadyCommentsSecret' => 'plugins.generic.xmlEditor.settings.pubready.secretInvalid'],
            $result['errors']
        );
    }
}
