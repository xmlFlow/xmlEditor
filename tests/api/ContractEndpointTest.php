<?php

use PHPUnit\Framework\TestCase;

/**
 * Source-level contract of POST submissions/{submissionId}/contracts.
 * The handler needs a booted OJS, so these tests pin what must not drift:
 * the route, its role list, the tenant check and the single write funnel.
 */
class ContractEndpointTest extends TestCase
{
    private string $handler;
    private string $method;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handler = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php');
        $start = strpos($this->handler, 'public function fileContract(');
        $this->assertNotFalse($start, 'fileContract must exist');
        $end = strpos($this->handler, "\n    public function ", $start + 10);
        $this->method = $end === false ? substr($this->handler, $start) : substr($this->handler, $start, $end - $start);
    }

    public function testRouteIsRegisteredAsPostWithTheWriteRoles(): void
    {
        $post = substr($this->handler, strpos($this->handler, "'POST' => ["));
        $post = substr($post, 0, strpos($post, "'DELETE' => ["));
        $entry = "'pattern' => \$this->getEndpointPattern() . '/submissions/{submissionId}/contracts',\n"
            . "                    'handler' => [\$this, 'fileContract'],\n"
            . "                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],";
        $this->assertStringContainsString($entry, $post);
    }

    public function testSubmissionMustBelongToTheRequestContext(): void
    {
        $this->assertStringContainsString("(int) \$submission->getData('contextId') !== (int) \$context->getId()", $this->method);
        $this->assertStringContainsString("'submission_not_found'", $this->method);
    }

    public function testBodyGoesThroughTheValidatorBeforeAnyWrite(): void
    {
        $validate = strpos($this->method, 'ContractFilingRequest::validate(');
        $write = strpos($this->method, '->writeFile(');
        $insert = strpos($this->method, '->insertObject(');
        $this->assertNotFalse($validate);
        $this->assertNotFalse($write);
        $this->assertNotFalse($insert);
        $this->assertLessThan($write, $validate);
        $this->assertLessThan($insert, $validate);
    }

    public function testFileNameOnDiskNeverComesFromTheClient(): void
    {
        $this->assertStringContainsString('ContractFilingRequest::serverFileName($submissionId, $filing[\'sha256\'])', $this->method);
        $this->assertStringNotContainsString("getBasePath() . \$filing['fileName']", $this->method);
    }

    public function testRepeatedShaReturnsTheExistingFileWithoutWriting(): void
    {
        $beforeWrite = substr($this->method, 0, (int) strpos($this->method, '->writeFile('));
        $this->assertStringContainsString("'alreadyFiled' => true", $beforeWrite);
        $this->assertStringContainsString("'logged' => false", $beforeWrite);
        $this->assertStringNotContainsString('Repo::eventLog()', $beforeWrite);
    }

    public function testFiledAsContractTypeWithExactlyOneLogEntry(): void
    {
        $this->assertStringContainsString('LibraryFile::LIBRARY_FILE_TYPE_CONTRACT', $this->method);
        $this->assertSame(1, substr_count($this->method, 'Repo::eventLog()->add('));
    }

    public function testServerErrorsCarryNoExceptionText(): void
    {
        $this->assertDoesNotMatchRegularExpression('/withJson\([^;]*getMessage\(\)/s', $this->method);
    }
}
