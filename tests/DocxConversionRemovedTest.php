<?php

namespace APP\plugins\generic\xmlEditor\tests;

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
        $plugin = file_get_contents(self::ROOT . '/XmlEditorPlugin.php');
        $this->assertStringNotContainsString('convertWordToXml', $plugin);
        $this->assertStringNotContainsString('addConvertWordToXmlAction', $plugin);
    }

    public function testControllerHasNoConvertWordToXmlOperation(): void
    {
        $handler = file_get_contents(self::ROOT . '/controllers/XmlEditorHandler.php');
        $this->assertStringNotContainsString('convertWordToXml', $handler);
    }

    public function testApiHasNoDocxConversionRoute(): void
    {
        $api = file_get_contents(self::ROOT . '/api/v1/xmlEditor/XmlEditorAPIHandler.php');
        $this->assertStringNotContainsString('/convert/docx/', $api);
        $this->assertStringNotContainsString('convertDocxToJats', $api);
        $this->assertStringNotContainsString('attachImagesFromDocx', $api);
    }

    public function testNoCodeLoadsDocxToJats(): void
    {
        foreach ([
            '/XmlEditorPlugin.php',
            '/controllers/XmlEditorHandler.php',
            '/api/v1/xmlEditor/XmlEditorAPIHandler.php',
        ] as $file) {
            $source = file_get_contents(self::ROOT . $file);
            $this->assertStringNotContainsString('docxToJats', $source, $file);
            $this->assertStringNotContainsString('docx2jats', $source, $file);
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
