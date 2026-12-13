<?php

use PHPUnit\Framework\TestCase;

/**
 * File API level 4: list/download/upload/revise submission files and list
 * genres, for the editorial team only. Pinned at source level like the other
 * endpoint tests.
 */
class FileApiEndpointsTest extends TestCase
{
    private string $handler;

    private const EDITORIAL = "'roles' => [ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT]";

    protected function setUp(): void
    {
        parent::setUp();
        $this->handler = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php');
    }

    private function methodBody(string $name): string
    {
        preg_match('/function ' . $name . '\(.*?(?=\n    (?:public|private|protected) function |\n}\s*$)/s', $this->handler, $m);
        $this->assertNotEmpty($m, "$name should be defined");
        return $m[0];
    }

    /** The route entry for $path under $method (GET or POST). */
    private function routeEntry(string $method, string $path): string
    {
        $section = strpos($this->handler, "'$method' => [");
        $this->assertNotFalse($section);
        $pos = strpos($this->handler, "'pattern' => \$this->getEndpointPattern() . '$path',", $section);
        $this->assertNotFalse($pos, "the $method $path route should be registered");
        $end = strpos($this->handler, '],', strpos($this->handler, "'roles' =>", $pos));
        return substr($this->handler, $pos, $end - $pos + 1);
    }

    public function testRoutesAreRegisteredForEditorialRolesOnly(): void
    {
        $routes = [
            ['GET', '/files/{submissionId}', 'listFiles'],
            ['GET', '/files/{submissionId}/{submissionFileId}/download', 'downloadFile'],
            ['GET', '/genres', 'listGenres'],
            ['POST', '/files/{submissionId}', 'uploadFile'],
            ['POST', '/files/{submissionId}/{submissionFileId}/revision', 'reviseFile'],
        ];
        foreach ($routes as [$method, $path, $handler]) {
            $entry = $this->routeEntry($method, $path);
            $this->assertStringContainsString("'handler' => [\$this, '$handler']", $entry, $path);
            $this->assertStringContainsString(self::EDITORIAL, $entry, $path);
            $this->assertStringNotContainsString('ROLE_ID_AUTHOR', $entry, $path);
        }
    }

    public function testEveryFileRouteChecksEditorialAccessToTheSubmission(): void
    {
        foreach (['listFiles', 'downloadFile', 'uploadFile', 'reviseFile'] as $name) {
            $body = $this->methodBody($name);
            $this->assertStringContainsString('$this->editorialFileSubmission(', $body, $name);
        }
        $guard = $this->methodBody('editorialFileSubmission');
        $this->assertStringContainsString('$this->authorizeSubmissionAccess($request, $submission)', $guard);
        $this->assertStringContainsString('FileApi::hasEditorialRole(', $guard);
    }

    public function testFileMustBelongToTheSubmission(): void
    {
        foreach (['downloadFile', 'reviseFile'] as $name) {
            $body = $this->methodBody($name);
            $this->assertStringContainsString("Services::get('submissionFile')->get(\$submissionFileId)", $body, $name);
            $this->assertStringContainsString("(int) \$submissionFile->getData('submissionId') !== (int) \$submission->getId()", $body, $name);
        }
    }

    public function testUploadAndRevisionGuardStagesAndSize(): void
    {
        $this->assertStringContainsString('FileApi::canUploadTo(', $this->methodBody('uploadFile'));
        $this->assertStringContainsString('FileApi::canReviseIn(', $this->methodBody('reviseFile'));
        $this->assertStringContainsString("'stage_not_allowed'", $this->methodBody('uploadFile'));
        $this->assertStringContainsString("'stage_not_allowed'", $this->methodBody('reviseFile'));
        $this->assertStringContainsString('413', $this->methodBody('decodeUpload'));
    }

    public function testRowsNeverCarryUploaderIdentity(): void
    {
        $body = $this->methodBody('fileRows');
        $this->assertStringContainsString('FileApi::listItem(', $body);
        $this->assertStringNotContainsString('getFullName', $body);
        $this->assertStringNotContainsString('getEmail', $body);
    }

    public function testDownloadIsAnAttachmentWithNosniff(): void
    {
        $body = $this->methodBody('downloadFile');
        $this->assertStringContainsString('FileApi::contentDisposition(', $body);
        $this->assertStringContainsString("'X-Content-Type-Options', 'nosniff'", $body);
    }

    public function testFileApiLevelIsReported(): void
    {
        $this->assertStringContainsString("'fileApi' => FileApi::LEVEL", $this->methodBody('getSystemInfo'));
        $this->assertStringContainsString("'fileApi' => FileApi::LEVEL", $this->methodBody('listFiles'));
    }

    public function testStoredMimetypeIsReadFromTheBytes(): void
    {
        foreach (['uploadFile', 'reviseFile'] as $name) {
            $this->assertStringContainsString('$this->storeFileBytes($bytes, $submission, ', $this->methodBody($name), $name);
            $this->assertStringNotContainsString("'mimetype' =>", $this->methodBody($name), $name);
        }
        $body = $this->methodBody('storeFileBytes');
        $this->assertStringContainsString('FileApi::detectMimetype($bytes, ', $body);
        $this->assertStringContainsString("table('files')", $body);
        $this->assertStringContainsString("->update(['mimetype' =>", $body);
    }
}
