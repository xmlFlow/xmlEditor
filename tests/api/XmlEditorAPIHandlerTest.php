<?php

use PHPUnit\Framework\TestCase;

class XmlEditorAPIHandlerTest extends TestCase
{
    private $handler;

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
            file_exists(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'),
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
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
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
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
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
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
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
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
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
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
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
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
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
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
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
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
        );

        $this->assertStringContainsString(
            'class XmlEditorAPIHandler extends APIHandler',
            $handlerFile,
            'Class should extend APIHandler'
        );
    }

    public function testImports(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
        );

        $this->assertStringContainsString(
            "import('lib.pkp.classes.handler.APIHandler')",
            $handlerFile,
            'APIHandler should be imported'
        );
    }

    public function testPublicationMetadataEndpointExists(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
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
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
        );

        $this->assertStringContainsString(
            "import('plugins.generic.xmlEditor.classes.LocaleFilterService')",
            $handlerFile,
            'LocaleFilterService should be imported in updatePublicationMetadata'
        );
    }

    public function testListSubmissionsEndpointExists(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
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
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
        );

        $this->assertStringContainsString(
            "STATUS_QUEUED, STATUS_DECLINED, STATUS_SCHEDULED",
            $handlerFile,
            'listSubmissions should filter by non-published statuses only'
        );

        $this->assertStringNotContainsString(
            "STATUS_PUBLISHED]",
            $this->getListSubmissionsMethod($handlerFile),
            'listSubmissions should NOT include STATUS_PUBLISHED in the status filter'
        );
    }

    public function testListSubmissionsHasRequiredHelperMethods(): void
    {
        $handlerFile = file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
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
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
        );

        $pattern = "/\\/submissions'.*?'roles'\\s*=>\\s*\\[ROLE_ID_MANAGER,\\s*ROLE_ID_SUB_EDITOR\\]/s";
        $this->assertMatchesRegularExpression(
            $pattern,
            $handlerFile,
            'Submissions endpoint should be restricted to ROLE_ID_MANAGER and ROLE_ID_SUB_EDITOR'
        );
    }

    public function testAddNoteEndpointExists(): void
    {
        $handlerFile = $this->getHandlerFile();

        $this->assertStringContainsString(
            '/note/{submissionFileId}',
            $handlerFile,
            'Note endpoint pattern should be defined'
        );

        $this->assertStringContainsString(
            'public function addNote(',
            $handlerFile,
            'addNote method should be defined'
        );
    }

    public function testAddNoteScopesSubmissionToContext(): void
    {
        $body = $this->getMethodBody('addNote');

        $this->assertNotEmpty($body, 'addNote method body should be extractable');

        $this->assertStringContainsString(
            'authorizeSubmissionAccess(',
            $body,
            'addNote must delegate to the shared authorization guard so a submission '
                . 'from another journal cannot be targeted by its submissionFileId'
        );
    }

    public function testAuthorizationGuardHelperExists(): void
    {
        $handlerFile = $this->getHandlerFile();

        $this->assertStringContainsString(
            'private function authorizeSubmissionAccess(',
            $handlerFile,
            'Shared authorization guard helper should be defined'
        );

        $guard = $this->getMethodBody('authorizeSubmissionAccess');

        $this->assertStringContainsString(
            "getData('contextId')",
            $guard,
            'Guard must compare the submission contextId against the request context'
        );

        $this->assertStringContainsString(
            'StageAssignmentDAO',
            $guard,
            'Guard must check stage assignments for non-editorial roles'
        );
    }

    public function testAuthorizationGuardChecksAssignmentForAuthorRole(): void
    {
        $guard = $this->getMethodBody('authorizeSubmissionAccess');

        $this->assertStringContainsString(
            'ROLE_ID_AUTHOR',
            $guard,
            'Guard must treat ROLE_ID_AUTHOR as a non-editorial role requiring assignment'
        );

        $this->assertStringContainsString(
            'getBySubmissionAndUserIdAndStageId(',
            $guard,
            'Guard must look up the stage assignment for the requesting user'
        );
    }

    public function testAddNoteDoesNotLeakExceptionDetailsToClient(): void
    {
        $body = $this->getMethodBody('addNote');

        $this->assertStringNotContainsString(
            '$e->getMessage()',
            $this->getJsonResponseSection($body),
            'addNote must not return the raw exception message in the JSON response body'
        );

        $this->assertStringContainsString(
            'error_log(',
            $body,
            'addNote should still log the underlying error server-side'
        );

        $this->assertStringContainsString(
            'api.500.internalServerError',
            $body,
            'addNote should return a generic error code to the client'
        );
    }

    public function testAddNoteCatchesThrowable(): void
    {
        $body = $this->getMethodBody('addNote');

        $this->assertStringContainsString(
            'catch (\\Throwable',
            $body,
            'addNote should catch \\Throwable to match createProductionFile'
        );
    }

    /**
     * Extract the listSubmissions method body from the handler file
     */
    private function getListSubmissionsMethod(string $handlerFile): string
    {
        $pattern = '/public function listSubmissions\([^)]*\)[^{]*\{(.*?)^\s{4}\}/ms';
        if (preg_match($pattern, $handlerFile, $matches)) {
            return $matches[1];
        }
        return '';
    }

    private function getHandlerFile(): string
    {
        return file_get_contents(
            dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php'
        );
    }

    /**
     * Extract an arbitrary method body from the handler file
     */
    private function getMethodBody(string $method): string
    {
        $pattern = '/function ' . preg_quote($method, '/') . '\([^)]*\)[^{]*\{(.*?)^\s{4}\}/ms';
        if (preg_match($pattern, $this->getHandlerFile(), $matches)) {
            return $matches[1];
        }
        return '';
    }

    /**
     * Isolate the portions of a method body that build client-facing JSON,
     * so logging calls are not mistaken for leaked detail.
     */
    private function getJsonResponseSection(string $body): string
    {
        $sections = [];
        if (preg_match_all('/withJson\(\[(.*?)\]/ms', $body, $matches)) {
            $sections = $matches[1];
        }
        return implode("\n", $sections);
    }
}
