<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/CommentMailer.inc.php';

/** A user as OJS hands it out: only the getters CommentMailer reads. */
class CommentMailerFakeUser
{
    public $id;
    public $email;
    public $name;
    public $disabled;

    public function __construct($id, $email, $name, $disabled = false)
    {
        $this->id = $id;
        $this->email = $email;
        $this->name = $name;
        $this->disabled = $disabled;
    }

    public function getId()
    {
        return $this->id;
    }

    public function getEmail()
    {
        return $this->email;
    }

    public function getFullName()
    {
        return $this->name;
    }

    public function getDisabled()
    {
        return $this->disabled;
    }
}

class CommentMailerFakeSubmission
{
    public function getId()
    {
        return 42;
    }
}

/** CommentMailer with its OJS glue replaced, so the rules run without OJS. */
class TestableCommentMailer extends CommentMailer
{
    /** @var array<string, int[]> role group => assigned user ids */
    public $assigned = [];
    /** @var array<int, CommentMailerFakeUser> */
    public $users = [];
    /** @var array list of [templateKey, userId, params, locale] */
    public $sent = [];
    public $failFor = [];
    public $throwFor = [];
    public $throwOnLookup = false;
    public $asked = [];
    public $locale = 'en_US';

    protected function assignedUserIds($submission, $roleGroup)
    {
        $this->asked[] = $roleGroup;
        if ($this->throwOnLookup) {
            throw new RuntimeException('database is down');
        }
        return $this->assigned[$roleGroup] ?? [];
    }

    protected function userById($userId)
    {
        return $this->users[$userId] ?? null;
    }

    protected function commentsUrl($submission)
    {
        return 'https://ojs.example/index.php/j/xmlEditor/comments/42?a=1&b=2';
    }

    protected function mailLocale()
    {
        return $this->locale;
    }

    protected function sendOne($templateKey, $submission, $user, array $params, $eventType)
    {
        if (in_array($user->getId(), $this->throwFor, true)) {
            throw new RuntimeException('SMTP refused ' . $user->getEmail());
        }
        if (in_array($user->getId(), $this->failFor, true)) {
            return false;
        }
        $this->sent[] = [$templateKey, $user->getId(), $params, $eventType];
        return true;
    }
}

class CommentMailerTest extends TestCase
{
    /** @var string */
    private $errorLog;
    /** @var string|false */
    private $previousErrorLog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->errorLog = tempnam(sys_get_temp_dir(), 'cm-log');
        $this->previousErrorLog = ini_set('error_log', $this->errorLog);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->previousErrorLog);
        @unlink($this->errorLog);
        parent::tearDown();
    }

    private function mailer(): TestableCommentMailer
    {
        $m = new TestableCommentMailer();
        $m->users = [
            1 => new CommentMailerFakeUser(1, 'ana@example.org', 'Ana Author'),
            2 => new CommentMailerFakeUser(2, 'ben@example.org', 'Ben Author'),
            3 => new CommentMailerFakeUser(3, 'old@example.org', 'Disabled Author', true),
            4 => new CommentMailerFakeUser(4, '', 'No Mail'),
            7 => new CommentMailerFakeUser(7, 'eva@example.org', 'Eva Editor'),
            8 => new CommentMailerFakeUser(8, 'max@example.org', 'Max Manager'),
        ];
        return $m;
    }

    private function ids(array $users): array
    {
        return array_map(function ($u) {
            return $u->getId();
        }, $users);
    }

    // --- recipients -------------------------------------------------------

    public function testSharedRecipientsAreTheAssignedAuthorsOnceEachWithoutDisabledOrAddresslessUsers(): void
    {
        $m = $this->mailer();
        $m->assigned['author'] = [1, 2, 1, 3, 4, 99];

        $this->assertSame([1, 2], $this->ids($m->recipientsForShared(new CommentMailerFakeSubmission())));
        $this->assertSame(['author'], $m->asked);
    }

    public function testAuthorActionRecipientsAreTheAssignedEditors(): void
    {
        $m = $this->mailer();
        $m->assigned['editor'] = [8, 7, 8];

        $this->assertSame([8, 7], $this->ids($m->recipientsForAuthorAction(new CommentMailerFakeSubmission())));
        $this->assertSame(['editor'], $m->asked);
    }

    public function testNoAssignedEditorMeansNobodyNeverTheWholeJournal(): void
    {
        $m = $this->mailer();
        $m->assigned['author'] = [1, 2];

        $this->assertSame([], $m->recipientsForAuthorAction(new CommentMailerFakeSubmission()));
        $this->assertSame(0, $m->notifyEditorsAuthorAction(new CommentMailerFakeSubmission(), 'Ana Author', 'replied'));
        $this->assertSame([], $m->sent);
    }

    public function testRoleGroupsMapToTheOjsRoleIds(): void
    {
        $this->assertSame([0x00010000], CommentMailer::roleIdsFor('author'));
        $this->assertSame([0x00000010, 0x00000011], CommentMailer::roleIdsFor('editor'));
        $this->assertSame([], CommentMailer::roleIdsFor('reviewer'));
    }

    // --- notifyAuthorsShared ---------------------------------------------

    public function testSharedSendsOneMailPerAuthorAndReturnsTheNumberSent(): void
    {
        $m = $this->mailer();
        $m->assigned['author'] = [1, 2];

        $this->assertSame(2, $m->notifyAuthorsShared(new CommentMailerFakeSubmission(), 3));

        $this->assertCount(2, $m->sent);
        [$key, $userId, $params, $eventType] = $m->sent[0];
        $this->assertSame('XMLEDITOR_COMMENTS_SHARED', $key);
        $this->assertSame(1, $userId);
        $this->assertSame('3', $params['commentCount']);
        $this->assertSame('Ana Author', $params['recipientName']);
        $this->assertSame('https://ojs.example/index.php/j/xmlEditor/comments/42?a=1&amp;b=2', $params['commentsUrl']);
        $this->assertSame(CommentMailer::EVENT_SHARED, $eventType);
        $this->assertSame('Ben Author', $m->sent[1][2]['recipientName']);
    }

    public function testSharedRefusesACountOutsideOneToFiveHundred(): void
    {
        foreach ([0, -1, 501] as $count) {
            $m = $this->mailer();
            $m->assigned['author'] = [1];
            $this->assertSame(0, $m->notifyAuthorsShared(new CommentMailerFakeSubmission(), $count));
            $this->assertSame([], $m->sent);
            $this->assertSame([], $m->asked, 'no lookup for an invalid count');
        }
    }

    public function testAFailedOrThrowingSendIsCountedOutAndNeverThrownOrLoggedWithAddresses(): void
    {
        $m = $this->mailer();
        $m->assigned['author'] = [1, 2];
        $m->throwFor = [1];

        $this->assertSame(1, $m->notifyAuthorsShared(new CommentMailerFakeSubmission(), 1));

        $m2 = $this->mailer();
        $m2->assigned['author'] = [1, 2];
        $m2->failFor = [2];
        $this->assertSame(1, $m2->notifyAuthorsShared(new CommentMailerFakeSubmission(), 1));

        $log = (string) file_get_contents($this->errorLog);
        $this->assertStringContainsString('XML Editor comment mail', $log);
        $this->assertStringNotContainsString('@example.org', $log);
    }

    public function testALookupFailureSendsNothingAndDoesNotThrow(): void
    {
        $m = $this->mailer();
        $m->throwOnLookup = true;

        $this->assertSame(0, $m->notifyAuthorsShared(new CommentMailerFakeSubmission(), 2));
        $this->assertSame(0, $m->notifyEditorsAuthorAction(new CommentMailerFakeSubmission(), 'Ana', 'resolved'));
        $log = (string) file_get_contents($this->errorLog);
        $this->assertStringContainsString('XML Editor comment mail', $log);
        // Exception messages can carry addresses or SQL; only the class is logged.
        $this->assertStringNotContainsString('database is down', $log);
        $this->assertStringContainsString('RuntimeException', $log);
    }

    // --- notifyEditorsAuthorAction ---------------------------------------

    public function testAuthorActionMailCarriesTheEscapedActorAndTheLocalisedAction(): void
    {
        $m = $this->mailer();
        $m->assigned['editor'] = [7];

        $this->assertSame(1, $m->notifyEditorsAuthorAction(new CommentMailerFakeSubmission(), '<b>Ana</b> "A" & Co', 'resolved'));

        [$key, , $params, $eventType] = $m->sent[0];
        $this->assertSame('XMLEDITOR_COMMENTS_AUTHOR_ACTION', $key);
        $this->assertSame('&lt;b&gt;Ana&lt;/b&gt; &quot;A&quot; &amp; Co', $params['actorName']);
        $this->assertSame('resolved', $params['commentAction']);
        $this->assertSame('Eva Editor', $params['recipientName']);
        $this->assertSame(CommentMailer::EVENT_AUTHOR_ACTION, $eventType);
    }

    public function testAuthorActionInGermanUsesTheGermanActionWords(): void
    {
        $m = $this->mailer();
        $m->assigned['editor'] = [7];
        $m->locale = 'de_DE';

        $m->notifyEditorsAuthorAction(new CommentMailerFakeSubmission(), 'Ana', 'replied');
        $this->assertSame('beantwortet', $m->sent[0][2]['commentAction']);
    }

    public function testAuthorActionRefusesAnUnknownActionOrAnEmptyName(): void
    {
        foreach ([['Ana', 'deleted'], ['Ana', ''], ['   ', 'replied'], ['', 'replied']] as [$name, $action]) {
            $m = $this->mailer();
            $m->assigned['editor'] = [7];
            $this->assertSame(0, $m->notifyEditorsAuthorAction(new CommentMailerFakeSubmission(), $name, $action));
            $this->assertSame([], $m->sent);
        }
    }

    public function testAVeryLongActorNameIsCutAndControlCharactersRemoved(): void
    {
        $m = $this->mailer();
        $m->assigned['editor'] = [7];
        $m->notifyEditorsAuthorAction(new CommentMailerFakeSubmission(), "Ana\r\nBcc: x" . str_repeat('é', 400), 'replied');

        $name = $m->sent[0][2]['actorName'];
        $this->assertStringNotContainsString("\n", $name);
        $this->assertStringNotContainsString("\r", $name);
        $this->assertLessThanOrEqual(255, mb_strlen(html_entity_decode($name, ENT_QUOTES, 'UTF-8'), 'UTF-8'));
    }

    // --- pure helpers -----------------------------------------------------

    public function testActionLabelsInEnglishAndGermanWithEnglishAsFallback(): void
    {
        $this->assertSame('replied to', CommentMailer::actionLabel('replied', 'en_US'));
        $this->assertSame('resolved', CommentMailer::actionLabel('resolved', 'en_US'));
        $this->assertSame('reopened', CommentMailer::actionLabel('reopened', 'en_US'));
        $this->assertSame('beantwortet', CommentMailer::actionLabel('replied', 'de_DE'));
        $this->assertSame('als erledigt markiert', CommentMailer::actionLabel('resolved', 'de_DE'));
        $this->assertSame('wieder geöffnet', CommentMailer::actionLabel('reopened', 'de_DE'));
        $this->assertSame('replied to', CommentMailer::actionLabel('replied', 'fr_FR'));
        $this->assertNull(CommentMailer::actionLabel('deleted', 'en_US'));
    }

    public function testMailLocaleFallsBackToEnglishForALanguageWithoutTemplates(): void
    {
        $this->assertSame('de_DE', CommentMailer::pickLocale('de_DE'));
        $this->assertSame('en_US', CommentMailer::pickLocale('en_US'));
        $this->assertSame('en_US', CommentMailer::pickLocale('fr_FR'));
        $this->assertSame('en_US', CommentMailer::pickLocale(null));
    }

    public function testNoticeBodyValidation(): void
    {
        $this->assertSame(['ok' => true, 'value' => ['kind' => 'shared', 'count' => 3]],
            CommentMailer::validateNoticeBody(['kind' => 'shared', 'count' => 3]));
        $this->assertTrue(CommentMailer::validateNoticeBody(['kind' => 'shared', 'count' => 500])['ok']);
        $this->assertTrue(CommentMailer::validateNoticeBody(['kind' => 'shared', 'count' => 1])['ok']);

        $bad = [
            null, 'x', [], ['kind' => 'shared'], ['count' => 2],
            ['kind' => 'other', 'count' => 2], ['kind' => 'shared', 'count' => '2'],
            ['kind' => 'shared', 'count' => 2.0], ['kind' => 'shared', 'count' => true],
            ['kind' => 'shared', 'count' => 0], ['kind' => 'shared', 'count' => 501],
            ['kind' => 'shared', 'count' => 2, 'to' => 'someone@example.org'],
        ];
        foreach ($bad as $body) {
            $r = CommentMailer::validateNoticeBody($body);
            $this->assertFalse($r['ok'], json_encode($body));
            $this->assertSame(400, $r['status']);
            $this->assertMatchesRegularExpression('/\A[a-z_]+\z/', $r['error']);
            $this->assertStringNotContainsString('someone@example.org', $r['errorMessage']);
        }
    }
}
