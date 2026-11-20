<?php

namespace APP\plugins\generic\xmlEditor\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * POST submissions/{submissionId}/contracts files a signed publishing
 * agreement. It must sit behind the same editorial role group and the same
 * per-submission write guard as the other submission writes, and it must
 * validate the body through ContractFilingRequest before touching storage.
 */
class ContractFilingEndpointTest extends TestCase
{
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

    public function testRouteIsRegisteredInTheEditorialWriteGroup(): void
    {
        $route = "Route::post('submissions/{submissionId}/contracts', \$this->fileContract(...))";
        $this->assertStringContainsString($route, $this->source);

        // The editorial group is the one that also holds the production-file write.
        $found = false;
        preg_match_all('/Route::middleware\(\[\s*self::roleAuthorizer\(\[([^\]]*)\]\),?\s*\]\)->group\(function \(\) \{(.*?)\n        \}\);/s', $this->source, $all, PREG_SET_ORDER);
        foreach ($all as $group) {
            if (str_contains($group[2], $route)) {
                $found = true;
                $this->assertStringContainsString("production-file/{submissionId}", $group[2], 'contracts must share the production-file write group');
                $this->assertStringNotContainsString('ROLE_ID_AUTHOR', $group[1], 'authors must not file contracts');
                $this->assertStringNotContainsString('ROLE_ID_REVIEWER', $group[1]);
            }
        }
        $this->assertTrue($found, 'the contracts route must be inside a roleAuthorizer group');
    }

    public function testHandlerChecksWriteAccessBeforeReadingTheBody(): void
    {
        $body = $this->methodBody('fileContract');
        $guard = strpos($body, '$this->denySubmissionAccess($submission, write: true)');
        $parse = strpos($body, 'ContractFilingRequest::parse(');
        $this->assertNotFalse($guard, 'fileContract must check edit rights');
        $this->assertNotFalse($parse, 'fileContract must validate the body');
        $this->assertLessThan($parse, $guard, 'the guard must run before the body is parsed');
    }

    public function testHandlerFilesAContractLibraryFileAndOneLogEntry(): void
    {
        $body = $this->methodBody('fileContract');
        $this->assertStringContainsString('LibraryFile::LIBRARY_FILE_TYPE_CONTRACT', $body);
        $this->assertSame(1, substr_count($body, 'Repo::eventLog()->add('));
        $this->assertStringContainsString("'isTranslated' => true", $body);
        $this->assertStringContainsString("'alreadyFiled' => true", $body);
        $this->assertStringContainsString('201', $body);
    }

    public function testServerFileNameNeverComesFromTheClient(): void
    {
        $body = $this->methodBody('fileContract');
        $this->assertDoesNotMatchRegularExpression('/getBasePath\(\)\s*\.\s*\$filing->fileName/', $body);
        $this->assertStringContainsString('setOriginalFileName($filing->fileName)', $body);
    }
}
