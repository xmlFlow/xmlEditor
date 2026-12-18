<?php

use PHPUnit\Framework\TestCase;

/**
 * Source-level contract of POST submissions/{submissionId}/contracts.
 * The handler needs a running OJS, so these tests pin how the route is wired.
 */
class ContractEndpointTest extends TestCase
{
    /** @var string */
    private $handler;

    /** @var string */
    private $method;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handler = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php');

        $start = strpos($this->handler, 'public function fileContract(');
        $this->assertNotFalse($start, 'fileContract must exist');
        $end = strpos($this->handler, "\n    }\n", $start);
        $this->method = substr($this->handler, $start, $end - $start);
    }

    public function testRouteIsRegisteredAsPostForEditorialRolesOnly(): void
    {
        $entry = "'pattern' => \$this->getEndpointPattern() . '/submissions/{submissionId}/contracts',\n"
            . "                    'handler' => [\$this, 'fileContract'],\n"
            . "                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT],";

        $this->assertStringContainsString($entry, $this->handler);

        $post = strpos($this->handler, "'POST' => [");
        $delete = strpos($this->handler, "'DELETE' => [");
        $at = strpos($this->handler, $entry);
        $this->assertTrue($post < $at && $at < $delete, 'the route must sit in the POST list');
    }

    public function testSubmissionAccessIsCheckedBeforeTheBodyIsRead(): void
    {
        $access = strpos($this->method, '$this->authorizeSubmissionAccess($request, $submission)');
        $body = strpos($this->method, 'getParsedBody()');

        $this->assertNotFalse($access, 'the same per-submission check as the other write routes');
        $this->assertNotFalse($body);
        $this->assertLessThan($body, $access);
    }

    public function testBodyGoesThroughThePureValidator(): void
    {
        $this->assertStringContainsString('ContractFilingRequest::validate(', $this->method);
    }

    public function testAnAlreadyFiledHashAnswersBeforeAnythingIsWritten(): void
    {
        $already = strpos($this->method, '$this->findFiledContract(');
        $write = strpos($this->method, '$this->storeContractFile(');
        $log = strpos($this->method, 'SubmissionLog::logEvent(');

        $this->assertNotFalse($already);
        $this->assertNotFalse($write);
        $this->assertNotFalse($log);
        $this->assertLessThan($write, $already);
        $this->assertLessThan($log, $already);
    }

    public function testExactlyOneLogEntryIsWritten(): void
    {
        $this->assertSame(1, substr_count($this->method, 'SubmissionLog::logEvent('));
    }

    public function testTheSecondLookupRunsUnderTheFileLock(): void
    {
        $lock = strpos($this->method, 'flock($lock, LOCK_EX)');
        $this->assertNotFalse($lock);
        $this->assertSame(2, substr_count($this->method, '$this->findFiledContract('));
        $this->assertGreaterThan($lock, strrpos($this->method, '$this->findFiledContract('));
        $this->assertGreaterThan($lock, strpos($this->method, '$this->storeContractFile('));
    }

    public function testTheFileIsFiledAsAContract(): void
    {
        $this->assertStringContainsString('LIBRARY_FILE_TYPE_CONTRACT', $this->handler);
    }

    public function testTheResponseNeverCarriesTheContent(): void
    {
        $this->assertSame(0, preg_match('/withJson\([^;]*content/s', $this->method));
        $this->assertStringNotContainsString('contentBase64', $this->method);
        $this->assertSame(0, preg_match('/error_log\([^;]*filing/s', $this->method));
    }
}
