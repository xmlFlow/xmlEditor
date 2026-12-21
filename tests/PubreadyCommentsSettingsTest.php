<?php

use APP\plugins\generic\xmlEditor\PubreadyCommentsConfig;
use APP\plugins\generic\xmlEditor\PubreadyCommentsSettings;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyCommentsSigner.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsConfig.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsSettings.php';

class PubreadyCommentsSettingsTest extends TestCase
{
    private const SECRET = 'B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ';

    public function testBaseUrlIsAnHttpsOriginWithoutSlash(): void
    {
        $this->assertSame('https://www.pubready.app', PubreadyCommentsSettings::normalizeBaseUrl('https://www.pubready.app'));
        $this->assertSame('https://www.pubready.app', PubreadyCommentsSettings::normalizeBaseUrl(' https://www.pubready.app/ '));
        $this->assertSame('https://pubready.example:8443', PubreadyCommentsSettings::normalizeBaseUrl('https://pubready.example:8443'));
        $this->assertSame('http://localhost:3000', PubreadyCommentsSettings::normalizeBaseUrl('http://localhost:3000'));
        // The same local hosts as the 3.3, 3.4 and main lines.
        $this->assertSame('http://127.0.0.1:3000', PubreadyCommentsSettings::normalizeBaseUrl('http://127.0.0.1:3000'));
        $this->assertSame('http://[::1]:3000', PubreadyCommentsSettings::normalizeBaseUrl('http://[::1]:3000'));
        $this->assertNull(PubreadyCommentsSettings::normalizeBaseUrl('http://[::2]:3000'));
        $this->assertNull(PubreadyCommentsSettings::normalizeBaseUrl('http://127.0.0.2'));
    }

    public function testBaseUrlRefusals(): void
    {
        foreach ([
            '',
            'http://www.pubready.app',
            'ftp://www.pubready.app',
            'https://www.pubready.app/api',
            'https://www.pubready.app/?x=1',
            'https://www.pubready.app#x',
            'https://user:pw@www.pubready.app',
            'https://',
            'javascript:alert(1)',
            'www.pubready.app',
            'http://localhost.evil.example',
            "https://www.pubready.app\n",
        ] as $url) {
            $this->assertNull(PubreadyCommentsSettings::normalizeBaseUrl($url), $url);
        }
    }

    public function testJournalId(): void
    {
        $this->assertTrue(PubreadyCommentsSettings::validJournalId('jrnl-test_0001'));
        $this->assertTrue(PubreadyCommentsSettings::validJournalId(str_repeat('a', 64)));
        $this->assertFalse(PubreadyCommentsSettings::validJournalId(''));
        $this->assertFalse(PubreadyCommentsSettings::validJournalId(str_repeat('a', 65)));
        $this->assertFalse(PubreadyCommentsSettings::validJournalId('a b'));
        $this->assertFalse(PubreadyCommentsSettings::validJournalId("a\n"));
    }

    public function testConfigOnlyWhenAllThreeAreValid(): void
    {
        $config = PubreadyCommentsSettings::config('https://pubready.example', 'j1', self::SECRET);
        $this->assertInstanceOf(PubreadyCommentsConfig::class, $config);
        $this->assertSame('https://pubready.example', $config->baseUrl);
        $this->assertSame(32, strlen($config->keyBytes));

        $this->assertNull(PubreadyCommentsSettings::config(null, null, null));
        $this->assertNull(PubreadyCommentsSettings::config('https://pubready.example', 'j1', ''));
        $this->assertNull(PubreadyCommentsSettings::config('https://pubready.example', '', self::SECRET));
        $this->assertNull(PubreadyCommentsSettings::config('http://pubready.example', 'j1', self::SECRET));
        $this->assertNull(PubreadyCommentsSettings::config('https://pubready.example', 'j1', 'not-a-secret'));
    }

    public function testConfigNeverShowsTheKey(): void
    {
        $config = PubreadyCommentsSettings::config('https://pubready.example', 'j1', self::SECRET);
        $this->assertStringNotContainsString($config->keyBytes, print_r($config, true));
        $this->assertStringNotContainsString(self::SECRET, print_r($config, true));
    }

    public function testSaveRules(): void
    {
        // All empty: the feature is off.
        $this->assertSame([], PubreadyCommentsSettings::saveErrors('', '', '', false));
        // A blank secret keeps the stored one.
        $this->assertSame([], PubreadyCommentsSettings::saveErrors('https://pubready.example', 'j1', '', true));
        $this->assertSame(['pubreadyCommentsSecret'], PubreadyCommentsSettings::saveErrors('https://pubready.example', 'j1', '', false));
        $this->assertSame(['pubreadyCommentsSecret'], PubreadyCommentsSettings::saveErrors('https://pubready.example', 'j1', 'short', true));
        $this->assertSame(['pubreadyBaseUrl', 'pubreadyJournalId'], PubreadyCommentsSettings::saveErrors('http://x.example', 'a b', self::SECRET, false));
        $this->assertSame([], PubreadyCommentsSettings::saveErrors('https://pubready.example', 'j1', self::SECRET, false));
    }
}
