<?php

namespace APP\plugins\generic\xmlEditor\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * POST submissions/{submissionId}/comment-notice asks the plugin to e-mail the
 * submission's authors that comments wait for them. Same role group and the
 * same per-submission write guard as the other submission writes; the body is
 * validated by CommentMailRules before any mail work.
 */
class CommentNoticeEndpointTest extends TestCase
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

    public function testRouteIsInTheEditorialWriteGroup(): void
    {
        $route = "Route::post('submissions/{submissionId}/comment-notice', \$this->sendCommentNotice(...))";
        $this->assertStringContainsString($route, $this->source);

        $found = false;
        preg_match_all('/Route::middleware\(\[\s*self::roleAuthorizer\(\[([^\]]*)\]\),?\s*\]\)->group\(function \(\) \{(.*?)\n        \}\);/s', $this->source, $all, PREG_SET_ORDER);
        foreach ($all as $group) {
            if (str_contains($group[2], $route)) {
                $found = true;
                $this->assertStringContainsString('submissions/{submissionId}/contracts', $group[2], 'must share the contracts write group');
                foreach (['ROLE_ID_MANAGER', 'ROLE_ID_SUB_EDITOR', 'ROLE_ID_ASSISTANT'] as $role) {
                    $this->assertStringContainsString($role, $group[1]);
                }
                $this->assertStringNotContainsString('ROLE_ID_AUTHOR', $group[1], 'authors must not trigger mails');
                $this->assertStringNotContainsString('ROLE_ID_REVIEWER', $group[1]);
            }
        }
        $this->assertTrue($found, 'the comment-notice route must be inside a roleAuthorizer group');
    }

    public function testGuardRunsBeforeTheBodyIsParsedAndTheMailerLast(): void
    {
        $body = $this->methodBody('sendCommentNotice');
        $lookup = strpos($body, 'Repo::submission()->get(');
        $guard = strpos($body, '$this->denySubmissionAccess($submission, write: true)');
        $parse = strpos($body, 'CommentMailRules::parseNoticeBody(');
        $send = strpos($body, '->notifyAuthorsShared(');
        foreach (['lookup' => $lookup, 'guard' => $guard, 'parse' => $parse, 'send' => $send] as $name => $pos) {
            $this->assertNotFalse($pos, "sendCommentNotice must $name");
        }
        $this->assertLessThan($guard, $lookup);
        $this->assertLessThan($parse, $guard);
        $this->assertLessThan($send, $parse);
    }

    public function testAnswersTheContractShapes(): void
    {
        $body = $this->methodBody('sendCommentNotice');
        // Comment-mails contract §2.4: both 404 paths answer {"error":"not_found"}, as on 3.3, 3.4 and main.
        $this->assertSame(2, substr_count($body, "contractError(404, 'not_found'"));
        $this->assertStringNotContainsString("'submission_not_found'", $body);
        $this->assertStringContainsString("contractError(403, 'forbidden'", $body);
        $this->assertStringContainsString("contractError(\$parsed['status'], \$parsed['error']", $body);
        $this->assertStringContainsString("response()->json(['sent' => \$sent], 200)", $body);
        // A small JSON body: refuse a large one before json_decode.
        $this->assertMatchesRegularExpression('/strlen\(\$raw\) > CommentMailRules::MAX_BODY_BYTES/', $body);
    }
}
