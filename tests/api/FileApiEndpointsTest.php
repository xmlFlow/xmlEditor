<?php

use PHPUnit\Framework\TestCase;

class FileApiEndpointsTest extends TestCase
{
    private string $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->controller = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php');
    }

    private function editorialGroup(): string
    {
        $this->assertSame(1, preg_match(
            '/Route::middleware\(\[\s*self::roleAuthorizer\(\[\s*Role::ROLE_ID_SITE_ADMIN,\s*Role::ROLE_ID_MANAGER,\s*Role::ROLE_ID_SUB_EDITOR,\s*Role::ROLE_ID_ASSISTANT,?\s*\]\),?\s*\]\)->group\(function \(\) \{\s*\/\/ File API level 4(.*?)\}\);/s',
            $this->controller,
            $m
        ), 'file API routes sit in their own editorial-only group');
        return $m[1];
    }

    public function testRoutesAreRegisteredInTheEditorialGroup(): void
    {
        $group = $this->editorialGroup();
        $this->assertStringContainsString("Route::get('files/{submissionId}', \$this->listFiles(...))", $group);
        $this->assertStringContainsString("Route::get('files/{submissionId}/{submissionFileId}/download', \$this->downloadFile(...))", $group);
        $this->assertStringContainsString("Route::post('files/{submissionId}', \$this->uploadFile(...))", $group);
        $this->assertStringContainsString("Route::post('files/{submissionId}/{submissionFileId}/revision', \$this->reviseFile(...))", $group);
        $this->assertStringContainsString("Route::get('genres', \$this->listGenres(...))", $group);
    }

    private function method(string $name): string
    {
        $start = strpos($this->controller, 'public function ' . $name . '(');
        $this->assertNotFalse($start, $name);
        $end = strpos($this->controller, "\n    }\n", $start);
        return substr($this->controller, $start, $end - $start);
    }

    public function testEveryFileRouteChecksEditorialAccessToTheSubmission(): void
    {
        foreach (['listFiles', 'downloadFile', 'uploadFile', 'reviseFile'] as $name) {
            $body = $this->method($name);
            $this->assertStringContainsString('findSubmissionInContext(', $body, $name);
            $this->assertStringContainsString('denyEditorialFileAccess(', $body, $name);
        }
    }

    public function testEditorialAccessReusesTheSubmissionCheck(): void
    {
        $start = strpos($this->controller, 'private function denyEditorialFileAccess(');
        $this->assertNotFalse($start);
        $body = substr($this->controller, $start, 1500);
        $this->assertStringContainsString('denySubmissionAccess($submission, write: false)', $body);
        $this->assertStringContainsString('FileApi::hasEditorialRole(', $body);
    }

    public function testFileMustBelongToTheSubmission(): void
    {
        foreach (['downloadFile', 'reviseFile'] as $name) {
            $this->assertStringContainsString('Repo::submissionFile()->get($submissionFileId, $submission->getId())', $this->method($name), $name);
        }
    }

    public function testUploadAndRevisionGuardStagesAndSize(): void
    {
        $this->assertStringContainsString('FileApi::canUploadTo(', $this->method('uploadFile'));
        $this->assertStringContainsString('FileApi::canReviseIn(', $this->method('reviseFile'));
        $this->assertStringContainsString("'stage_not_allowed'", $this->method('uploadFile'));
        $this->assertStringContainsString("'stage_not_allowed'", $this->method('reviseFile'));
        $this->assertStringContainsString('413', $this->controller);
    }

    public function testRowsNeverCarryUploaderIdentity(): void
    {
        $start = strpos($this->controller, 'private function fileRows(');
        $this->assertNotFalse($start);
        $body = substr($this->controller, $start, 4000);
        $this->assertStringContainsString('FileApi::listItem(', $body);
        $this->assertStringNotContainsString('getFullName', $body);
        $this->assertStringNotContainsString('getEmail', $body);
    }

    public function testDownloadIsAnAttachmentWithNosniff(): void
    {
        $body = $this->method('downloadFile');
        $this->assertStringContainsString('FileApi::contentDisposition(', $body);
        $this->assertStringContainsString("'X-Content-Type-Options', 'nosniff'", $body);
    }

    public function testSystemInfoReportsTheFileApiLevel(): void
    {
        $this->assertStringContainsString("'fileApi' => FileApi::LEVEL", $this->method('getSystemInfo'));
        $this->assertStringContainsString("'fileApi' => FileApi::LEVEL", $this->method('listFiles'));
    }

    public function testStoredMimetypeIsReadFromTheBytes(): void
    {
        foreach (['uploadFile', 'reviseFile'] as $name) {
            $this->assertStringContainsString('$this->storeUploadedBytes($bytes, $submission, ', $this->method($name), $name);
            $this->assertStringNotContainsString("'mimetype' =>", $this->method($name), $name);
        }
        $start = strpos($this->controller, 'private function storeUploadedBytes(');
        $this->assertNotFalse($start);
        $body = substr($this->controller, $start, 900);
        $this->assertStringContainsString('FileApi::detectMimetype($bytes, ', $body);
        $this->assertStringContainsString("table('files')", $body);
        $this->assertStringContainsString("->update(['mimetype' =>", $body);
    }
}
