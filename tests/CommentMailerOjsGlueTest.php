<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/ErrorLogCapture.php';

/**
 * CommentMailer's OJS glue (the protected methods CommentMailerTest replaces)
 * on the OJS 3.3 fakes: who is looked up, which template is built in which
 * language, the sender, the event type, and that a mail that cannot be sent
 * is logged without addresses and never thrown.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class CommentMailerOjsGlueTest extends TestCase
{
    use ErrorLogCapture;

    /** @var PubreadyCommentsWorld */
    private $w;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/support/PubreadyCommentsWorld.php';
        require_once __DIR__ . '/../classes/CommentMailer.inc.php';
        $this->w = PubreadyCommentsWorld::build();
    }

    private function submission($id = 42)
    {
        return $this->w->submissions->submissions[$id];
    }

    private function recipients(): array
    {
        return array_map(function ($mail) {
            return $mail['recipients'];
        }, OjsStub::$mails);
    }

    public function testTheSharedNoticeGoesToEachAssignedAuthorWithAnAddressOncePerMail(): void
    {
        $sent = (new CommentMailer(OjsStub::$request))->notifyAuthorsShared($this->submission(), 3);

        // The disabled co-author gets nothing; each mail has one recipient.
        $this->assertSame(2, $sent);
        $this->assertSame([[['jana@example.org', 'Jana <Novak>']], [['nameless@example.org', '']]], $this->recipients());
        $mail = OjsStub::$mails[0];
        $this->assertSame('XMLEDITOR_COMMENTS_SHARED', $mail['key']);
        $this->assertSame('en_US', $mail['locale']);
        $this->assertSame(1, $mail['contextId']);
        $this->assertSame(42, $mail['submissionId']);
        $this->assertSame(CommentMailer::EVENT_SHARED, $mail['eventType']);
        $this->assertSame(['office@journal.example', 'Journal Office'], $mail['from']);
        $this->assertSame([
            'commentCount' => '3',
            'commentsUrl' => 'https://ojs.example/index.php/j/xmlEditor/comments/42',
            'recipientName' => 'Jana &lt;Novak&gt;',
        ], $mail['params']);
        $this->assertSame(OjsStub::$request, $mail['sentWith']);
    }

    public function testTheAuthorActionNoticeGoesToAssignedManagersAndSectionEditorsOnly(): void
    {
        $this->w->stages->assignments[] = new FakeOjsStageAssignment(42, PubreadyCommentsWorld::MANAGER, 3);
        // An editor assigned to another submission is not asked.
        $this->w->stages->assignments[] = new FakeOjsStageAssignment(43, PubreadyCommentsWorld::UNASSIGNED_EDITOR, 5);

        $sent = (new CommentMailer(OjsStub::$request))->notifyEditorsAuthorAction($this->submission(), 'Jana Novak', 'reopened');

        $this->assertSame(2, $sent);
        $this->assertSame([[['mia@example.org', 'Mia Manager']], [['sara@example.org', 'Sara Section']]], $this->recipients());
        $this->assertSame('reopened', OjsStub::$mails[0]['params']['commentAction']);
        $this->assertSame(CommentMailer::EVENT_AUTHOR_ACTION, OjsStub::$mails[0]['eventType']);
    }

    public function testNoAssignedAuthorMeansNoMail(): void
    {
        $this->assertSame(0, (new CommentMailer(OjsStub::$request))->notifyAuthorsShared($this->submission(99), 1));
        $this->assertSame([], OjsStub::$mails);
    }

    public function testAJournalInGermanGetsTheGermanTemplateAndActionWords(): void
    {
        $this->w->journal = new FakeOjsContext(1, 'j', ['primaryLocale' => 'de_DE']);
        $this->w->signIn(PubreadyCommentsWorld::AUTHOR);

        (new CommentMailer(OjsStub::$request))->notifyEditorsAuthorAction($this->submission(), 'Jana', 'resolved');

        $this->assertSame('de_DE', OjsStub::$mails[0]['locale']);
        $this->assertSame('als erledigt markiert', OjsStub::$mails[0]['params']['commentAction']);
        $this->assertNull(OjsStub::$mails[0]['from'], 'no journal contact, no From override');
    }

    public function testALanguageWithoutTemplatesFallsBackToEnglish(): void
    {
        $this->w->journal = new FakeOjsContext(1, 'j', ['primaryLocale' => 'fr_FR']);
        $this->w->signIn(PubreadyCommentsWorld::AUTHOR);

        (new CommentMailer(OjsStub::$request))->notifyEditorsAuthorAction($this->submission(), 'Jana', 'replied');

        $this->assertSame('en_US', OjsStub::$mails[0]['locale']);
        $this->assertSame('replied to', OjsStub::$mails[0]['params']['commentAction']);
    }

    public function testTheLinkAndTheSenderComeFromTheSubmissionsJournalNotTheRequestsJournal(): void
    {
        // pubReady's API call may arrive on another journal's path.
        $this->w->signIn(PubreadyCommentsWorld::AUTHOR, $this->w->otherJournal);

        (new CommentMailer(OjsStub::$request))->notifyAuthorsShared($this->submission(), 1);

        $this->assertSame(1, OjsStub::$mails[0]['contextId']);
        $this->assertSame('https://ojs.example/index.php/j/xmlEditor/comments/42', OjsStub::$mails[0]['params']['commentsUrl']);
        $this->assertSame(['office@journal.example', 'Journal Office'], OjsStub::$mails[0]['from']);
    }

    public function testWithoutAJournalInTheRequestTheLanguageIsEnglishAndTheJournalIsLoaded(): void
    {
        $this->w->signIn(PubreadyCommentsWorld::AUTHOR, null);

        // No request handed in: the mailer reads the current one.
        $this->assertSame(2, (new CommentMailer())->notifyAuthorsShared($this->submission(), 1));
        $this->assertSame('en_US', OjsStub::$mails[0]['locale']);
        $this->assertSame(1, OjsStub::$mails[0]['contextId']);
        $this->assertSame(OjsStub::$request, OjsStub::$mails[0]['sentWith']);
    }

    public function testAMissingTemplateIsInstalledFromThePluginWithBothLanguagesBeforeSending(): void
    {
        $this->w->emailTemplates->installed = [];

        (new CommentMailer(OjsStub::$request))->notifyAuthorsShared($this->submission(), 1);

        $this->assertCount(1, $this->w->emailTemplates->installCalls, 'installed once, then found');
        [$file, $locales, $returnSql, $key, $skipExisting] = $this->w->emailTemplates->installCalls[0];
        $this->assertSame(realpath(__DIR__ . '/../emailTemplates.xml'), realpath($file));
        $this->assertSame(['en_US', 'de_DE'], $locales);
        $this->assertFalse($returnSql);
        $this->assertSame('XMLEDITOR_COMMENTS_SHARED', $key);
        $this->assertTrue($skipExisting, 'an edited template is never overwritten');
        $this->assertSame(['en_US', 'de_DE'], array_column(OjsStub::$localeFiles, 0));
        foreach (OjsStub::$localeFiles as [$locale, $poFile]) {
            $this->assertFileExists($poFile);
            $this->assertStringEndsWith('/locale/' . $locale . '/emails.po', $poFile);
        }
    }

    public function testAnInstalledTemplateIsNotInstalledAgain(): void
    {
        (new CommentMailer(OjsStub::$request))->notifyAuthorsShared($this->submission(), 1);
        $this->assertSame([], $this->w->emailTemplates->installCalls);
        $this->assertSame([], OjsStub::$localeFiles);
    }

    public function testADisabledOrEmptyTemplateSendsNothingAndLogsOnlyTheUserId(): void
    {
        foreach ([['enabled' => false, 'body' => 'x'], ['enabled' => true, 'body' => "  \n"]] as $behaviour) {
            OjsStub::$mails = [];
            OjsStub::$mailBehaviour = $behaviour + ['send' => true];
            $sent = null;
            $log = self::errorLogOf(function () use (&$sent) {
                $sent = (new CommentMailer(OjsStub::$request))->notifyAuthorsShared($this->submission(), 1);
            });

            $this->assertSame(0, $sent);
            $this->assertSame([], OjsStub::$mails[0]['recipients'], 'never addressed');
            $this->assertStringContainsString('XML Editor comment mail: XMLEDITOR_COMMENTS_SHARED not sent to user 17', $log);
            $this->assertStringNotContainsString('@example.org', $log);
        }
    }

    public function testASendThatReportsFailureIsNotCounted(): void
    {
        OjsStub::$mailBehaviour['send'] = false;
        $log = self::errorLogOf(function () {
            $this->assertSame(0, (new CommentMailer(OjsStub::$request))->notifyAuthorsShared($this->submission(), 1));
        });
        $this->assertStringContainsString('not sent to user 17', $log);
        $this->assertStringContainsString('not sent to user 29', $log);
    }

    public function testAThrowingSendIsLoggedByClassAndTheNextRecipientStillGetsTheirs(): void
    {
        OjsStub::$mailBehaviour['send'] = new \RuntimeException('550 jana@example.org unknown');

        $sent = null;
        $log = self::errorLogOf(function () use (&$sent) {
            $sent = (new CommentMailer(OjsStub::$request))->notifyAuthorsShared($this->submission(), 1);
        });

        $this->assertSame(0, $sent);
        $this->assertCount(2, OjsStub::$mails, 'the second author was still tried');
        $this->assertStringContainsString('XMLEDITOR_COMMENTS_SHARED to user 17 failed (RuntimeException)', $log);
        $this->assertStringNotContainsString('jana@example.org', $log);
    }
}
