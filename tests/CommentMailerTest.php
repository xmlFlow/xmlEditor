<?php

use APP\plugins\generic\xmlEditor\CommentMailer;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../CommentMailRules.php';
require_once dirname(__FILE__) . '/../CommentMailer.php';

/**
 * CommentMailer's OJS glue (stage assignments, users, Mail::send, the e-mail
 * log) sits in small protected methods; this fake replaces exactly those, so
 * the selection, counting and never-throw behaviour run without OJS.
 */
class FakeCommentMailer extends CommentMailer
{
    /** @var array<int, array{userId:int, roleId:int}> */
    public array $rows = [];
    /** @var array<int, object> */
    public array $users = [];
    /** @var int[] user ids whose delivery throws */
    public array $failFor = [];
    public bool $rowsThrow = false;
    /** @var array<int, array{template:string, userId:int, variables:array}> */
    public array $sent = [];
    /** @var string[] */
    public array $logged = [];

    public function __construct()
    {
    }

    protected function stageAssignmentRows(int $submissionId): array
    {
        if ($this->rowsThrow) {
            throw new RuntimeException('db down for a@example.org');
        }
        return $this->rows;
    }

    protected function loadUsers(array $userIds): array
    {
        return array_values(array_filter(array_map(fn ($id) => $this->users[$id] ?? null, $userIds)));
    }

    protected function commentsUrl(object $submission): string
    {
        return 'https://ojs.example/j/xmlEditor/pubreadyComments/' . $submission->getId();
    }

    protected function translate(object $submission, string $key): string
    {
        return '[' . $key . ']';
    }

    protected function deliver(object $submission, string $templateKey, object $recipient, array $variables): void
    {
        if (in_array($recipient->getId(), $this->failFor, true)) {
            throw new RuntimeException('SMTP refused ' . $recipient->getEmail());
        }
        $this->sent[] = ['template' => $templateKey, 'userId' => $recipient->getId(), 'variables' => $variables];
    }

    protected function logError(string $message): void
    {
        $this->logged[] = $message;
    }
}

class CommentMailerTest extends TestCase
{
    private FakeCommentMailer $mailer;
    private object $submission;

    protected function setUp(): void
    {
        $this->mailer = new FakeCommentMailer();
        $this->mailer->rows = [
            ['userId' => 1, 'roleId' => 0x10000],
            ['userId' => 2, 'roleId' => 0x10000],
            ['userId' => 1, 'roleId' => 0x10000],
            ['userId' => 3, 'roleId' => 0x11],
            ['userId' => 4, 'roleId' => 0x10],
            ['userId' => 5, 'roleId' => 0x1001],
            ['userId' => 6, 'roleId' => 0x10000],
        ];
        $this->mailer->users = [
            1 => $this->user(1, 'a1@example.org'),
            2 => $this->user(2, 'a2@example.org'),
            3 => $this->user(3, 'e3@example.org'),
            4 => $this->user(4, 'e4@example.org'),
            5 => $this->user(5, 'as5@example.org'),
            6 => $this->user(6, 'a6@example.org', disabled: true),
        ];
        $this->submission = new class () {
            public function getId(): int
            {
                return 42;
            }
        };
    }

    public function testSharedRecipientsAreTheAssignedEnabledAuthors(): void
    {
        $ids = array_map(fn ($u) => $u->getId(), $this->mailer->recipientsForShared($this->submission));
        $this->assertSame([1, 2], $ids);
    }

    public function testAuthorActionRecipientsAreTheAssignedEditorsOnly(): void
    {
        $ids = array_map(fn ($u) => $u->getId(), $this->mailer->recipientsForAuthorAction($this->submission));
        $this->assertSame([3, 4], $ids);
    }

    public function testNoAssignedEditorSendsNothing(): void
    {
        $this->mailer->rows = [['userId' => 1, 'roleId' => 0x10000]];
        $this->assertSame([], $this->mailer->recipientsForAuthorAction($this->submission));
        $this->assertSame(0, $this->mailer->notifyEditorsAuthorAction($this->submission, 'Jana', 'replied'));
        $this->assertSame([], $this->mailer->sent);
    }

    public function testNotifyAuthorsSharedSendsOneMailPerAuthor(): void
    {
        $this->assertSame(2, $this->mailer->notifyAuthorsShared($this->submission, 3));
        $this->assertSame([1, 2], array_column($this->mailer->sent, 'userId'));
        foreach ($this->mailer->sent as $mail) {
            $this->assertSame(CommentMailer::TEMPLATE_SHARED, $mail['template']);
            $this->assertSame('3', $mail['variables']['commentCount']);
            $this->assertSame('https://ojs.example/j/xmlEditor/pubreadyComments/42', $mail['variables']['commentsUrl']);
        }
    }

    public function testNotifyAuthorsSharedRefusesAnOutOfRangeCount(): void
    {
        $this->assertSame(0, $this->mailer->notifyAuthorsShared($this->submission, 0));
        $this->assertSame(0, $this->mailer->notifyAuthorsShared($this->submission, 501));
        $this->assertSame([], $this->mailer->sent);
    }

    public function testNotifyEditorsCarriesTheEscapedActorAndTheTranslatedAction(): void
    {
        $this->assertSame(2, $this->mailer->notifyEditorsAuthorAction($this->submission, 'Jana <Novak>', 'resolved'));
        foreach ($this->mailer->sent as $mail) {
            $this->assertSame(CommentMailer::TEMPLATE_AUTHOR_ACTION, $mail['template']);
            $this->assertSame('Jana &lt;Novak&gt;', $mail['variables']['commentActorName']);
            $this->assertSame('[plugins.generic.xmlEditor.commentMail.action.resolved]', $mail['variables']['commentAction']);
        }
    }

    public function testNotifyEditorsRefusesAnUnknownAction(): void
    {
        $this->assertSame(0, $this->mailer->notifyEditorsAuthorAction($this->submission, 'Jana', 'deleted'));
        $this->assertSame([], $this->mailer->sent);
    }

    public function testAFailedMailIsCountedOutLoggedWithoutAddressAndTheRestStillGo(): void
    {
        $this->mailer->failFor = [1];
        $this->assertSame(1, $this->mailer->notifyAuthorsShared($this->submission, 2));
        $this->assertSame([2], array_column($this->mailer->sent, 'userId'));
        $this->assertCount(1, $this->mailer->logged);
        $this->assertStringContainsString('42', $this->mailer->logged[0]);
        $this->assertStringNotContainsString('@', $this->mailer->logged[0]);
    }

    public function testNeverThrowsIntoTheCaller(): void
    {
        $this->mailer->rowsThrow = true;
        $this->assertSame(0, $this->mailer->notifyAuthorsShared($this->submission, 2));
        $this->assertSame(0, $this->mailer->notifyEditorsAuthorAction($this->submission, 'Jana', 'replied'));
        $this->assertCount(2, $this->mailer->logged);
        foreach ($this->mailer->logged as $line) {
            $this->assertStringNotContainsString('@', $line);
        }
    }

    /** The real logError writes to the PHP error log; the line carries no address. */
    public function testTheDefaultLogWritesOneLineToThePhpErrorLog(): void
    {
        $mailer = new class () extends CommentMailer {
            public function __construct()
            {
            }
            protected function commentsUrl(object $submission): string
            {
                return 'https://ojs.example/j/xmlEditor/pubreadyComments/42';
            }
            protected function stageAssignmentRows(int $submissionId): array
            {
                throw new RuntimeException('db down for a@example.org');
            }
        };
        $log = tempnam(sys_get_temp_dir(), 'xpc');
        $previous = ini_set('error_log', $log);
        try {
            $this->assertSame(0, $mailer->notifyAuthorsShared($this->submission, 1));
        } finally {
            ini_set('error_log', (string) $previous);
        }
        $written = (string) file_get_contents($log);
        unlink($log);
        $this->assertStringContainsString('xmlEditor CommentMailer: XMLEDITOR_COMMENTS_SHARED for submission 42 failed (RuntimeException)', $written);
        $this->assertStringNotContainsString('@', $written);
    }

    public function testASubmissionWhoseIdCannotBeReadIsLoggedAsZero(): void
    {
        $this->mailer->rowsThrow = true;
        $broken = new class () {
            public function getId(): int
            {
                throw new LogicException('x@example.org');
            }
        };
        $this->assertSame(0, $this->mailer->notifyEditorsAuthorAction($broken, 'Jana', 'replied'));
        $this->assertSame(['xmlEditor CommentMailer: XMLEDITOR_COMMENTS_AUTHOR_ACTION for submission 0 failed (LogicException)'], $this->mailer->logged);
    }

    /** contract: assistants, reviewers and unassigned journal editors are never mailed. */
    public function testOnlyAssignedManagersAndSectionEditorsHearOfAnAuthorAction(): void
    {
        $this->mailer->rows = [
            ['userId' => 1, 'roleId' => 0x10000],
            ['userId' => 5, 'roleId' => 0x1001],
            ['userId' => 7, 'roleId' => 0x1000],
        ];
        $this->mailer->users[7] = $this->user(7, 'rev@example.org');
        $this->assertSame(0, $this->mailer->notifyEditorsAuthorAction($this->submission, 'Jana', 'replied'));
        $this->assertSame([], $this->mailer->sent);

        $this->mailer->rows[] = ['userId' => 4, 'roleId' => 0x10];
        $this->assertSame(1, $this->mailer->notifyEditorsAuthorAction($this->submission, 'Jana', 'reopened'));
        $this->assertSame([4], array_column($this->mailer->sent, 'userId'));
    }

    public function testNoAssignedAuthorSendsNoSharedMail(): void
    {
        $this->mailer->rows = [['userId' => 3, 'roleId' => 0x11], ['userId' => 4, 'roleId' => 0x10]];
        $this->assertSame(0, $this->mailer->notifyAuthorsShared($this->submission, 2));
        $this->assertSame([], $this->mailer->sent);
    }

    /** A blank actor name gets the translated "an author", never an empty greeting. */
    public function testABlankActorNameFallsBackToAnAuthor(): void
    {
        $this->assertSame(2, $this->mailer->notifyEditorsAuthorAction($this->submission, " \r\n ", 'reopened'));
        $this->assertSame('[plugins.generic.xmlEditor.commentMail.anAuthor]', $this->mailer->sent[0]['variables']['commentActorName']);
        $this->assertSame('[plugins.generic.xmlEditor.commentMail.action.reopened]', $this->mailer->sent[0]['variables']['commentAction']);
    }

    public function testEveryRecipientFailingSendsZeroAndLogsEach(): void
    {
        $this->mailer->failFor = [3, 4];
        $this->assertSame(0, $this->mailer->notifyEditorsAuthorAction($this->submission, 'Jana', 'replied'));
        $this->assertCount(2, $this->mailer->logged);
        foreach ($this->mailer->logged as $line) {
            $this->assertStringNotContainsString('@', $line);
            $this->assertStringNotContainsString('Jana', $line);
        }
    }

    public function testPublicSignaturesStayAsTheReplyProxyExpects(): void
    {
        $method = new ReflectionMethod(CommentMailer::class, 'notifyEditorsAuthorAction');
        $params = array_map(fn ($p) => [$p->getName(), (string) $p->getType()], $method->getParameters());
        $this->assertSame([['submission', 'object'], ['actorName', 'string'], ['action', 'string']], $params);
        $this->assertSame('int', (string) $method->getReturnType());

        $method = new ReflectionMethod(CommentMailer::class, 'notifyAuthorsShared');
        $params = array_map(fn ($p) => [$p->getName(), (string) $p->getType()], $method->getParameters());
        $this->assertSame([['submission', 'object'], ['count', 'int']], $params);
        $this->assertSame('int', (string) $method->getReturnType());
    }

    private function user(int $id, string $email, bool $disabled = false): object
    {
        return new class ($id, $email, $disabled) {
            public function __construct(private int $id, private string $email, private bool $disabled)
            {
            }
            public function getId(): int
            {
                return $this->id;
            }
            public function getEmail(): string
            {
                return $this->email;
            }
            public function getDisabled(): bool
            {
                return $this->disabled;
            }
        };
    }
}
