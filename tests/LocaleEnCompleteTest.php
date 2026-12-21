<?php

use PHPUnit\Framework\TestCase;

/**
 * OJS 3.4+ reads locale/en, not locale/en_US: a key only in en_US showed as
 * ##key## (the plugin list read ##plugins.generic.xmlEditor.displayName##).
 */
class LocaleEnCompleteTest extends TestCase
{
    private static function keys(string $locale): array
    {
        preg_match_all('/^msgid "([^"]+)"/m', (string) file_get_contents(__DIR__ . "/../locale/$locale/locale.po"), $m);
        return $m[1];
    }

    public function testEveryEnUsKeyIsInEn(): void
    {
        $this->assertSame([], array_values(array_diff(self::keys('en_US'), self::keys('en'))));
    }
}
