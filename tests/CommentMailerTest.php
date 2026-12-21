<?php

namespace APP\plugins\generic\xmlEditor\tests;

use APP\plugins\generic\xmlEditor\CommentMailer;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../CommentMailer.php';

/** A user as OJS hands it over: id, e-mail, disabled flag. */
class FakeUser
{
    public function __construct(private int $id, private string $email, private bool $disabled = false)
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
}

class FakeSubmission
{
    public function __construct(private int $id, private int $contextId = 1)
    {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getData(string $key)
    {
        return $key === 'contextId' ? $this->contextId : null;
    }
}

/** CommentMailer with the OJS glue replaced by in-memory fakes. */
class TestableCommentMailer extends CommentMailer
{
    /** @var array<int, object> stage assignment rows (user_id, role_id) */
    public array $rows = [];
    /** @var array<int, FakeUser> */
    public array $users = [];
    public array $sent = [];
    public array $failFor = [];
    public bool $rowsThrow = false;

    protected function stageAssignmentRows(int $submissionId): iterable
    {
        if ($this->rowsThrow) {
            throw new \RuntimeException('database is gone');
        }
        return $this->rows;
    }

    protected function findUser(int $userId): ?object
    {
        return $this->users[$userId] ?? null;
    }

    protected function mailLocale(object $submission): string
    {
        return 'en';
    }

    protected function translate(string $key, string $locale): string
    {
        return '[' . $locale . ':' . $key . ']';
    }

    protected function commentsUrl(object $submission): string
    {
        return 'https://ojs.example.org/index.php/j/xmlEditor/comments/' . $submission->getId() . '?a=1&b=2';
    }

    protected function deliver(string $templateKey, object $submission, object $recipient, array $variables, int $eventType): void
    {
        if (in_array($recipient->getId(), $this->failFor, true)) {
            throw new \RuntimeException('SMTP refused ' . $recipient->getEmail());
        }
        $this->sent[] = [
            'template' => $templateKey,
            'to' => $recipient->getId(),
            'variables' => $variables,
            'eventType' => $eventType,
        ];
    }
}

class CommentMailerTest extends TestCase
{
    private const AUTHOR = 65536;
    private const MANAGER = 16;
    private const SUB_EDITOR = 17;
    private const ASSISTANT = 4097;
    private const REVIEWER = 4096;

    private string $logFile;
    private string|false $previousLog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logFile = tempnam(sys_get_temp_dir(), 'xmle-log');
        $this->previousLog = ini_set('error_log', $this->logFile);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->previousLog);
        @unlink($this->logFile);
        parent::tearDown();
    }

    /**
     * PHPUnit 12 points error_log at its own capture right before the test
     * method runs (after setUp), so a test that reads the log sets it here.
     */
    private function captureErrorLog(): void
    {
        ini_set('error_log', $this->logFile);
    }

    private static function row(int $userId, int $roleId): object
    {
        return (object) ['user_id' => $userId, 'role_id' => $roleId];
    }

    private function mailer(): TestableCommentMailer
    {
        $mailer = new TestableCommentMailer();
        $mailer->rows = [
            self::row(1, self::AUTHOR),
            self::row(1, self::AUTHOR), // assigned in two stages
            self::row(2, self::AUTHOR),
            self::row(3, self::AUTHOR), // disabled account
            self::row(10, self::SUB_EDITOR),
            self::row(11, self::MANAGER),
            self::row(12, self::ASSISTANT),
            self::row(13, self::REVIEWER),
        ];
        $mailer->users = [
            1 => new FakeUser(1, 'author1@example.org'),
            2 => new FakeUser(2, 'author2@example.org'),
            3 => new FakeUser(3, 'gone@example.org', true),
            10 => new FakeUser(10, 'section@example.org'),
            11 => new FakeUser(11, 'manager@example.org'),
            12 => new FakeUser(12, 'assistant@example.org'),
            13 => new FakeUser(13, 'reviewer@example.org'),
        ];
        return $mailer;
    }

    private function ids(array $users): array
    {
        return array_map(fn ($user) => $user->getId(), $users);
    }

    // -- request body of POST submissions/{id}/comment-notice ---------------

    public function testValidNoticeIsAccepted(): void
    {
        $result = CommentMailer::validateNotice(['kind' => 'shared', 'count' => 3]);

        $this->assertTrue($result['ok']);
        $this->assertSame(['kind' => 'shared', 'count' => 3], $result['value']);
    }

    public function testCountBoundsAreInclusive(): void
    {
        $this->assertTrue(CommentMailer::validateNotice(['kind' => 'shared', 'count' => 1])['ok']);
        $this->assertTrue(CommentMailer::validateNotice(['kind' => 'shared', 'count' => 500])['ok']);
    }

    /** @dataProvider badCounts */
    #[\PHPUnit\Framework\Attributes\DataProvider('badCounts')]
    public function testBadCountIsRefused($count): void
    {
        $result = CommentMailer::validateNotice(['kind' => 'shared', 'count' => $count]);

        $this->assertFalse($result['ok']);
        $this->assertSame(400, $result['status']);
        $this->assertSame('invalid_count', $result['error']);
    }

    public static function badCounts(): array
    {
        return [
            'zero' => [0],
            'too many' => [501],
            'negative' => [-1],
            'numeric string' => ['3'],
            'float' => [3.0],
            'boolean' => [true],
            'null' => [null],
        ];
    }

    public function testMissingCountIsRefused(): void
    {
        $result = CommentMailer::validateNotice(['kind' => 'shared']);

        $this->assertSame('invalid_count', $result['error']);
    }

    public function testUnknownKindIsRefused(): void
    {
        $this->assertSame('invalid_kind', CommentMailer::validateNotice(['kind' => 'resolved', 'count' => 1])['error']);
        $this->assertSame('invalid_kind', CommentMailer::validateNotice(['count' => 1])['error']);
        $this->assertSame('invalid_kind', CommentMailer::validateNotice(['kind' => ['shared'], 'count' => 1])['error']);
    }

    public function testUnknownFieldIsRefused(): void
    {
        $result = CommentMailer::validateNotice(['kind' => 'shared', 'count' => 1, 'to' => 'x@example.org']);

        $this->assertSame(400, $result['status']);
        $this->assertSame('unknown_field', $result['error']);
    }

    public function testBodyThatIsNotAnObjectIsRefused(): void
    {
        foreach ([null, '', 'shared', 3, [1, 2]] as $body) {
            $result = CommentMailer::validateNotice($body);
            $this->assertSame(400, $result['status']);
            $this->assertSame('invalid_json', $result['error']);
        }
    }

    // -- recipients ---------------------------------------------------------

    public function testUserIdsWithRolesIsDeduplicatedAndOrdered(): void
    {
        $rows = [self::row(5, self::AUTHOR), self::row(2, self::AUTHOR), self::row(5, self::AUTHOR), self::row(9, self::MANAGER)];

        $this->assertSame([2, 5], CommentMailer::userIdsWithRoles($rows, [self::AUTHOR]));
        $this->assertSame([9], CommentMailer::userIdsWithRoles($rows, [self::MANAGER, self::SUB_EDITOR]));
    }

    public function testUserIdsWithRolesAcceptsArraysAndStringColumns(): void
    {
        // The query builder hands back strings on some drivers.
        $rows = [['user_id' => '7', 'role_id' => '65536'], ['user_id' => '0', 'role_id' => '65536']];

        $this->assertSame([7], CommentMailer::userIdsWithRoles($rows, [self::AUTHOR]));
    }

    public function testActiveRecipientsDropsDisabledAddresslessAndDuplicateUsers(): void
    {
        $users = [
            new FakeUser(1, 'a@example.org'),
            new FakeUser(2, 'b@example.org', true),
            new FakeUser(3, ''),
            new FakeUser(1, 'a@example.org'),
            null,
        ];

        $this->assertSame([1], $this->ids(CommentMailer::activeRecipients($users)));
    }

    public function testSharedRecipientsAreTheAssignedAuthorsOnly(): void
    {
        $recipients = $this->mailer()->recipientsForShared(new FakeSubmission(42));

        $this->assertSame([1, 2], $this->ids($recipients));
    }

    public function testAuthorActionRecipientsAreTheAssignedManagersAndSectionEditors(): void
    {
        $recipients = $this->mailer()->recipientsForAuthorAction(new FakeSubmission(42));

        $this->assertSame([10, 11], $this->ids($recipients));
    }

    public function testNoAssignedEditorMeansNobody(): void
    {
        $mailer = $this->mailer();
        $mailer->rows = [self::row(1, self::AUTHOR), self::row(12, self::ASSISTANT)];

        $this->assertSame([], $mailer->recipientsForAuthorAction(new FakeSubmission(42)));
        $this->assertSame(0, $mailer->notifyEditorsAuthorAction(new FakeSubmission(42), 'Jana Novak', 'replied'));
        $this->assertSame([], $mailer->sent);
    }

    // -- template variables -------------------------------------------------

    public function testEscapeVariableIsHtmlSafe(): void
    {
        $this->assertSame('&lt;b&gt;Ann &quot;O&#039;Brien&quot; &amp; co&lt;/b&gt;', CommentMailer::escapeVariable('<b>Ann "O\'Brien" & co</b>'));
    }

    public function testEscapedValueSurvivesTheOjsTemplateCompilerLiterally(): void
    {
        // OJS fills {$var} with preg_replace, where $1, ${0} and \1 in a value
        // would be read as back references (Mailer::compileParams).
        $value = 'Cost $1 \\1 ${0} end\\';
        $compiled = preg_replace(['/\{\$commentActorName\}/'], [CommentMailer::escapeVariable($value)], '<p>{$commentActorName}</p>');

        $this->assertSame('<p>' . $value . '</p>', $compiled);
    }

    public function testSharedVariables(): void
    {
        $variables = CommentMailer::sharedVariables(3, 'https://x.example/c/42?a=1&b=2');

        $this->assertSame([
            'commentCount' => '3',
            'commentsUrl' => 'https://x.example/c/42?a=1&amp;b=2',
        ], $variables);
    }

    public function testAuthorActionVariablesAreEscaped(): void
    {
        $variables = CommentMailer::authorActionVariables('<script>x</script>', 'replied to a comment', 'https://x.example/c/42');

        $this->assertSame('&lt;script&gt;x&lt;/script&gt;', $variables['commentActorName']);
        $this->assertSame('replied to a comment', $variables['commentActivity']);
        $this->assertSame('https://x.example/c/42', $variables['commentsUrl']);
    }

    public function testTemplateLocalesAreTheInstalledOnesThePluginTranslates(): void
    {
        $this->assertSame(['de', 'en'], CommentMailer::templateLocales(['fr_CA', 'en', 'de'], ['en', 'de']));
        $this->assertSame([], CommentMailer::templateLocales(['fr_CA'], ['en', 'de']));
    }

    // -- sending ------------------------------------------------------------

    public function testNotifyAuthorsSharedSendsOneMailPerAuthor(): void
    {
        $mailer = $this->mailer();

        $sent = $mailer->notifyAuthorsShared(new FakeSubmission(42), 4);

        $this->assertSame(2, $sent);
        $this->assertSame([1, 2], array_column($mailer->sent, 'to'));
        $this->assertSame(CommentMailer::TEMPLATE_SHARED, $mailer->sent[0]['template']);
        $this->assertSame(CommentMailer::EVENT_TYPE_COMMENTS_SHARED, $mailer->sent[0]['eventType']);
        $this->assertSame('4', $mailer->sent[0]['variables']['commentCount']);
        $this->assertStringContainsString('/xmlEditor/comments/42', $mailer->sent[0]['variables']['commentsUrl']);
        $this->assertStringContainsString('&amp;b=2', $mailer->sent[0]['variables']['commentsUrl']);
    }

    public function testNotifyAuthorsSharedRefusesABadCount(): void
    {
        $mailer = $this->mailer();

        $this->assertSame(0, $mailer->notifyAuthorsShared(new FakeSubmission(42), 0));
        $this->assertSame(0, $mailer->notifyAuthorsShared(new FakeSubmission(42), 501));
        $this->assertSame([], $mailer->sent);
    }

    public function testNotifyEditorsAuthorActionSendsToAssignedEditors(): void
    {
        $mailer = $this->mailer();

        $sent = $mailer->notifyEditorsAuthorAction(new FakeSubmission(42), 'Jana <Novak>', 'resolved');

        $this->assertSame(2, $sent);
        $this->assertSame([10, 11], array_column($mailer->sent, 'to'));
        $this->assertSame(CommentMailer::TEMPLATE_AUTHOR_ACTION, $mailer->sent[0]['template']);
        $this->assertSame(CommentMailer::EVENT_TYPE_AUTHOR_ACTION, $mailer->sent[0]['eventType']);
        $this->assertSame('Jana &lt;Novak&gt;', $mailer->sent[0]['variables']['commentActorName']);
        $this->assertSame('[en:plugins.generic.xmlEditor.commentMail.activity.resolved]', $mailer->sent[0]['variables']['commentActivity']);
    }

    public function testEveryActionHasItsOwnActivityText(): void
    {
        foreach (['replied', 'resolved', 'reopened'] as $action) {
            $mailer = $this->mailer();
            $mailer->notifyEditorsAuthorAction(new FakeSubmission(42), 'Jana', $action);
            $this->assertSame('[en:plugins.generic.xmlEditor.commentMail.activity.' . $action . ']', $mailer->sent[0]['variables']['commentActivity']);
        }
    }

    public function testUnknownActionOrEmptyActorSendsNothing(): void
    {
        $mailer = $this->mailer();

        $this->assertSame(0, $mailer->notifyEditorsAuthorAction(new FakeSubmission(42), 'Jana', 'deleted'));
        $this->assertSame(0, $mailer->notifyEditorsAuthorAction(new FakeSubmission(42), "  \t", 'replied'));
        $this->assertSame([], $mailer->sent);
    }

    public function testActorNameIsTrimmedAndControlCharactersRemoved(): void
    {
        $mailer = $this->mailer();

        $mailer->notifyEditorsAuthorAction(new FakeSubmission(42), "  Jana\x00\x1b Novak\n ", 'replied');

        $this->assertSame('Jana Novak', $mailer->sent[0]['variables']['commentActorName']);
    }

    public function testAFailedMailIsCountedOutAndLoggedWithoutTheAddress(): void
    {
        $this->captureErrorLog();
        $mailer = $this->mailer();
        $mailer->failFor = [1];

        $sent = $mailer->notifyAuthorsShared(new FakeSubmission(42), 2);

        $this->assertSame(1, $sent);
        $this->assertSame([2], array_column($mailer->sent, 'to'));
        $log = (string) file_get_contents($this->logFile);
        $this->assertStringContainsString('submission 42', $log);
        $this->assertStringNotContainsString('@example.org', $log);
    }

    public function testALookupFailureNeverReachesTheCaller(): void
    {
        $this->captureErrorLog();
        $mailer = $this->mailer();
        $mailer->rowsThrow = true;

        $this->assertSame(0, $mailer->notifyAuthorsShared(new FakeSubmission(42), 2));
        $this->assertSame(0, $mailer->notifyEditorsAuthorAction(new FakeSubmission(42), 'Jana', 'replied'));
        $this->assertStringContainsString('submission 42', (string) file_get_contents($this->logFile));
    }

    public function testPublicSignaturesStayAsAgreedWithTheReplyProxy(): void
    {
        $method = new \ReflectionMethod(CommentMailer::class, 'notifyEditorsAuthorAction');
        $params = array_map(fn ($p) => $p->getName() . ':' . $p->getType(), $method->getParameters());

        $this->assertSame(['submission:object', 'actorName:string', 'action:string'], $params);
        $this->assertSame('int', (string) $method->getReturnType());

        $shared = new \ReflectionMethod(CommentMailer::class, 'notifyAuthorsShared');
        $this->assertSame(['submission:object', 'count:int'], array_map(fn ($p) => $p->getName() . ':' . $p->getType(), $shared->getParameters()));
        $this->assertSame(0, (new \ReflectionClass(CommentMailer::class))->getConstructor()?->getNumberOfRequiredParameters() ?? 0);
    }
}
