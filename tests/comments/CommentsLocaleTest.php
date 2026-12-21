<?php

use PHPUnit\Framework\TestCase;

/**
 * Every comments string used by the PHP, the templates and the JS exists in
 * English and German. OJS 3.6 reads every .po file in locale/<code>/, so the
 * feature keeps its strings in comments.po beside the plugin's locale.po.
 */
class CommentsLocaleTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const PREFIX = 'plugins.generic.xmlEditor.comments.';

    /** @return array<string, string> msgid => msgstr */
    private static function po(string $locale): array
    {
        $file = self::ROOT . "/locale/$locale/comments.po";
        self::assertFileExists($file);
        preg_match_all('/^msgid "(.*)"\nmsgstr "(.*)"$/m', file_get_contents($file), $m, PREG_SET_ORDER);
        $entries = [];
        foreach ($m as [, $id, $str]) {
            if ($id !== '') {
                $entries[$id] = $str;
            }
        }
        return $entries;
    }

    /** @return string[] */
    private static function usedKeys(): array
    {
        $sources = '';
        foreach (array_merge(glob(self::ROOT . '/comments/*.php'), glob(self::ROOT . '/templates/comments*.tpl'), [self::ROOT . '/js/pubreadyComments.js']) as $file) {
            $sources .= file_get_contents($file) . "\n";
        }
        preg_match_all('/' . preg_quote(self::PREFIX, '/') . '[A-Za-z0-9_.]*[A-Za-z0-9_]/', $sources, $m);
        $keys = array_unique($m[0]);
        // Built at run time from CommentsSettings field names.
        $keys = array_filter($keys, fn ($k) => !str_ends_with($k, 'settings.invalid'));
        foreach (['pubreadyBaseUrl', 'pubreadyJournalId', 'pubreadyCommentsSecret'] as $field) {
            $keys[] = self::PREFIX . 'settings.invalid.' . $field;
        }
        sort($keys);
        return array_values(array_unique($keys));
    }

    public function testEveryUsedKeyExistsInEnglishAndGerman(): void
    {
        $keys = self::usedKeys();
        $this->assertGreaterThan(20, count($keys));
        foreach (['en', 'de'] as $locale) {
            $po = self::po($locale);
            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $po, "$key missing in $locale");
                $this->assertNotSame('', $po[$key], "$key empty in $locale");
            }
        }
    }

    public function testBothLanguagesHaveTheSameKeys(): void
    {
        $this->assertSame(array_keys(self::po('en')), array_keys(self::po('de')));
    }

    public function testTheUnavailableTextIsTheContractText(): void
    {
        $this->assertSame('Comments are not available right now. Please try again later.', self::po('en')[self::PREFIX . 'unavailable']);
    }

    public function testParametersMatchAcrossLanguages(): void
    {
        $en = self::po('en');
        $de = self::po('de');
        foreach ($en as $key => $text) {
            preg_match_all('/\{\$[a-zA-Z]+\}/', $text, $a);
            preg_match_all('/\{\$[a-zA-Z]+\}/', $de[$key], $b);
            sort($a[0]);
            sort($b[0]);
            $this->assertSame($a[0], $b[0], $key);
        }
    }
}
