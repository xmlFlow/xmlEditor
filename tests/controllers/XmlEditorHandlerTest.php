<?php

namespace APP\plugins\generic\xmlEditor\tests\controllers;

use PHPUnit\Framework\TestCase;

class XmlEditorHandlerTest extends TestCase
{
    /**
     * PHP fatals at class-link time when an override drops a parent parameter,
     * so every legacy page op fails if this signature drifts from PKPHandler.
     */
    public function testInitializeMatchesPkpHandlerSignature(): void
    {
        $handlerFile = file_get_contents(dirname(__FILE__) . '/../../controllers/XmlEditorHandler.php');

        $this->assertMatchesRegularExpression(
            '/public function initialize\(\$request, \$args = null\)/',
            $handlerFile,
            'initialize() must accept PKPHandler::initialize($request, $args = null)'
        );
        $this->assertStringContainsString('parent::initialize($request, $args);', $handlerFile);
    }

    /**
     * OJS 3.5 throws on HANDLER_CLASS; the LoadHandler hook must hand back an instance.
     */
    public function testPluginInjectsHandlerInstance(): void
    {
        $root = dirname(__FILE__) . '/../..';
        $pluginFile = file_get_contents($root . '/XmlEditorPlugin.php');
        $handlerFile = file_get_contents($root . '/controllers/XmlEditorHandler.php');

        $this->assertStringNotContainsString('HANDLER_CLASS', $pluginFile);
        $this->assertStringNotContainsString('XMLEDITOR_PLUGIN_NAME', $pluginFile . $handlerFile);
        $this->assertStringContainsString('new XmlEditorHandler($this)', $pluginFile);
        $this->assertStringContainsString('public function __construct(XmlEditorPlugin $plugin)', $handlerFile);
    }
}
