<?php

namespace APP\plugins\generic\xmlEditor\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * The controller admits authors, and these handlers load submissions and
 * files by id. Without a per-submission check any author key on the install
 * could read or change another journal's production files. Each handler must
 * go through one guard that mirrors core: same journal; reads need an
 * assignment (or manager access), writes need canEditPublication.
 */
class XmlEditorSubmissionAccessTest extends TestCase
{
    private const READS = ['getDocument', 'getMedia', 'listWorkflowFiles', 'downloadWorkflowFile'];
    private const WRITES = ['saveDocument', 'uploadMedia', 'deleteMedia', 'createGalley', 'createProductionFile'];

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php');
    }

    private function methodBody(string $name): string
    {
        $this->assertMatchesRegularExpression('/function ' . $name . '\(/', $this->source, "$name should be defined");
        preg_match('/function ' . $name . '\(.*?(?=\n    (?:public|private|protected) function |\n}\s*$)/s', $this->source, $m);
        return $m[0];
    }

    public function testReadsRequireAccessToTheSubmission(): void
    {
        foreach (self::READS as $method) {
            $this->assertMatchesRegularExpression(
                '/\$this->denySubmissionAccess\(\$submission, write: false\)/',
                $this->methodBody($method),
                "$method must check the caller may see the submission"
            );
        }
    }

    public function testWritesRequireEditRights(): void
    {
        foreach (self::WRITES as $method) {
            $this->assertMatchesRegularExpression(
                '/\$this->denySubmissionAccess\(\$submission, write: true\)/',
                $this->methodBody($method),
                "$method must check the caller may edit the submission"
            );
        }
    }

    public function testBinaryHandlersCanAlsoReturnJsonErrors(): void
    {
        // JsonResponse is not an Illuminate\Http\Response: with that return
        // type every 403/404 branch became a TypeError and a 500.
        foreach (['getMedia', 'downloadWorkflowFile'] as $method) {
            $this->assertMatchesRegularExpression(
                '/function ' . $method . '\(Request \$illuminateRequest\): SymfonyResponse/',
                $this->source
            );
        }
        $this->assertStringContainsString('use Symfony\Component\HttpFoundation\Response as SymfonyResponse;', $this->source);
    }

    public function testGuardMirrorsCore(): void
    {
        $guard = $this->methodBody('denySubmissionAccess');
        $this->assertMatchesRegularExpression("/getData\('contextId'\)\s*!==\s*\(int\) \\\$context->getId\(\)/", $guard);
        $this->assertStringContainsString('Repo::submission()->canEditPublication(', $guard);
        $this->assertStringContainsString('StageAssignment::withSubmissionIds(', $guard);
        $this->assertStringContainsString('ROLE_ID_SITE_ADMIN', $guard);
    }

    public function testGalleyAndProductionFileCreationAreEditorialOnly(): void
    {
        preg_match('/authors are admitted by\s+\/\/ the controller-wide authorizer.*?->group\(function \(\) \{(.*?)\}\);/s', $this->source, $m);
        foreach (["Route::post('galley/{submissionId}'", "Route::post('production-file/{submissionId}'"] as $route) {
            $this->assertStringContainsString($route, $m[1]);
            $this->assertSame(1, substr_count($this->source, $route));
        }
    }
}
