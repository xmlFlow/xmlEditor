<?php

use PHPUnit\Framework\TestCase;

/**
 * On OJS 3.4+ `count` is a RESERVED parameter of {translate}: it routes the
 * lookup to the plural form, which the plugin's .po files do not define, so
 * the page showed the raw key (##...openCount##). Counts go in under their own name.
 */
class TemplateTranslateCountTest extends TestCase
{
    public function testNoTemplatePassesCountToTranslate(): void
    {
        foreach (glob(__DIR__ . '/../templates/*.tpl') as $file) {
            $this->assertDoesNotMatchRegularExpression('/\{translate\b[^}]*\scount=/', (string) file_get_contents($file), basename($file));
        }
    }

    public function testTheOpenCountMessageTakesOpenCount(): void
    {
        foreach (glob(__DIR__ . '/../locale/*/locale.po') as $file) {
            $po = (string) file_get_contents($file);
            if (!preg_match('/msgid "plugins\\.generic\\.xmlEditor\\.[a-zA-Z]+\\.openCount"\nmsgstr "([^"]*)"/', $po, $m)) {
                continue;
            }
            $this->assertStringContainsString('{$openCount}', $m[1], $file);
        }
    }
}
