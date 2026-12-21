<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/ErrorLogCapture.php';

/**
 * POST submissions/{id}/comment-notice run on the OJS 3.3 fakes
 * (CommentNoticeEndpointTest pins the same route at source level): pubReady
 * asks OJS to tell the assigned authors that comments were shared. The
 * caller can never name a recipient, and a mail failure is a 200 with 0.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class CommentNoticeRouteTest extends TestCase
{
    use ErrorLogCapture;

    /** @var PubreadyCommentsWorld */
    private $w;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../support/PubreadyCommentsWorld.php';
        require_once __DIR__ . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php';
        $this->w = PubreadyCommentsWorld::build();
    }

    /**
     * @param int|null $userId the API key's user
     * @param int[] $roles the roles OJS authorised for that user in the journal
     */
    private function call($userId, array $roles, $body, $submissionId = '42'): FakeSlimResponse
    {
        $this->w->signIn($userId);
        $handler = new XmlEditorAPIHandler();
        $handler->userRoles = $roles;
        return $handler->commentNotice(new FakeSlimRequest($body), new FakeSlimResponse(), ['submissionId' => $submissionId]);
    }

    public function testTheRouteIsAPostOpenToEditorialRolesButNotToAuthors(): void
    {
        $route = null;
        foreach ((new XmlEditorAPIHandler())->getEndpoints()['POST'] as $endpoint) {
            if (substr($endpoint['pattern'], -strlen('/submissions/{submissionId}/comment-notice')) === '/submissions/{submissionId}/comment-notice') {
                $route = $endpoint;
            }
        }
        $this->assertNotNull($route);
        $this->assertSame([ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT], $route['roles']);
        $this->assertSame('commentNotice', $route['handler'][1]);
    }

    public function testAManagerSharesAndTheAssignedAuthorsAreMailed(): void
    {
        $response = $this->call(PubreadyCommentsWorld::MANAGER, [ROLE_ID_MANAGER], ['kind' => 'shared', 'count' => 3]);

        $this->assertSame(200, $response->status);
        $this->assertSame(['sent' => 2], $response->json);
        $this->assertSame(
            [[['jana@example.org', 'Jana <Novak>']], [['nameless@example.org', '']]],
            array_column(OjsStub::$mails, 'recipients')
        );
        $this->assertSame('3', OjsStub::$mails[0]['params']['commentCount']);
    }

    public function testAnAssignedAssistantMayAskAnUnassignedOneMayNot(): void
    {
        $this->assertSame(200, $this->call(PubreadyCommentsWorld::ASSISTANT, [ROLE_ID_ASSISTANT], ['kind' => 'shared', 'count' => 1])->status);

        OjsStub::$mails = [];
        $response = $this->call(PubreadyCommentsWorld::READER, [ROLE_ID_ASSISTANT], ['kind' => 'shared', 'count' => 1]);
        $this->assertSame(403, $response->status);
        $this->assertSame('forbidden', $response->json['error']);
        $this->assertSame([], OjsStub::$mails);
    }

    public function testAMissingOrForeignSubmissionIsTheSame404(): void
    {
        foreach (['12345', '99', '0', 'abc', '-42'] as $id) {
            $response = $this->call(PubreadyCommentsWorld::MANAGER, [ROLE_ID_MANAGER], ['kind' => 'shared', 'count' => 1], $id);
            $this->assertSame(404, $response->status, $id);
            $this->assertSame(['error' => 'not_found', 'errorMessage' => 'The submission was not found.'], $response->json);
        }
        $this->assertSame([], OjsStub::$mails);
    }

    public function testWithoutAUserItIs401(): void
    {
        $response = $this->call(null, [], ['kind' => 'shared', 'count' => 1]);
        $this->assertSame(401, $response->status);
        $this->assertSame('unauthorized', $response->json['error']);
    }

    public function testABodyThatNamesARecipientOrIsWrongIsRefusedBeforeAnyMail(): void
    {
        $bodies = [
            ['kind' => 'shared', 'count' => 1, 'to' => 'mallory@example.org'],
            ['kind' => 'shared', 'count' => 1, 'userIds' => [26]],
            ['kind' => 'shared', 'count' => 501],
            ['kind' => 'reminder', 'count' => 1],
            null,
            'kind=shared&count=1',
        ];
        foreach ($bodies as $body) {
            $response = $this->call(PubreadyCommentsWorld::MANAGER, [ROLE_ID_MANAGER], $body);
            $this->assertSame(400, $response->status, json_encode($body));
            $this->assertStringNotContainsString('mallory', json_encode($response->json));
        }
        $this->assertSame([], OjsStub::$mails);
    }

    public function testAMailFailureIsA200WithNothingSent(): void
    {
        OjsStub::$mailBehaviour['send'] = new \RuntimeException('SMTP down for jana@example.org');
        $response = null;
        $log = self::errorLogOf(function () use (&$response) {
            $response = $this->call(PubreadyCommentsWorld::MANAGER, [ROLE_ID_MANAGER], ['kind' => 'shared', 'count' => 1]);
        });

        $this->assertSame(200, $response->status);
        $this->assertSame(['sent' => 0], $response->json);
        $this->assertStringNotContainsString('jana@example.org', $log);
    }
}
