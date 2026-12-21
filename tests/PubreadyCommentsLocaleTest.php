<?php

use PHPUnit\Framework\TestCase;

/**
 * Every pubReady comments string the code and templates use exists in
 * English and German, and the German file has no key English lacks.
 */
class PubreadyCommentsLocaleTest extends TestCase
{
    private const SOURCES = [
        'XmlEditorPlugin.php',
        'PubreadyCommentsController.php',
        'PubreadySettings.php',
        'controllers/PubreadyCommentsHandler.php',
        'templates/pubreadyComments.tpl',
        'templates/settingsForm.tpl',
    ];

    /** @return array<string, string> */
    private static function keys(string $locale): array
    {
        $po = (string) file_get_contents(dirname(__DIR__) . "/locale/{$locale}/locale.po");
        preg_match_all('/^msgid "([^"]+)"\nmsgstr "((?:[^"\\\\]|\\\\.)*)"$/m', $po, $m);
        return array_combine($m[1], $m[2]);
    }

    /** @return list<string> */
    private static function usedKeys(): array
    {
        $used = [];
        foreach (self::SOURCES as $file) {
            $text = (string) file_get_contents(dirname(__DIR__) . '/' . $file);
            preg_match_all('/plugins\.generic\.xmlEditor\.(?:comments|settings\.pubready)[A-Za-z0-9_.]*[A-Za-z0-9_]/', $text, $m);
            $used = array_merge($used, $m[0]);
        }
        // Built from a value in code or template.
        foreach (['open', 'resolved', 'wont_fix'] as $status) {
            $used[] = 'plugins.generic.xmlEditor.comments.status.' . $status;
        }
        foreach (['reply', 'resolve', 'reopen'] as $action) {
            $used[] = 'plugins.generic.xmlEditor.comments.saved.' . $action;
        }
        $used = array_values(array_unique($used));
        // Prefixes that are only ever completed in code.
        return array_values(array_filter($used, fn (string $k) => !in_array($k, [
            'plugins.generic.xmlEditor.comments.status',
            'plugins.generic.xmlEditor.comments.saved',
        ], true)));
    }

    public function testEveryUsedKeyHasAnEnglishAndAGermanText(): void
    {
        $en = self::keys('en');
        $de = self::keys('de');
        foreach (self::usedKeys() as $key) {
            $this->assertNotSame('', $en[$key] ?? '', "en: {$key}");
            $this->assertNotSame('', $de[$key] ?? '', "de: {$key}");
        }
    }

    public function testGermanHasNoKeyEnglishLacks(): void
    {
        $this->assertSame([], array_diff(array_keys(self::keys('de')), array_keys(self::keys('en'))));
    }

    public function testTheUnavailableTextIsTheContractText(): void
    {
        $this->assertSame('Comments are not available right now. Please try again later.', self::keys('en')['plugins.generic.xmlEditor.comments.unavailable']);
    }
}
