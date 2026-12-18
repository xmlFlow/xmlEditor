<?php

use PHPUnit\Framework\TestCase;

/**
 * Word to JATS conversion was dropped: no UI action, controller op, API
 * route or docxToJats submodule may remain, or a request would fatal on the
 * missing library.
 */
class DocxConversionRemovedTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';

    public function testPluginAddsNoConvertWordToXmlAction(): void
    {
        $plugin = file_get_contents(self::ROOT . '/XmlEditorPlugin.inc.php');
        $this->assertStringNotContainsString('convertWordToXml', $plugin);
        $this->assertStringNotContainsString('addConvertWordToXmlAction', $plugin);
    }

    public function testControllerHasNoConvertWordToXmlOperation(): void
    {
        $handler = file_get_contents(self::ROOT . '/controllers/XmlEditorHandler.inc.php');
        $this->assertStringNotContainsString('convertWordToXml', $handler);
    }

    public function testApiHasNoDocxConversionRoute(): void
    {
        $api = file_get_contents(self::ROOT . '/api/v1/xmlEditor/XmlEditorAPIHandler.inc.php');
        $this->assertStringNotContainsString('/convert/docx/', $api);
        $this->assertStringNotContainsString('convertDocxToJats', $api);
        $this->assertStringNotContainsString('attachImagesFromDocx', $api);
    }

    public function testNoCodeLoadsDocxToJats(): void
    {
        foreach ([
            '/XmlEditorPlugin.inc.php',
            '/controllers/XmlEditorHandler.inc.php',
            '/api/v1/xmlEditor/XmlEditorAPIHandler.inc.php',
        ] as $file) {
            $this->assertStringNotContainsString('docxToJats', file_get_contents(self::ROOT . $file), $file);
        }
    }

    public function testDocxToJatsSubmoduleIsGone(): void
    {
        $gitmodules = self::ROOT . '/.gitmodules';
        $this->assertFalse(
            file_exists($gitmodules) && strpos(file_get_contents($gitmodules), 'docxToJats') !== false
        );
    }

    public function testConvertWordToXmlLocaleKeyIsGone(): void
    {
        $po = file_get_contents(self::ROOT . '/locale/en_US/locale.po');
        $this->assertStringNotContainsString('links.convertWordToXml', $po);
    }
}
