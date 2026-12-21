<?php

use APP\plugins\generic\xmlEditor\PubreadyCommentsClient;
use APP\plugins\generic\xmlEditor\PubreadyCommentsController;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyTransport.php';
require_once dirname(__FILE__) . '/../PubreadyActor.php';
require_once dirname(__FILE__) . '/../PubreadyResult.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsClient.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsView.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsController.php';
require_once dirname(__FILE__) . '/support/RecordingPubreadyTransport.php';

/**
 * The editors' e-mail after an author's reply/resolve/reopen: sent only when
 * pubReady answers notifyEditors === true AND the actor sent was an author;
 * a failing mailer never fails the author's action.
 */
class PubreadyCommentsNotifyEditorsTest extends TestCase
{
    private const SECRET = 'B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ';

    /** @var list<string> */
    private array $notified = [];
    /** @var list<string> */
    private array $logged = [];

    private function controller(RecordingPubreadyTransport $transport, string $role, ?\Closure $notify = null): PubreadyCommentsController
    {
        return new PubreadyCommentsController(
            new PubreadyCommentsClient('https://pubready.example', 'jrnl-1', self::SECRET, $transport),
            fn (): ?string => $role,
            17,
            'Jana Novak',
            function (string $line): void {
                $this->logged[] = $line;
            },
            $notify ?? function (string $activity): void {
                $this->notified[] = $activity;
            }
        );
    }

    private static function answer(int $status, $notifyEditors): RecordingPubreadyTransport
    {
        $body = ['comment' => ['id' => 'c1']];
        if ($notifyEditors !== null) {
            $body['notifyEditors'] = $notifyEditors;
        }
        return new RecordingPubreadyTransport($status, json_encode($body));
    }

    public function testAnAuthorsActionWithNotifyEditorsTrueTellsTheEditors(): void
    {
        $this->assertSame('done', $this->controller(self::answer(201, true), 'author')->act(42, 'reply', 'c1', 'Hi')['state']);
        $this->assertSame('done', $this->controller(self::answer(200, true), 'author')->act(42, 'resolve', 'c1', '')['state']);
        $this->assertSame('done', $this->controller(self::answer(200, true), 'author')->act(42, 'reopen', 'c1', '')['state']);

        $this->assertSame(['replied', 'resolved', 'reopened'], $this->notified);
    }

    public function testNotifyEditorsFalseOrMissingOrNotABooleanSendsNothing(): void
    {
        $this->controller(self::answer(201, false), 'author')->act(42, 'reply', 'c1', 'Hi');
        $this->controller(self::answer(201, null), 'author')->act(42, 'reply', 'c1', 'Hi');
        $this->controller(self::answer(201, 'true'), 'author')->act(42, 'reply', 'c1', 'Hi');
        $this->controller(self::answer(201, 1), 'author')->act(42, 'reply', 'c1', 'Hi');

        $this->assertSame([], $this->notified);
    }

    public function testAnEditorsActionNeverTellsTheEditorsEvenIfPubreadySaysTrue(): void
    {
        $result = $this->controller(self::answer(201, true), 'editor')->act(42, 'reply', 'c1', 'Hi');

        $this->assertSame('done', $result['state']);
        $this->assertSame([], $this->notified);
    }

    public function testAFailedActionSendsNothing(): void
    {
        $this->controller(new RecordingPubreadyTransport(409, '{"error":"comment_not_open","notifyEditors":true}'), 'author')->act(42, 'resolve', 'c1', '');

        $this->assertSame([], $this->notified);
    }

    public function testAMailerThatThrowsDoesNotFailTheAuthorsAction(): void
    {
        $c = $this->controller(self::answer(201, true), 'author', function (string $activity): void {
            throw new \RuntimeException('smtp down for someone@example.org');
        });

        $result = $c->act(42, 'reply', 'c1', 'Hi');

        $this->assertSame(['state' => 'done', 'messageKey' => null], $result);
        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('42', $this->logged[0]);
        $this->assertStringContainsString('RuntimeException', $this->logged[0]);
        $this->assertStringNotContainsString('someone@example.org', $this->logged[0]);
    }

    public function testWithoutANotifierTheActionWorksAsBefore(): void
    {
        $c = new PubreadyCommentsController(
            new PubreadyCommentsClient('https://pubready.example', 'jrnl-1', self::SECRET, self::answer(201, true)),
            fn (): ?string => 'author',
            17,
            'Jana Novak'
        );

        $this->assertSame('done', $c->act(42, 'reply', 'c1', 'Hi')['state']);
    }
}
