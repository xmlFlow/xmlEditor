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

    public function testListSubmissionsEndpointExists(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            '/submissions',
            $handlerFile,
            'Submissions endpoint pattern should be defined'
        );

        $this->assertStringContainsString(
            'public function listSubmissions(',
            $handlerFile,
            'listSubmissions method should be defined'
        );
    }

    public function testListSubmissionsFiltersNonPublishedArticles(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            'PKPSubmission::STATUS_QUEUED',
            $handlerFile,
            'listSubmissions should filter by STATUS_QUEUED'
        );

        $this->assertStringContainsString(
            'PKPSubmission::STATUS_DECLINED',
            $handlerFile,
            'listSubmissions should filter by STATUS_DECLINED'
        );

        $this->assertStringContainsString(
            'PKPSubmission::STATUS_SCHEDULED',
            $handlerFile,
            'listSubmissions should filter by STATUS_SCHEDULED'
        );
    }

    public function testListSubmissionsHasRequiredHelperMethods(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            'private function getSubmissionAuthors(',
            $handlerFile,
            'getSubmissionAuthors helper method should be defined'
        );

        $this->assertStringContainsString(
            'private function getStatusLabel(',
            $handlerFile,
            'getStatusLabel helper method should be defined'
        );

        $this->assertStringContainsString(
            'private function getStageLabel(',
            $handlerFile,
            'getStageLabel helper method should be defined'
        );

        $this->assertStringContainsString(
            'private function getSubmissionWorkflowUrl(',
            $handlerFile,
            'getSubmissionWorkflowUrl helper method should be defined'
        );
    }

    public function testListSubmissionsRolesAssignment(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        // OJS 3.4 names the roles Role::ROLE_ID_*; the 3.3 globals are gone.
        $pattern = "/\\/submissions'.*?'roles'\\s*=>\\s*\\[(Role::)?ROLE_ID_MANAGER,\\s*(Role::)?ROLE_ID_SUB_EDITOR\\]/s";
        $this->assertMatchesRegularExpression(
            $pattern,
            $handlerFile,
            'Submissions endpoint should be restricted to ROLE_ID_MANAGER and ROLE_ID_SUB_EDITOR'
        );
    }

    public function testCreateMultipleGalleysIsImplemented(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            'public function createMultipleGalleys(',
            $handlerFile,
            'createMultipleGalleys method should be defined'
        );

        $this->assertStringNotContainsString(
            "'error' => 'Not implemented in this version',\n        ], 501);\n    }\n\n    public function createHtmlGalley",
            $handlerFile,
            'createMultipleGalleys must not be a 501 stub'
        );

        $this->assertStringContainsString(
            "\$formats = \$body['formats']",
            $handlerFile,
            'createMultipleGalleys should read the formats array from the request body'
        );
    }

    public function testCreateHtmlGalleyIsImplemented(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            'public function createHtmlGalley(',
            $handlerFile,
            'createHtmlGalley method should be defined'
        );

        $this->assertStringContainsString(
            "empty(\$body['htmlContent'])",
            $handlerFile,
            'createHtmlGalley should validate htmlContent in the request body'
        );

        $this->assertStringContainsString(
            "'text/html'",
            $handlerFile,
            'createHtmlGalley should set text/html mime type'
        );
    }

    public function testCreateSingleGalleyHelperExists(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            'private function createSingleGalley(',
            $handlerFile,
            'createSingleGalley helper should be defined and shared by all create*Galley methods'
        );

        $this->assertStringContainsString(
            'private function attachDependentImages(',
            $handlerFile,
            'attachDependentImages helper should be defined for image handling'
        );

        $this->assertStringContainsString(
            'private function resolvePublication(',
            $handlerFile,
            'resolvePublication helper should be defined for publication lookup/validation'
        );

        $this->assertStringContainsString(
            'private function nextGalleySequence(',
            $handlerFile,
            'nextGalleySequence helper should be defined for galley ordering'
        );
    }

    public function testGetGenreIdForMimeTypeHelperExists(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            'private function getGenreIdForMimeType(',
            $handlerFile,
            'getGenreIdForMimeType helper should be defined for galley genre lookup'
        );

        $this->assertStringContainsString(
            "'ARTICLE_TEXT', 'SUBMISSION', 'DOCUMENT'",
            $handlerFile,
            'getGenreIdForMimeType should look up the standard article-text genre keys'
        );
    }

    public function testGalleyEndpointsRegistered(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $expectedPatterns = [
            '/galleys/{submissionId}',
            '/htmlGalley/{submissionId}',
        ];

        foreach ($expectedPatterns as $pattern) {
            $this->assertStringContainsString(
                $pattern,
                $handlerFile,
                "Galley endpoint pattern $pattern should be registered"
            );
        }
    }

    public function testListJournalsExposesOjsSettingsUrl(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php'
        );

        $this->assertStringContainsString(
            "'ojsSettingsUrl'",
            $handlerFile,
            'listJournals payload should include ojsSettingsUrl for parity with the 3.3 API contract'
        );

        $this->assertStringContainsString(
            "'/management/settings/context'",
            $handlerFile,
            'ojsSettingsUrl should point to the management/settings/context route'
        );
    }
}
