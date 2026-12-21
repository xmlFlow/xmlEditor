<?php

use APP\plugins\generic\xmlEditor\comments\CommentsActions;
use APP\plugins\generic\xmlEditor\comments\PubreadyCommentsClient;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../../comments/PubreadyCommentsClient.php';
require_once dirname(__FILE__) . '/../../comments/CommentsInput.php';
require_once dirname(__FILE__) . '/../../comments/CommentsActions.php';
require_once dirname(__FILE__) . '/FakePubreadyHttp.php';

/**
 * What the OJS page does with a request, before and after calling pubReady.
 * The rule that matters most: no authorisation, no CSRF token or no
 * configuration means pubReady is never called.
 */
class CommentsActionsTest extends TestCase
{
    private const COMMENT_ID = '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11';
    private const ACTOR = ['ojsUserId' => 17, 'name' => 'Jana Novak', 'role' => 'author'];

    /** @var string[] */
    private array $log = [];

    /** @var array<int, array{int, string, string}> calls of the editor notifier */
    private array $notified = [];

    private function actions(?FakePubreadyHttp $http, ?callable $notifyEditors = null): CommentsActions
    {
        $client = $http === null ? null : new PubreadyCommentsClient($http, 'https://p.example', 'j1', str_repeat('k', 32));
        return new CommentsActions($client, function (string $line): void {
            $this->log[] = $line;
        }, $notifyEditors);
    }

    private function notifier(): callable
    {
        return function (int $submissionId, string $actorName, string $mailAction): void {
            $this->notified[] = [$submissionId, $actorName, $mailAction];
        };
    }

    private static function listBody(?array $comments = null): string
    {
        $comments ??= [[
            'id' => self::COMMENT_ID,
            'status' => 'open',
            'quotedText' => 'the <b>passage</b>',
            'sectionId' => 'sec-2',
            'content' => 'Please give the unit.',
            'authorName' => 'Dr. Petra Weber',
            'createdAt' => '2026-12-21T09:30:00.000Z',
            'resolved' => null,
            'replies' => [['id' => 'r1', 'authorName' => 'Jana Novak', 'content' => 'Added µm.', 'createdAt' => '2026-12-21T10:02:11.000Z', 'via' => 'ojs']],
        ]];
        return json_encode(['submissionId' => 42, 'openCount' => 1, 'comments' => $comments]);
    }

    public function testAnUnauthorisedUserGetsForbiddenAndPubreadyIsNeverCalled(): void
    {
        $http = new FakePubreadyHttp(200, self::listBody());
        $actions = $this->actions($http);
        $this->assertSame('forbidden', $actions->page(null, 42)['state']);
        $this->assertSame('forbidden', $actions->act('reply', null, true, 42, self::COMMENT_ID, ['content' => 'x'])['state']);
        $this->assertFalse($actions->summary(null, 42)['visible']);
        $this->assertCount(0, $http->calls);
    }

    public function testWithoutConfigurationThePageSaysSoAndTheEntryIsHidden(): void
    {
        $actions = $this->actions(null);
        $this->assertSame('unconfigured', $actions->page(self::ACTOR, 42)['state']);
        $this->assertSame('unconfigured', $actions->act('resolve', self::ACTOR, true, 42, self::COMMENT_ID, [])['state']);
        $this->assertSame(['visible' => false, 'openCount' => null], $actions->summary(self::ACTOR, 42));
    }

    public function testAPostWithoutAValidCsrfTokenIsRefusedBeforeAnyCall(): void
    {
        $http = new FakePubreadyHttp(201, '{"comment":{}}');
        $result = $this->actions($http)->act('reply', self::ACTOR, false, 42, self::COMMENT_ID, ['content' => 'x']);
        $this->assertSame('forbidden', $result['state']);
        $this->assertCount(0, $http->calls);
    }

    public function testThePageListsTheSharedComments(): void
    {
        $http = new FakePubreadyHttp(200, self::listBody());
        $page = $this->actions($http)->page(self::ACTOR, 42);
        $this->assertSame('ok', $page['state']);
        $this->assertSame(1, $page['openCount']);
        $comment = $page['comments'][0];
        $this->assertSame(self::COMMENT_ID, $comment['id']);
        $this->assertSame('the <b>passage</b>', $comment['quotedText'], 'kept raw; the template escapes');
        $this->assertSame('sec-2', $comment['sectionId']);
        $this->assertTrue($comment['isOpen']);
        $this->assertSame('Added µm.', $comment['replies'][0]['content']);
        $this->assertTrue($comment['replies'][0]['viaOjs']);
    }

    public function testMalformedCommentsAreDroppedAndUnknownFieldsIgnored(): void
    {
        $body = self::listBody([
            ['id' => 'ok-1', 'status' => 'resolved', 'quotedText' => '', 'sectionId' => null, 'content' => 'c', 'authorName' => 'A', 'createdAt' => '2026-12-21T09:30:00.000Z',
                'resolved' => ['byName' => 'Jana', 'at' => '2026-12-21T11:00:00.000Z', 'via' => 'ojs', 'note' => 'n'], 'replies' => [], 'email' => 'x@example.org'],
            ['id' => 'bad status', 'status' => 'open'],
            'not an object',
            ['id' => 'ok-2', 'status' => 'weird', 'content' => 'c'],
        ]);
        $page = $this->actions(new FakePubreadyHttp(200, $body))->page(self::ACTOR, 42);
        $this->assertCount(1, $page['comments']);
        $comment = $page['comments'][0];
        $this->assertSame('ok-1', $comment['id']);
        $this->assertFalse($comment['isOpen']);
        $this->assertSame('Jana', $comment['resolved']['byName']);
        $this->assertSame('n', $comment['resolved']['note']);
        $this->assertArrayNotHasKey('email', $comment);
    }

    public function testAnUnreachablePubreadyGivesTheUnavailableStateAndALogLine(): void
    {
        $http = new FakePubreadyHttp(0, '', new \RuntimeException('timeout'));
        $page = $this->actions($http)->page(self::ACTOR, 42);
        $this->assertSame('unavailable', $page['state']);
        $this->assertCount(1, $this->log);
        $this->assertStringContainsString('submission 42', $this->log[0]);
        $this->assertStringNotContainsString('timeout', $this->log[0], 'no exception text');
    }

    public function testA404OnTheListPointsTheAdminAtJournalIdAndSecret(): void
    {
        $this->actions(new FakePubreadyHttp(404, '{"error":"not_found"}'))->page(self::ACTOR, 42);
        $this->assertStringContainsString('check the pubReady journal id and secret', $this->log[0]);
        $this->assertStringContainsString('status 404', $this->log[0]);
    }

    public function testAClockErrorIsLoggedAsSuch(): void
    {
        $this->actions(new FakePubreadyHttp(401, '{"error":"timestamp_out_of_window"}'))->page(self::ACTOR, 42);
        $this->assertStringContainsString('check the server clock', $this->log[0]);
    }

    public function testReplyValidatesBeforeCallingAndKeepsTheTypedText(): void
    {
        $http = new FakePubreadyHttp(201, '{"comment":{}}');
        $result = $this->actions($http)->act('reply', self::ACTOR, true, 42, self::COMMENT_ID, ['content' => "   "]);
        $this->assertSame('invalid', $result['state']);
        $this->assertSame('invalid_content', $result['error']);
        $this->assertSame('   ', $result['keep']['content']);
        $this->assertCount(0, $http->calls);
    }

    public function testABadCommentIdIsNotFoundWithoutACall(): void
    {
        $http = new FakePubreadyHttp(201, '{"comment":{}}');
        $result = $this->actions($http)->act('reopen', self::ACTOR, true, 42, '../x', []);
        $this->assertSame('not_found', $result['state']);
        $this->assertCount(0, $http->calls);
    }

    public function testAnUnknownActionIsRefusedWithoutACall(): void
    {
        $http = new FakePubreadyHttp(200, '{"comment":{}}');
        $this->assertSame('not_found', $this->actions($http)->act('delete', self::ACTOR, true, 42, self::COMMENT_ID, [])['state']);
        $this->assertCount(0, $http->calls);
    }

    public function testReplyResolveAndReopenCallPubready(): void
    {
        $http = new FakePubreadyHttp(201, '{"comment":{"id":"x"}}');
        $this->assertSame('done', $this->actions($http)->act('reply', self::ACTOR, true, 42, self::COMMENT_ID, ['content' => 'Fixed.'])['state']);
        $this->assertSame('{"content":"Fixed."}', $http->calls[0]['options']['body']);

        $http = new FakePubreadyHttp(200, '{"comment":{"id":"x"}}');
        $this->assertSame('done', $this->actions($http)->act('resolve', self::ACTOR, true, 42, self::COMMENT_ID, ['note' => ''])['state']);
        $this->assertSame('{}', $http->calls[0]['options']['body']);

        $http = new FakePubreadyHttp(200, '{"comment":{"id":"x"}}');
        $this->assertSame('done', $this->actions($http)->act('reopen', self::ACTOR, true, 42, self::COMMENT_ID, ['note' => 'ignored'])['state']);
        $this->assertSame('{}', $http->calls[0]['options']['body']);
    }

    public function testAConflictTellsTheUserTheCommentChanged(): void
    {
        $result = $this->actions(new FakePubreadyHttp(409, '{"error":"comment_not_open"}'))
            ->act('resolve', self::ACTOR, true, 42, self::COMMENT_ID, ['note' => 'My note']);
        $this->assertSame('conflict', $result['state']);
        $this->assertSame('My note', $result['keep']['note']);
    }

    public function testAFailedActionKeepsTheTypedTextAndSaysUnavailable(): void
    {
        $result = $this->actions(new FakePubreadyHttp(500, '{"error":"internal_error"}'))
            ->act('reply', self::ACTOR, true, 42, self::COMMENT_ID, ['content' => 'My long reply']);
        $this->assertSame('unavailable', $result['state']);
        $this->assertSame('My long reply', $result['keep']['content']);
        $this->assertStringNotContainsString('My long reply', implode("\n", $this->log), 'no comment text in the log');
    }

    public function testSummaryGivesTheOpenCountOrHidesItOnFailure(): void
    {
        $this->assertSame(['visible' => true, 'openCount' => 1], $this->actions(new FakePubreadyHttp(200, self::listBody()))->summary(self::ACTOR, 42));
        $this->assertSame(['visible' => true, 'openCount' => null], $this->actions(new FakePubreadyHttp(0, '', new \RuntimeException('x')))->summary(self::ACTOR, 42));
    }

    public function testAnAuthorActionMailsTheEditorsWhenPubreadySaysSo(): void
    {
        $cases = [
            ['reply', 201, ['content' => 'Fixed.'], 'replied'],
            ['resolve', 200, ['note' => ''], 'resolved'],
            ['reopen', 200, [], 'reopened'],
        ];
        foreach ($cases as [$action, $status, $input, $mailAction]) {
            $http = new FakePubreadyHttp($status, '{"comment":{"id":"x"},"notifyEditors":true}');
            $result = $this->actions($http, $this->notifier())->act($action, self::ACTOR, true, 42, self::COMMENT_ID, $input);
            $this->assertSame('done', $result['state']);
        }
        $this->assertSame([[42, 'Jana Novak', 'replied'], [42, 'Jana Novak', 'resolved'], [42, 'Jana Novak', 'reopened']], $this->notified);
    }

    public function testNoEditorMailWithoutAnExplicitTrue(): void
    {
        foreach (['{"comment":{"id":"x"},"notifyEditors":false}', '{"comment":{"id":"x"}}', '{"comment":{"id":"x"},"notifyEditors":"true"}', '{"comment":{"id":"x"},"notifyEditors":1}'] as $body) {
            $result = $this->actions(new FakePubreadyHttp(200, $body), $this->notifier())->act('reopen', self::ACTOR, true, 42, self::COMMENT_ID, []);
            $this->assertSame('done', $result['state']);
        }
        $this->assertSame([], $this->notified);
    }

    public function testAnEditorsOwnActionNeverMailsTheEditors(): void
    {
        $editor = ['ojsUserId' => 3, 'name' => 'Dr. Petra Weber', 'role' => 'editor'];
        $http = new FakePubreadyHttp(200, '{"comment":{"id":"x"},"notifyEditors":true}');
        $this->assertSame('done', $this->actions($http, $this->notifier())->act('resolve', $editor, true, 42, self::COMMENT_ID, ['note' => ''])['state']);
        $this->assertSame([], $this->notified);
    }

    public function testAFailedActionMailsNobody(): void
    {
        $result = $this->actions(new FakePubreadyHttp(409, '{"error":"comment_not_open","notifyEditors":true}'), $this->notifier())
            ->act('resolve', self::ACTOR, true, 42, self::COMMENT_ID, ['note' => '']);
        $this->assertSame('conflict', $result['state']);
        $this->assertSame([], $this->notified);
    }

    public function testAMailFailureNeverFailsTheAuthorsAction(): void
    {
        $throwing = function (): void {
            throw new \RuntimeException('smtp to editor@example.org refused');
        };
        $http = new FakePubreadyHttp(201, '{"comment":{"id":"x"},"notifyEditors":true}');
        $result = $this->actions($http, $throwing)->act('reply', self::ACTOR, true, 42, self::COMMENT_ID, ['content' => 'Fixed.']);
        $this->assertSame('done', $result['state']);
        $this->assertCount(1, $this->log);
        $this->assertStringContainsString('submission 42', $this->log[0]);
        $this->assertStringNotContainsString('editor@example.org', $this->log[0], 'no exception text');
    }

    public function testWithoutANotifierTheActionStillSucceeds(): void
    {
        $http = new FakePubreadyHttp(200, '{"comment":{"id":"x"},"notifyEditors":true}');
        $this->assertSame('done', $this->actions($http)->act('reopen', self::ACTOR, true, 42, self::COMMENT_ID, [])['state']);
    }
}
