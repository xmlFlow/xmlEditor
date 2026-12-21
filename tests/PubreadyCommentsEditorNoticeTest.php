<?php

use APP\plugins\generic\xmlEditor\CommentMailer;
use APP\plugins\generic\xmlEditor\PubreadyCommentsEditorNotice;
use APP\plugins\generic\xmlEditor\PubreadyCommentsEntry;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../CommentMailRules.php';
require_once dirname(__FILE__) . '/../CommentMailer.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsEntry.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsEditorNotice.php';

/** Records the calls the reply/resolve/reopen proxy makes; never touches OJS. */
class RecordingCommentMailer extends CommentMailer
{
    /** @var array<int, array{submission:object, actorName:string, action:string}> */
    public array $calls = [];
    public bool $throw = false;

    public function __construct()
    {
    }

    public function notifyEditorsAuthorAction(object $submission, string $actorName, string $action): int
    {
        $this->calls[] = ['submission' => $submission, 'actorName' => $actorName, 'action' => $action];
        if ($this->throw) {
            throw new RuntimeException('SMTP refused editor@example.org');
        }
        return 1;
    }
}

/**
 * The editors' e-mail after an author's reply / resolve / reopen
 * (ojs-comment-mails contract §3): only when pubReady answered
 * notifyEditors === true AND the plugin signed the actor as an author; a
 * mail failure never fails the author's action.
 */
class PubreadyCommentsEditorNoticeTest extends TestCase
{
    private RecordingCommentMailer $mailer;
    private object $submission;
    /** @var string[] */
    private array $logged = [];

    protected function setUp(): void
    {
        $this->mailer = new RecordingCommentMailer();
        $this->submission = new class () {
            public function getId(): int
            {
                return 42;
            }
        };
        $this->logged = [];
    }

    private static function ok(mixed $notifyEditors): array
    {
        $data = ['comment' => ['id' => 'c1', 'status' => 'open']];
        if ($notifyEditors !== 'absent') {
            $data['notifyEditors'] = $notifyEditors;
        }
        return ['ok' => true, 'status' => 200, 'data' => $data, 'error' => null];
    }

    private static function actor(string $role): array
    {
        return ['ojsUserId' => 17, 'name' => 'Jana Novák', 'role' => $role];
    }

    private function notice(array $result, array $actor, string $action): bool
    {
        return PubreadyCommentsEditorNotice::afterAction(
            $result,
            $actor,
            $action,
            $this->submission,
            $this->mailer,
            function (string $line) {
                $this->logged[] = $line;
            }
        );
    }

    public static function actions(): array
    {
        return [
            'reply' => ['reply', 'replied'],
            'resolve' => ['resolve', 'resolved'],
            'reopen' => ['reopen', 'reopened'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('actions')]
    public function testAuthorWithNotifyEditorsTrueMailsTheEditors(string $action, string $verb): void
    {
        $this->assertTrue($this->notice(self::ok(true), self::actor('author'), $action));
        $this->assertCount(1, $this->mailer->calls);
        $this->assertSame($this->submission, $this->mailer->calls[0]['submission']);
        $this->assertSame('Jana Novák', $this->mailer->calls[0]['actorName']);
        $this->assertSame($verb, $this->mailer->calls[0]['action']);
    }

    public function testNotifyEditorsFalseSendsNothing(): void
    {
        $this->assertFalse($this->notice(self::ok(false), self::actor('author'), 'reply'));
        $this->assertSame([], $this->mailer->calls);
    }

    /** Only a JSON true counts; a truthy string or 1 does not. */
    public function testNotifyEditorsMustBeTheBooleanTrue(): void
    {
        foreach (['absent', null, 1, 'true', 'yes', [true]] as $value) {
            $this->assertFalse($this->notice(self::ok($value), self::actor('author'), 'reply'));
        }
        $this->assertSame([], $this->mailer->calls);
    }

    /** pubReady only answers true for authors; the plugin checks again. */
    public function testAnEditorNeverMailsTheEditorsEvenIfPubreadySaysTrue(): void
    {
        foreach (['reply', 'resolve', 'reopen'] as $action) {
            $this->assertFalse($this->notice(self::ok(true), self::actor('editor'), $action));
        }
        $this->assertSame([], $this->mailer->calls);
    }

    public function testAFailedActionSendsNothing(): void
    {
        $failed = ['ok' => false, 'status' => 409, 'data' => null, 'error' => 'comment_not_open'];
        $this->assertFalse($this->notice($failed, self::actor('author'), 'resolve'));
        $this->assertSame([], $this->mailer->calls);
    }

    public function testAnUnknownActionSendsNothing(): void
    {
        $this->assertFalse($this->notice(self::ok(true), self::actor('author'), 'delete'));
        $this->assertSame([], $this->mailer->calls);
    }

    /** The author's action already succeeded; a mail failure is logged without text or address. */
    public function testAMailerExceptionNeverReachesTheCaller(): void
    {
        $this->mailer->throw = true;
        $this->assertTrue($this->notice(self::ok(true), self::actor('author'), 'reply'));
        $this->assertCount(1, $this->mailer->calls);
        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('42', $this->logged[0]);
        $this->assertStringContainsString('RuntimeException', $this->logged[0]);
        $this->assertStringNotContainsString('@', $this->logged[0]);
        $this->assertStringNotContainsString('Jana', $this->logged[0]);
    }

    /** Even a submission whose getId() throws cannot turn a mail failure into a failed action. */
    public function testAMailFailureOnABrokenSubmissionIsStillOnlyLogged(): void
    {
        $this->mailer->throw = true;
        $this->submission = new class () {
            public function getId(): int
            {
                throw new LogicException('no id for x@example.org');
            }
        };
        $this->assertTrue($this->notice(self::ok(true), self::actor('author'), 'resolve'));
        $this->assertSame(["xmlEditor: editors' comment e-mail failed for submission 0 (RuntimeException)"], $this->logged);
    }

    public function testShouldNotifyNeedsASuccessfulResultWithData(): void
    {
        $author = self::actor('author');
        $this->assertTrue(PubreadyCommentsEditorNotice::shouldNotify(self::ok(true), $author));
        $this->assertFalse(PubreadyCommentsEditorNotice::shouldNotify(['ok' => 1, 'data' => ['notifyEditors' => true]], $author));
        $this->assertFalse(PubreadyCommentsEditorNotice::shouldNotify(['ok' => true, 'data' => null], $author));
        $this->assertFalse(PubreadyCommentsEditorNotice::shouldNotify(['ok' => true, 'data' => 'notifyEditors'], $author));
        $this->assertFalse(PubreadyCommentsEditorNotice::shouldNotify([], $author));
        $this->assertFalse(PubreadyCommentsEditorNotice::shouldNotify(self::ok(true), []));
        $this->assertFalse(PubreadyCommentsEditorNotice::shouldNotify(self::ok(true), ['role' => 'Author']));
    }

    /** A successful action that mails nobody logs nothing either. */
    public function testNoMailMeansNoLogLine(): void
    {
        $this->notice(self::ok(false), self::actor('author'), 'reply');
        $this->notice(self::ok(true), self::actor('editor'), 'reply');
        $this->assertSame([], $this->logged);
    }

    /** The proxy itself wires the notice after a successful action, inside the handler. */
    public function testTheCommentsPageHandlerCallsTheNoticeAfterTheAction(): void
    {
        $handler = file_get_contents(dirname(__FILE__) . '/../controllers/PubreadyCommentsHandler.php');
        $this->assertStringContainsString('PubreadyCommentsEditorNotice::afterAction(', $handler);
        $this->assertStringContainsString('new CommentMailer($this->plugin)', $handler);
        $action = strpos($handler, "'reopen' => \$client->reopen(");
        $notice = strpos($handler, 'PubreadyCommentsEditorNotice::afterAction(');
        $this->assertNotFalse($action);
        $this->assertGreaterThan($action, $notice, 'the notice runs after pubReady has answered');
    }

    /** The mail links the page the plugin actually routes (one source for page + op). */
    public function testTheMailLinkUsesTheRoutedCommentsPage(): void
    {
        $this->assertSame('xmlEditor', PubreadyCommentsEntry::PAGE);
        $this->assertSame('pubreadyComments', PubreadyCommentsEntry::OP);

        $plugin = file_get_contents(dirname(__FILE__) . '/../XmlEditorPlugin.php');
        $this->assertStringContainsString("case 'xmlEditor/pubreadyComments':", $plugin);

        $mailer = file_get_contents(dirname(__FILE__) . '/../CommentMailer.php');
        preg_match('/function commentsUrl\(.*?\n    }/s', $mailer, $m);
        $this->assertNotEmpty($m);
        $this->assertStringContainsString('PubreadyCommentsEntry::PAGE', $m[0]);
        $this->assertStringContainsString('PubreadyCommentsEntry::OP', $m[0]);
        $this->assertStringNotContainsString("'comments'", $m[0]);
    }
}
