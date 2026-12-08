<?php

namespace APP\plugins\generic\xmlEditor\tests\api;

use PHPUnit\Framework\TestCase;

class XmlEditorControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function testControllerFileExists(): void
    {
        $this->assertTrue(
            file_exists(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php'),
            'API controller file should exist'
        );
    }

    public function testControllerExtendsBaseController(): void
    {
        $controllerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php'
        );

        $this->assertStringContainsString(
            'class XmlEditorController extends PKPBaseController',
            $controllerFile,
            'Class should extend PKPBaseController'
        );
    }

    public function testHandlerPathMethod(): void
    {
        $controllerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php'
        );

        $this->assertStringContainsString(
            'public function getHandlerPath()',
            $controllerFile,
            'getHandlerPath method should be defined'
        );

        $this->assertStringContainsString(
            "return 'xmlEditor'",
            $controllerFile,
            'Handler path should be xmlEditor'
        );
    }

    public function testGroupRoutesMethod(): void
    {
        $controllerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php'
        );

        $this->assertStringContainsString(
            'public function getGroupRoutes()',
            $controllerFile,
            'getGroupRoutes method should be defined'
        );
    }

    public function testRouteMiddlewareMethod(): void
    {
        $controllerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php'
        );

        $this->assertStringContainsString(
            'public function getRouteGroupMiddleware()',
            $controllerFile,
            'getRouteGroupMiddleware method should be defined'
        );
    }

    public function testRequiredMethodsExist(): void
    {
        $controllerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php'
        );

        $requiredMethods = [
            'getDocument',
            'saveDocument',
            'getMedia',
            'uploadMedia',
            'deleteMedia',
            'createGalley',
        ];

        foreach ($requiredMethods as $method) {
            $this->assertStringContainsString(
                "public function $method(",
                $controllerFile,
                "Method $method should be defined"
            );
        }
    }

    public function testRouteDefinitions(): void
    {
        $controllerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php'
        );

        $expectedRoutes = [
            "Route::get('document/{submissionFileId}'",
            "Route::put('document/{submissionFileId}'",
            "Route::get('media/{submissionFileId}/{fileId}'",
            "Route::post('media/{submissionFileId}'",
            "Route::delete('media/{submissionFileId}/{fileId}'",
            "Route::post('galley/{submissionId}'",
        ];

        foreach ($expectedRoutes as $route) {
            $this->assertStringContainsString(
                $route,
                $controllerFile,
                "Route $route should be defined"
            );
        }
    }

    public function testUsesNamespace(): void
    {
        $controllerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php'
        );

        $this->assertStringContainsString(
            'namespace APP\plugins\generic\xmlEditor\api\v1\xmlEditor',
            $controllerFile,
            'Correct namespace should be defined'
        );
    }

    public function testUsesIlluminateClasses(): void
    {
        $controllerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php'
        );

        $this->assertStringContainsString(
            'use Illuminate\Http\Request',
            $controllerFile,
            'Should use Illuminate Request'
        );

        $this->assertStringContainsString(
            'use Illuminate\Http\JsonResponse',
            $controllerFile,
            'Should use Illuminate JsonResponse'
        );

        $this->assertStringContainsString(
            'use Illuminate\Support\Facades\Route',
            $controllerFile,
            'Should use Illuminate Route facade'
        );
    }

    public function testRoleAuthorization(): void
    {
        $controllerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php'
        );

        $this->assertStringContainsString(
            'Role::ROLE_ID_MANAGER',
            $controllerFile,
            'Should use Role::ROLE_ID_MANAGER'
        );

        $this->assertStringContainsString(
            'Role::ROLE_ID_SUB_EDITOR',
            $controllerFile,
            'Should use Role::ROLE_ID_SUB_EDITOR'
        );
    }

    public function testDocumentConversionIsNotBundled(): void
    {
        $root = dirname(__FILE__) . '/../..';
        $controllerFile = file_get_contents($root . '/api/v1/xmlEditor/XmlEditorController.php');
        $handlerFile = file_get_contents($root . '/controllers/XmlEditorHandler.php');
        $pluginFile = file_get_contents($root . '/XmlEditorPlugin.php');

        foreach (['convert/docx', 'convert/jats', 'convertDocxToJats', 'convertJatsToJats', 'docx2jats', 'JatsConverter'] as $needle) {
            $this->assertStringNotContainsString($needle, $controllerFile, "Controller must not reference $needle");
        }
        foreach (['docxToJats', 'docx2jats', 'convertWordToXml'] as $needle) {
            $this->assertStringNotContainsString($needle, $handlerFile, "Handler must not reference $needle");
        }
        $this->assertStringNotContainsString('convertWordToXml', $pluginFile);

        $settingsSources = file_get_contents($root . '/SettingsForm.php')
            . file_get_contents($root . '/templates/settingsForm.tpl')
            . file_get_contents($root . '/locale/en_US/locale.po');
        foreach (['reorderReferences', 'splitReferences', 'processBrackets', 'settings.conversion'] as $needle) {
            $this->assertStringNotContainsString($needle, $settingsSources, "Settings must not expose $needle");
        }
        $this->assertDirectoryDoesNotExist($root . '/lib/docxToJats');
        $this->assertDirectoryDoesNotExist($root . '/lib/jatsConverter');
        $this->assertFileDoesNotExist($root . '/.gitmodules');
    }
}
