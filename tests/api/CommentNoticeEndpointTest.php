<?php

use PHPUnit\Framework\TestCase;

/**
 * Source-level contract of POST submissions/{submissionId}/comment-notice.
 * The handler needs a booted OJS, so these tests pin what must not drift:
 * the route and its roles, the tenant and editorial checks, validation
 * before any mail, and the reply shape.
 */
class CommentNoticeEndpointTest extends TestCase
{
    private string $handler;
    private string $method;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handler = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php');
        $start = strpos($this->handler, 'public function sendCommentNotice(');
        $this->assertNotFalse($start, 'sendCommentNotice must exist');
        $end = strpos($this->handler, "\n    public function ", $start + 10);
        $this->method = $end === false ? substr($this->handler, $start) : substr($this->handler, $start, $end - $start);
    }

    public function testRouteIsRegisteredAsPostForManagerEditorAndAssistant(): void
    {
        $post = substr($this->handler, strpos($this->handler, "'POST' => ["));
        $post = substr($post, 0, strpos($post, "'DELETE' => ["));
        $entry = "'pattern' => \$this->getEndpointPattern() . '/submissions/{submissionId}/comment-notice',\n"
            . "                    'handler' => [\$this, 'sendCommentNotice'],\n"
            . "                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT],";
        $this->assertStringContainsString($entry, $post);
    }

    public function testSubmissionGoesThroughTheEditorialWriteCheck(): void
    {
        // Same funnel as the file write routes: 404 for a submission of
        // another journal, 403 without an editorial role on it.
        $this->assertStringContainsString('$this->editorialFileSubmission($args, $denied)', $this->method);
        $this->assertStringContainsString("\$response->withJson(['error' => \$denied['error']], \$denied['status'])", $this->method);
    }

    public function testBodyIsValidatedBeforeAnyMail(): void
    {
        $check = strpos($this->method, 'editorialFileSubmission(');
        $validate = strpos($this->method, 'CommentMailer::validateNotice(');
        $send = strpos($this->method, '->notifyAuthorsShared(');
        $this->assertNotFalse($validate);
        $this->assertNotFalse($send);
        $this->assertLessThan($validate, $check);
        $this->assertLessThan($send, $validate);
        $this->assertStringContainsString("\$response->withJson(['error' => \$notice['error']], \$notice['status'])", $this->method);
    }

    public function testAnswersTheNumberOfMailsSent(): void
    {
        $this->assertStringContainsString("\$response->withJson(['sent' => \$sent], 200)", $this->method);
    }

    public function testBodyIsTheParsedJsonUnchanged(): void
    {
        // No (array) cast: a JSON list or scalar must reach the validator as such.
        $this->assertStringContainsString('CommentMailer::validateNotice($slimRequest->getParsedBody())', $this->method);
    }

    public function testNoAddressOrExceptionTextInTheAnswer(): void
    {
        $this->assertDoesNotMatchRegularExpression('/withJson\([^;]*getMessage\(\)/s', $this->method);
        $this->assertStringNotContainsString('getEmail', $this->method);
    }
}
