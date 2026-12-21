<?php

use PHPUnit\Framework\TestCase;

/**
 * Source-level contract of POST submissions/{submissionId}/comment-notice.
 * The handler needs a running OJS, so these tests pin how the route is wired;
 * the body rules themselves are tested in CommentMailerTest.
 */
class CommentNoticeEndpointTest extends TestCase
{
    /** @var string */
    private $handler;

    /** @var string */
    private $method;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handler = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php');

        $start = strpos($this->handler, 'public function commentNotice(');
        $this->assertNotFalse($start, 'commentNotice must exist');
        $end = strpos($this->handler, "\n    }\n", $start);
        $this->method = substr($this->handler, $start, $end - $start);
    }

    public function testRouteIsAPostForTheSameRolesAsTheOtherEditorialWriteRoutes(): void
    {
        $entry = "'pattern' => \$this->getEndpointPattern() . '/submissions/{submissionId}/comment-notice',\n"
            . "                    'handler' => [\$this, 'commentNotice'],\n"
            . "                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT],";

        $this->assertStringContainsString($entry, $this->handler);

        $post = strpos($this->handler, "'POST' => [");
        $delete = strpos($this->handler, "'DELETE' => [");
        $at = strpos($this->handler, $entry);
        $this->assertTrue($post < $at && $at < $delete, 'the route must sit in the POST list');
    }

    public function testAMissingSubmissionIs404BeforeAnythingElse(): void
    {
        $missing = strpos($this->method, "if (!\$submission) {");
        $access = strpos($this->method, '$this->authorizeSubmissionAccess(');
        $this->assertNotFalse($missing);
        $this->assertLessThan($access, $missing);
        $this->assertStringContainsString("404, 'not_found'", $this->method);
    }

    public function testSubmissionAccessIsCheckedBeforeTheBodyIsReadAndMapsTo404Or403(): void
    {
        $access = strpos($this->method, '$this->authorizeSubmissionAccess($request, $submission)');
        $body = strpos($this->method, 'getParsedBody()');

        $this->assertNotFalse($access, 'the same per-submission check as the other write routes');
        $this->assertNotFalse($body);
        $this->assertLessThan($body, $access);
        $this->assertStringContainsString("403, 'forbidden'", $this->method);
    }

    public function testTheBodyIsValidatedBeforeAnyMailIsSent(): void
    {
        $validate = strpos($this->method, 'CommentMailer::validateNoticeBody(');
        $send = strpos($this->method, '->notifyAuthorsShared(');

        $this->assertNotFalse($validate);
        $this->assertNotFalse($send);
        $this->assertLessThan($send, $validate);
        $this->assertStringContainsString("\$checked['status']", $this->method);
    }

    public function testTheAnswerIsTheNumberOfMailsSent(): void
    {
        $this->assertStringContainsString("withJson(['sent' => \$sent], 200)", $this->method);
    }

    public function testNoRecipientComesFromTheRequest(): void
    {
        $this->assertStringNotContainsString('addRecipient', $this->method);
        $this->assertStringNotContainsString("['to']", $this->method);
    }
}
