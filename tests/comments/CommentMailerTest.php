<?php

/**
 * @file plugins/generic/xmlEditor/tests/comments/CommentMailerTest.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * CommentMailer's decisions with the OJS glue (stage assignments, user
 * lookup, sending) replaced by an in-memory double.
 */

use APP\plugins\generic\xmlEditor\comments\CommentMailer;
use APP\plugins\generic\xmlEditor\comments\CommentMailRules;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../comments/CommentMailRules.php';
require_once __DIR__ . '/../../comments/CommentMailer.php';

final class FakeCommentUser
{
    public function __construct(public int $id, public bool $disabled = false, public string $email = '')
    {
    }
    public function getId(): int
    {
        return $this->id;
    }
    public function getDisabled(): bool
    {
        return $this->disabled;
    }
    public function getEmail(): string
    {
        return $this->email;
    }
}

final class FakeCommentSubmission
{
    public function __construct(public int $id = 42)
    {
    }
    public function getId(): int
    {
        return $this->id;
    }
}

final class InMemoryCommentMailer extends CommentMailer
{
    /** @var array<string, int[]> role-id list (joined) => user ids */
    public array $assignments = [];
    /** @var array<int, ?FakeCommentUser> */
    public array $users = [];
    /** @var array<int, true> user ids whose send throws */
    public array $failFor = [];
    public bool $lookupThrows = false;
    /** @var array<int, array{string, int, int, array}> */
    public array $sent = [];
    /** @var string[] */
    public array $logged = [];
    /** @var int[][] */
    public array $askedRoles = [];

    protected function assignedUserIds(int $submissionId, array $roleIds): array
    {
        if ($this->lookupThrows) {
            throw new RuntimeException('SQLSTATE[HY000] secret-db-host jana@example.org');
        }
        $this->askedRoles[] = $roleIds;
        return $this->assignments[implode(',', $roleIds)] ?? [];
    }

    protected function loadUser(int $userId): ?object
    {
        return $this->users[$userId] ?? null;
    }

    protected function actionLabel(string $action, object $submission): string
    {
        return ['replied' => 'replied to', 'resolved' => 'resolved', 'reopened' => 'reopened'][$action];
    }

    protected function sendOne(string $templateKey, object $submission, object $recipient, array $variables): void
    {
        if (isset($this->failFor[$recipient->getId()])) {
            throw new RuntimeException('Expected response code 250 but got 550 for jana@example.org');
        }
        $this->sent[] = [$templateKey, $submission->getId(), $recipient->getId(), $variables];
    }

    protected function logFailure(string $message): void
    {
        $this->logged[] = $message;
    }
}

final class CommentMailerTest extends TestCase
{
    private function mailer(): InMemoryCommentMailer
    {
        $mailer = new InMemoryCommentMailer(fn (object $submission) => 'https://j.example/index.php/j/xmlEditor/comments/' . $submission->getId());
        $mailer->users = [
            3 => new FakeCommentUser(3, false, 'jana@example.org'),
            4 => new FakeCommentUser(4, true, 'off@example.org'),
            5 => new FakeCommentUser(5, false, 'petra@example.org'),
            8 => new FakeCommentUser(8, false, 'ed@example.org'),
            9 => new FakeCommentUser(9, false, 'ed2@example.org'),
        ];
        $mailer->assignments = [
            implode(',', CommentMailRules::AUTHOR_RECIPIENT_ROLES) => [3, 4, 3, 5, 77],
            implode(',', CommentMailRules::EDITOR_RECIPIENT_ROLES) => [8, 9, 8],
        ];
        return $mailer;
    }

    public function testTemplateKeys(): void
    {
        $this->assertSame('XMLEDITOR_COMMENTS_SHARED', CommentMailer::TEMPLATE_SHARED);
        $this->assertSame('XMLEDITOR_COMMENTS_AUTHOR_ACTION', CommentMailer::TEMPLATE_AUTHOR_ACTION);
    }

    public function testRecipientsForSharedAreAssignedAuthorsDeduplicatedWithoutDisabledOrMissing(): void
    {
        $mailer = $this->mailer();
        $ids = array_map(fn ($u) => $u->getId(), $mailer->recipientsForShared(new FakeCommentSubmission()));
        $this->assertSame([3, 5], $ids);
        $this->assertSame([CommentMailRules::AUTHOR_RECIPIENT_ROLES], $mailer->askedRoles);
    }

    public function testRecipientsForAuthorActionAreAssignedEditorsOnly(): void
    {
        $mailer = $this->mailer();
        $ids = array_map(fn ($u) => $u->getId(), $mailer->recipientsForAuthorAction(new FakeCommentSubmission()));
        $this->assertSame([8, 9], $ids);
        $this->assertSame([CommentMailRules::EDITOR_RECIPIENT_ROLES], $mailer->askedRoles);
    }

    public function testNoAssignedEditorMeansNobodyIsMailed(): void
    {
        $mailer = $this->mailer();
        $mailer->assignments[implode(',', CommentMailRules::EDITOR_RECIPIENT_ROLES)] = [];
        $this->assertSame([], $mailer->recipientsForAuthorAction(new FakeCommentSubmission()));
        $this->assertSame(0, $mailer->notifyEditorsAuthorAction(new FakeCommentSubmission(), 'Jana', 'replied'));
        $this->assertSame([], $mailer->sent);
        // Only stage-assignment lookups for editor roles ran: no context-wide fallback.
        $this->assertSame([CommentMailRules::EDITOR_RECIPIENT_ROLES, CommentMailRules::EDITOR_RECIPIENT_ROLES], $mailer->askedRoles);
    }

    public function testNotifyAuthorsSharedSendsOneMailPerAuthor(): void
    {
        $mailer = $this->mailer();
        $this->assertSame(2, $mailer->notifyAuthorsShared(new FakeCommentSubmission(42), 3));
        $vars = ['commentCount' => '3', 'commentsUrl' => 'https://j.example/index.php/j/xmlEditor/comments/42'];
        $this->assertSame([
            ['XMLEDITOR_COMMENTS_SHARED', 42, 3, $vars],
            ['XMLEDITOR_COMMENTS_SHARED', 42, 5, $vars],
        ], $mailer->sent);
        $this->assertSame([], $mailer->logged);
    }

    public function testNotifyAuthorsSharedRefusesACountOutOfRange(): void
    {
        foreach ([0, -1, 501] as $count) {
            $mailer = $this->mailer();
            $this->assertSame(0, $mailer->notifyAuthorsShared(new FakeCommentSubmission(), $count));
            $this->assertSame([], $mailer->sent);
            $this->assertCount(1, $mailer->logged);
        }
    }

    public function testNotifyEditorsAuthorActionSendsEscapedValues(): void
    {
        $mailer = $this->mailer();
        $this->assertSame(2, $mailer->notifyEditorsAuthorAction(new FakeCommentSubmission(42), 'Anna "Ann" <O\'Brien>', 'resolved'));
        $this->assertSame('XMLEDITOR_COMMENTS_AUTHOR_ACTION', $mailer->sent[0][0]);
        $this->assertSame([8, 9], array_map(fn ($s) => $s[2], $mailer->sent));
        $this->assertSame([
            'commentActorName' => 'Anna &quot;Ann&quot; &lt;O&apos;Brien&gt;',
            'commentAction' => 'resolved',
            'commentsUrl' => 'https://j.example/index.php/j/xmlEditor/comments/42',
        ], $mailer->sent[0][3]);
    }

    public function testNotifyEditorsAuthorActionRefusesAnUnknownAction(): void
    {
        $mailer = $this->mailer();
        $this->assertSame(0, $mailer->notifyEditorsAuthorAction(new FakeCommentSubmission(), 'Jana', 'deleted'));
        $this->assertSame([], $mailer->sent);
        $this->assertSame([], $mailer->askedRoles);
        $this->assertCount(1, $mailer->logged);
    }

    public function testOneFailedSendDoesNotStopTheOthersAndLeaksNothing(): void
    {
        $mailer = $this->mailer();
        $mailer->failFor = [3 => true];
        $this->assertSame(1, $mailer->notifyAuthorsShared(new FakeCommentSubmission(42), 2));
        $this->assertSame([5], array_map(fn ($s) => $s[2], $mailer->sent));
        $this->assertCount(1, $mailer->logged);
        $this->assertStringContainsString('42', $mailer->logged[0]);
        $this->assertStringNotContainsString('@', $mailer->logged[0]);
        $this->assertStringNotContainsString('550', $mailer->logged[0]);
    }

    public function testALookupFailureNeverReachesTheCaller(): void
    {
        $mailer = $this->mailer();
        $mailer->lookupThrows = true;
        $this->assertSame(0, $mailer->notifyAuthorsShared(new FakeCommentSubmission(42), 1));
        $this->assertSame(0, $mailer->notifyEditorsAuthorAction(new FakeCommentSubmission(42), 'Jana', 'replied'));
        $this->assertCount(2, $mailer->logged);
        foreach ($mailer->logged as $line) {
            $this->assertStringNotContainsString('@', $line);
            $this->assertStringNotContainsString('secret-db-host', $line);
        }
    }

    public function testPublicSignaturesTheOtherBranchCallsStayFixed(): void
    {
        $method = new ReflectionMethod(CommentMailer::class, 'notifyEditorsAuthorAction');
        $params = array_map(fn (ReflectionParameter $p) => [$p->getName(), (string) $p->getType()], $method->getParameters());
        $this->assertSame([['submission', 'object'], ['actorName', 'string'], ['action', 'string']], $params);
        $this->assertSame('int', (string) $method->getReturnType());

        $method = new ReflectionMethod(CommentMailer::class, 'notifyAuthorsShared');
        $params = array_map(fn (ReflectionParameter $p) => [$p->getName(), (string) $p->getType()], $method->getParameters());
        $this->assertSame([['submission', 'object'], ['count', 'int']], $params);
        $this->assertSame('int', (string) $method->getReturnType());
    }

    public function testDefaultLoggerWritesToTheErrorLog(): void
    {
        // The real logger (not the double) must go to error_log.
        $source = (string) file_get_contents(__DIR__ . '/../../comments/CommentMailer.php');
        $this->assertMatchesRegularExpression('/function logFailure\(string \$message\): void\s*\{\s*error_log\(/', $source);
    }
}
