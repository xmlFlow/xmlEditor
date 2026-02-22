<?php

namespace APP\plugins\generic\xmlEditor\tests\api;

use PHPUnit\Framework\TestCase;

class XmlEditorAPIHandlerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('ROLE_ID_MANAGER')) {
            define('ROLE_ID_MANAGER', 16);
        }
        if (!defined('ROLE_ID_SUB_EDITOR')) {
            define('ROLE_ID_SUB_EDITOR', 17);
        }
        if (!defined('ROLE_ID_ASSISTANT')) {
            define('ROLE_ID_ASSISTANT', 4097);
        }
        if (!defined('ROLE_ID_AUTHOR')) {
            define('ROLE_ID_AUTHOR', 65536);
        }
    }

    public function testHandlerPath(): void
    {
        $this->assertTrue(
            file_exists(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'),
            'API handler file should exist'
        );
    }

    public function testIndexReturnsHandler(): void
    {
        $this->assertTrue(
            file_exists(dirname(__FILE__) . '/../../api/v1/xmlEditor/index.php'),
            'API index file should exist'
        );
    }

    public function testEndpointDefinitionsStructure(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            "'GET' =>",
            $handlerFile,
            'GET endpoints should be defined'
        );

        $this->assertStringContainsString(
            "'PUT' =>",
            $handlerFile,
            'PUT endpoints should be defined'
        );

        $this->assertStringContainsString(
            "'POST' =>",
            $handlerFile,
            'POST endpoints should be defined'
        );

        $this->assertStringContainsString(
            "'DELETE' =>",
            $handlerFile,
            'DELETE endpoints should be defined'
        );
    }

    public function testRequiredMethodsExist(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $requiredMethods = [
            'getDocument',
            'saveDocument',
            'getMedia',
            'uploadMedia',
            'deleteMedia',
            'convertDocxToJats',
            'convertJatsToJats',
            'createGalley',
        ];

        foreach ($requiredMethods as $method) {
            $this->assertStringContainsString(
                "public function $method(",
                $handlerFile,
                "Method $method should be defined"
            );
        }
    }

    public function testAuthorizeMethodExists(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            'public function authorize(',
            $handlerFile,
            'authorize method should be defined'
        );
    }

    public function testHandlerPathConstant(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            "\$_handlerPath = 'xmlEditor'",
            $handlerFile,
            'Handler path should be set to xmlEditor'
        );
    }

    public function testRolesAssignment(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            'ROLE_ID_MANAGER',
            $handlerFile,
            'ROLE_ID_MANAGER should be used'
        );

        $this->assertStringContainsString(
            'ROLE_ID_SUB_EDITOR',
            $handlerFile,
            'ROLE_ID_SUB_EDITOR should be used'
        );

        $this->assertStringContainsString(
            'ROLE_ID_ASSISTANT',
            $handlerFile,
            'ROLE_ID_ASSISTANT should be used'
        );

        $this->assertStringContainsString(
            'ROLE_ID_AUTHOR',
            $handlerFile,
            'ROLE_ID_AUTHOR should be used'
        );
    }

    public function testEndpointPatterns(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $expectedPatterns = [
            '/document/{submissionFileId}',
            '/media/{submissionFileId}/{fileId}',
            '/convert/docx/{submissionFileId}',
            '/convert/jats/{submissionFileId}',
            '/galley/{submissionId}',
        ];

        foreach ($expectedPatterns as $pattern) {
            $this->assertStringContainsString(
                $pattern,
                $handlerFile,
                "Endpoint pattern $pattern should be defined"
            );
        }
    }

    public function testHelperMethodsExist(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $helperMethods = [
            'getImageGenreId',
            'getXmlGenreId',
            'attachImagesFromDocx',
            'copyDependentFiles',
        ];

        foreach ($helperMethods as $method) {
            $this->assertStringContainsString(
                "private function $method(",
                $handlerFile,
                "Helper method $method should be defined"
            );
        }
    }

    public function testExtendsAPIHandler(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            'class XmlEditorAPIHandler extends APIHandler',
            $handlerFile,
            'Class should extend APIHandler'
        );
    }

    public function testUsesNamespace(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            'namespace APP\plugins\generic\xmlEditor\api\v1\xmlEditor',
            $handlerFile,
            'Correct namespace should be defined'
        );

        $this->assertStringContainsString(
            'use PKP\handler\APIHandler',
            $handlerFile,
            'APIHandler should be imported via use statement'
        );
    }

    public function testContributorsEndpointExists(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            '/contributors/{submissionId}/{publicationId}',
            $handlerFile,
            'Contributors endpoint pattern should be defined'
        );

        $this->assertStringContainsString(
            'public function updateContributors(',
            $handlerFile,
            'updateContributors method should be defined'
        );
    }

    public function testPublicationMetadataEndpointExists(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            '/publication-metadata/{submissionId}/{publicationId}',
            $handlerFile,
            'Publication metadata endpoint pattern should be defined'
        );

        $this->assertStringContainsString(
            'public function updatePublicationMetadata(',
            $handlerFile,
            'updatePublicationMetadata method should be defined'
        );
    }

    public function testLocaleFilterServiceImport(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            'use APP\plugins\generic\xmlEditor\LocaleFilterService',
            $handlerFile,
            'LocaleFilterService should be imported in XmlEditorAPIHandler'
        );
    }
}
