<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/PubreadyCommentsActions.inc.php';

/** Records what the actions ask of pubReady and answers with $next. */
class RecordingCommentsClient
{
    public $calls = [];
    public $next = ['ok' => true, 'status' => 200, 'data' => ['comment' => []], 'error' => null];

    public function reply($submissionId, $commentId, $content, array $actor)
    {
        $this->calls[] = ['reply', $submissionId, $commentId, $content, $actor];
        return $this->next;
    }

    public function resolve($submissionId, $commentId, $note, array $actor)
    {
        $this->calls[] = ['resolve', $submissionId, $commentId, $note, $actor];
        return $this->next;
    }

    public function reopen($submissionId, $commentId, array $actor)
    {
        $this->calls[] = ['reopen', $submissionId, $commentId, $actor];
        return $this->next;
    }
}

/**
 * The POST actions of the comments page: which pubReady call each makes and
 * the message the user sees when it fails. The typed text is kept on failure.
 */
class PubreadyCommentsActionsTest extends TestCase
{
    private const ACTOR = ['ojsUserId' => 17, 'name' => 'Jana Novak', 'role' => 'author'];

    /** @var RecordingCommentsClient */
    private $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = new RecordingCommentsClient();
    }

    public function testReplySendsTheTextUnchanged(): void
    {
        $result = PubreadyCommentsActions::perform($this->client, 42, [
            'commentAction' => 'reply',
            'commentId' => 'c-1',
            'content' => "  Added µm.\n",
        ], self::ACTOR);

        $this->assertTrue($result['ok']);
        $this->assertSame([['reply', 42, 'c-1', "  Added µm.\n", self::ACTOR]], $this->client->calls);
    }

    public function testResolveWithAndWithoutANote(): void
    {
        PubreadyCommentsActions::perform($this->client, 42, ['commentAction' => 'resolve', 'commentId' => 'c-1', 'note' => 'Done'], self::ACTOR);
        PubreadyCommentsActions::perform($this->client, 42, ['commentAction' => 'resolve', 'commentId' => 'c-1', 'note' => "  \n"], self::ACTOR);
        PubreadyCommentsActions::perform($this->client, 42, ['commentAction' => 'resolve', 'commentId' => 'c-1'], self::ACTOR);

        $this->assertSame('Done', $this->client->calls[0][3]);
        // A blank note field means "no note".
        $this->assertNull($this->client->calls[1][3]);
        $this->assertNull($this->client->calls[2][3]);
    }

    public function testReopen(): void
    {
        PubreadyCommentsActions::perform($this->client, 42, ['commentAction' => 'reopen', 'commentId' => 'c-1'], self::ACTOR);
        $this->assertSame([['reopen', 42, 'c-1', self::ACTOR]], $this->client->calls);
    }

    public function testAnUnknownActionOrAMissingCommentCallsNothing(): void
    {
        $bad = [
            ['commentAction' => 'delete', 'commentId' => 'c-1'],
            ['commentAction' => 'reply'],
            ['commentAction' => ['reply'], 'commentId' => 'c-1'],
            ['commentAction' => 'reply', 'commentId' => ['c-1'], 'content' => 'x'],
            [],
        ];
        foreach ($bad as $input) {
            $result = PubreadyCommentsActions::perform($this->client, 42, $input, self::ACTOR);
            $this->assertFalse($result['ok']);
            $this->assertSame('plugins.generic.xmlEditor.comments.error.unavailable', $result['messageKey']);
        }
        $this->assertCount(0, $this->client->calls);
    }

    public function testErrorsMapToAMessageAndNeverToPubreadysCode(): void
    {
        $cases = [
            'invalid_content' => 'plugins.generic.xmlEditor.comments.error.content',
            'invalid_note' => 'plugins.generic.xmlEditor.comments.error.note',
            'comment_not_open' => 'plugins.generic.xmlEditor.comments.error.changed',
            'comment_not_closed' => 'plugins.generic.xmlEditor.comments.error.changed',
            'not_found' => 'plugins.generic.xmlEditor.comments.error.unavailable',
            'rate_limited' => 'plugins.generic.xmlEditor.comments.error.unavailable',
            null => 'plugins.generic.xmlEditor.comments.error.unavailable',
        ];
        foreach ($cases as $code => $key) {
            $this->client->next = ['ok' => false, 'status' => 400, 'data' => null, 'error' => $code === '' ? null : $code];
            $result = PubreadyCommentsActions::perform($this->client, 42, [
                'commentAction' => 'reply', 'commentId' => 'c-1', 'content' => 'typed text',
            ], self::ACTOR);
            $this->assertFalse($result['ok']);
            $this->assertSame($key, $result['messageKey'], (string) $code);
        }
    }

    public function testTheTypedTextIsKeptOnFailure(): void
    {
        $this->client->next = ['ok' => false, 'status' => 0, 'data' => null, 'error' => null];

        $reply = PubreadyCommentsActions::perform($this->client, 42, [
            'commentAction' => 'reply', 'commentId' => 'c-1', 'content' => 'my long answer',
        ], self::ACTOR);
        $this->assertSame(['commentId' => 'c-1', 'content' => 'my long answer', 'note' => ''], $reply['keep']);

        $resolve = PubreadyCommentsActions::perform($this->client, 42, [
            'commentAction' => 'resolve', 'commentId' => 'c-2', 'note' => 'my note',
        ], self::ACTOR);
        $this->assertSame(['commentId' => 'c-2', 'content' => '', 'note' => 'my note'], $resolve['keep']);
    }

    // --- editors' e-mail after an author action (comment-mails contract §3) ---

    private function notifier(array &$calls, $throw = false)
    {
        return function ($action) use (&$calls, $throw) {
            $calls[] = $action;
            if ($throw) {
                throw new RuntimeException('mail server down');
            }
        };
    }

    private function answer($notifyEditors)
    {
        return ['ok' => true, 'status' => 200, 'data' => ['comment' => [], 'notifyEditors' => $notifyEditors], 'error' => null];
    }

    public function testAnAuthorActionWithNotifyEditorsTrueNotifiesWithTheActionWord(): void
    {
        $this->client->next = $this->answer(true);
        $cases = [
            'reply' => ['commentAction' => 'reply', 'commentId' => 'c-1', 'content' => 'x'],
            'resolve' => ['commentAction' => 'resolve', 'commentId' => 'c-1', 'note' => ''],
            'reopen' => ['commentAction' => 'reopen', 'commentId' => 'c-1'],
        ];
        $calls = [];
        foreach ($cases as $input) {
            $result = PubreadyCommentsActions::perform($this->client, 42, $input, self::ACTOR, $this->notifier($calls));
            $this->assertTrue($result['ok']);
        }
        $this->assertSame(['replied', 'resolved', 'reopened'], $calls);
    }

    public function testNoNotificationUnlessNotifyEditorsIsExactlyTrue(): void
    {
        foreach ([false, null, 1, 'true'] as $value) {
            $this->client->next = $this->answer($value);
            $calls = [];
            PubreadyCommentsActions::perform($this->client, 42, [
                'commentAction' => 'reply', 'commentId' => 'c-1', 'content' => 'x',
            ], self::ACTOR, $this->notifier($calls));
            $this->assertSame([], $calls, var_export($value, true));
        }
        $this->client->next = ['ok' => true, 'status' => 200, 'data' => ['comment' => []], 'error' => null];
        $calls = [];
        PubreadyCommentsActions::perform($this->client, 42, [
            'commentAction' => 'reply', 'commentId' => 'c-1', 'content' => 'x',
        ], self::ACTOR, $this->notifier($calls));
        $this->assertSame([], $calls, 'field missing');
    }

    public function testAnEditorActionNeverNotifiesEvenWhenPubreadySaysTrue(): void
    {
        $this->client->next = $this->answer(true);
        $calls = [];
        $editor = ['ojsUserId' => 3, 'name' => 'Petra Weber', 'role' => 'editor'];
        $result = PubreadyCommentsActions::perform($this->client, 42, [
            'commentAction' => 'reply', 'commentId' => 'c-1', 'content' => 'x',
        ], $editor, $this->notifier($calls));
        $this->assertTrue($result['ok']);
        $this->assertSame([], $calls);
    }

    public function testAFailedActionNeverNotifies(): void
    {
        $this->client->next = ['ok' => false, 'status' => 409, 'data' => ['notifyEditors' => true], 'error' => 'comment_not_open'];
        $calls = [];
        PubreadyCommentsActions::perform($this->client, 42, [
            'commentAction' => 'resolve', 'commentId' => 'c-1',
        ], self::ACTOR, $this->notifier($calls));
        $this->assertSame([], $calls);
    }

    public function testAMailFailureNeverFailsTheAuthorsAction(): void
    {
        $this->client->next = $this->answer(true);
        $calls = [];
        $result = PubreadyCommentsActions::perform($this->client, 42, [
            'commentAction' => 'reply', 'commentId' => 'c-1', 'content' => 'x',
        ], self::ACTOR, $this->notifier($calls, true));
        $this->assertSame(['replied'], $calls);
        $this->assertTrue($result['ok']);
        $this->assertNull($result['messageKey']);
    }
}
