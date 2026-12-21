<?php

use APP\core\Application;
use APP\core\Services;
use APP\facades\Repo;
use APP\plugins\generic\xmlEditor\CommentMailer;
use APP\plugins\generic\xmlEditor\mailables\CommentsAuthorActionMail;
use APP\plugins\generic\xmlEditor\mailables\CommentsSharedMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use PKP\db\DAORegistry;

/**
 * CommentMailer with its OJS glue (stage assignments, users, templates,
 * Mail::send, the e-mail log) running against the stand-ins of
 * support/ojs-stubs.php, one process per test. CommentMailerTest covers the
 * rules with the glue replaced.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CommentMailerOjsGlueTest extends TestCase
{
    private const AUTHOR = 65536;
    private const MANAGER = 16;
    private const SUB_EDITOR = 17;
    private const ASSISTANT = 4097;
    private const REVIEWER = 4096;

    private string $logFile;

    /** @var array<int, object> */
    private array $users = [];
    public array $templateLookups = [];
    public array $installed = [];
    public array $logged = [];
    public array $installedDefaults = [];
    public ?\Throwable $logFailure = null;
    public ?\Throwable $installFailure = null;
    public bool $templateExists = true;
    public object $request;
    public ?object $requestUser;

    protected function setUp(): void
    {
        require_once __DIR__ . '/support/ojs-stubs.php';
        require_once __DIR__ . '/../PubreadyCommentsPage.php';
        require_once __DIR__ . '/../mailables/CommentsSharedMail.php';
        require_once __DIR__ . '/../mailables/CommentsAuthorActionMail.php';
        require_once __DIR__ . '/../CommentMailer.php';
        OjsStub::reset();

        $this->logFile = (string) tempnam(sys_get_temp_dir(), 'xmle-glue');
        ini_set('error_log', $this->logFile);

        $this->users = [
            1 => self::user(1, 'author1@example.org'),
            2 => self::user(2, 'author2@example.org'),
            10 => self::user(10, 'section@example.org'),
            11 => self::user(11, 'manager@example.org'),
            12 => self::user(12, 'assistant@example.org'),
            13 => self::user(13, 'reviewer@example.org'),
        ];
        DB::$rows = [
            (object) ['user_id' => 1, 'role_id' => self::AUTHOR],
            (object) ['user_id' => 2, 'role_id' => self::AUTHOR],
            (object) ['user_id' => 10, 'role_id' => self::SUB_EDITOR],
            (object) ['user_id' => 11, 'role_id' => self::MANAGER],
            (object) ['user_id' => 12, 'role_id' => self::ASSISTANT],
            (object) ['user_id' => 13, 'role_id' => self::REVIEWER],
        ];
        $this->wireOjs(new \PKP\context\Context(1, 'jrnl', 'de'));
    }

    protected function tearDown(): void
    {
        @unlink($this->logFile);
    }

    /**
     * PHPUnit 12 points error_log at its own capture right before the test
     * method runs (after setUp), so a test that reads the log sets it here.
     */
    private function captureErrorLog(): void
    {
        ini_set('error_log', $this->logFile);
    }

    private static function user(int $id, string $email, bool $disabled = false): object
    {
        return new class ($id, $email, $disabled) {
            public function __construct(private int $id, private string $email, private bool $disabled)
            {
            }

            public function getId()
            {
                return $this->id;
            }

            public function getEmail()
            {
                return $this->email;
            }

            public function getDisabled()
            {
                return $this->disabled;
            }
        };
    }

    private function wireOjs(?object $requestContext): void
    {
        $test = $this;
        $this->requestUser = self::user(99, 'sender@example.org');
        $this->request = new class ($requestContext, $test) {
            public function __construct(public $context, private $test)
            {
            }

            public function getContext()
            {
                return $this->context;
            }

            public function getUser()
            {
                return $this->test->requestUser;
            }
        };
        $dispatcher = new class () {
            public function url($request, $route, $contextPath, $page, $op, $path)
            {
                return 'https://ojs.example/index.php/' . $contextPath . '/' . $page . '/' . $op . '/' . $path[0] . '?a=1&b=2';
            }
        };
        Application::$instance = new class ($this->request, $dispatcher) {
            public function __construct(private $request, private $dispatcher)
            {
            }

            public function getRequest()
            {
                return $this->request;
            }

            public function getDispatcher()
            {
                return $this->dispatcher;
            }
        };

        $users = &$this->users;
        Repo::$repos['user'] = new class ($users) {
            public function __construct(private array &$users)
            {
            }

            public function get($id)
            {
                return $this->users[$id] ?? null;
            }
        };
        Repo::$repos['emailTemplate'] = new class ($test) {
            public object $dao;

            public function __construct(private $test)
            {
                $this->dao = new class ($test) {
                    public function __construct(private $test)
                    {
                    }

                    public function defaultTemplateIsInstalled($key)
                    {
                        return in_array($key, $this->test->installedDefaults, true);
                    }

                    public function installEmailTemplates($file, $locales, $key, $skipExisting)
                    {
                        if ($this->test->installFailure) {
                            throw $this->test->installFailure;
                        }
                        $this->test->installed[] = [basename($file), $locales, $key, $skipExisting];
                    }
                };
            }

            public function getByKey($contextId, $key)
            {
                $this->test->templateLookups[] = [$contextId, $key];
                if (!$this->test->templateExists) {
                    return null;
                }
                return new class ($key) {
                    public function __construct(private string $key)
                    {
                    }

                    public function getLocalizedData($field, $locale)
                    {
                        return $locale . ':' . $this->key . ':' . $field;
                    }
                };
            }
        };
        DAORegistry::$daos['SiteDAO'] = new class () {
            public function getSite()
            {
                return new class () {
                    public function getInstalledLocales()
                    {
                        return ['de', 'en', 'fr_CA'];
                    }
                };
            }
        };
        DAORegistry::$daos['SubmissionEmailLogDAO'] = new class ($test) {
            public function __construct(private $test)
            {
            }

            public function logMailable($eventType, $mailable, $submission, $sender)
            {
                if ($this->test->logFailure) {
                    throw $this->test->logFailure;
                }
                $this->test->logged[] = [$eventType, $mailable, $submission, $sender];
            }
        };
    }

    private function log(): string
    {
        return (string) file_get_contents($this->logFile);
    }

    private static function recipientIds(): array
    {
        return array_map(fn ($mail) => array_map(fn ($u) => $u->getId(), $mail->to), Mail::$sent);
    }

    public function testSharedNoticeMailsEachAssignedAuthorSeparately(): void
    {
        $submission = new \APP\submission\Submission(42, 1);

        $sent = (new CommentMailer())->notifyAuthorsShared($submission, 3);

        $this->assertSame(2, $sent);
        // One mail per author: nobody sees another recipient's address.
        $this->assertSame([[1], [2]], self::recipientIds());
        $mail = Mail::$sent[0];
        $this->assertInstanceOf(CommentsSharedMail::class, $mail);
        $this->assertSame('3', $mail->viewData['commentCount']);
        // The link is HTML-escaped for the OJS template (& -> &amp;).
        $this->assertSame('https://ojs.example/index.php/jrnl/xmlEditor/comments/42?a=1&amp;b=2', $mail->viewData['commentsUrl']);
        $this->assertSame(['office@journal.example', 'Journal Office'], $mail->fromAddress);
        // Journal's primary language for the text, the subject and the body.
        $this->assertSame('de', $mail->locale);
        $this->assertSame('de', $mail->recipientLocale);
        $this->assertSame('de:XMLEDITOR_COMMENTS_SHARED:subject', $mail->subject);
        $this->assertSame('de:XMLEDITOR_COMMENTS_SHARED:body', $mail->body);
        $this->assertSame([1, 'XMLEDITOR_COMMENTS_SHARED'], $this->templateLookups[0]);
    }

    public function testTheStageAssignmentsAreReadForThisSubmissionOnly(): void
    {
        (new CommentMailer())->notifyAuthorsShared(new \APP\submission\Submission(42, 1), 1);

        $query = DB::$queries[0];
        $this->assertSame(['table', 'stage_assignments as sa'], $query[0]);
        $this->assertContains(['where', 'sa.submission_id', '=', 42], $query);
        $this->assertContains(['join', 'user_groups as ug', 'ug.user_group_id', '=', 'sa.user_group_id'], $query);
    }

    public function testEachSentMailIsLoggedOnTheSubmissionWithTheSender(): void
    {
        $submission = new \APP\submission\Submission(42, 1);

        (new CommentMailer())->notifyAuthorsShared($submission, 1);

        $this->assertCount(2, $this->logged);
        [$eventType, $mailable, $loggedSubmission, $sender] = $this->logged[0];
        $this->assertSame(CommentMailer::EVENT_TYPE_COMMENTS_SHARED, $eventType);
        $this->assertSame(Mail::$sent[0], $mailable);
        $this->assertSame($submission, $loggedSubmission);
        $this->assertSame(99, $sender->getId());
    }

    public function testAnAuthorsActionMailsOnlyTheAssignedManagersAndSectionEditorsInTheJournalLanguage(): void
    {
        $sent = (new CommentMailer())->notifyEditorsAuthorAction(new \APP\submission\Submission(42, 1), 'Jana <b>Novak</b>', 'resolved');

        $this->assertSame(2, $sent);
        // Not the assistant, the reviewer or the authors.
        $this->assertSame([[10], [11]], self::recipientIds());
        $mail = Mail::$sent[0];
        $this->assertInstanceOf(CommentsAuthorActionMail::class, $mail);
        $this->assertSame('Jana &lt;b&gt;Novak&lt;/b&gt;', $mail->viewData['commentActorName']);
        $this->assertSame('plugins.generic.xmlEditor.commentMail.activity.resolved', $mail->viewData['commentActivity']);
        $activity = array_values(array_filter(OjsStub::$translated, fn ($t) => str_contains($t['key'], 'activity')));
        $this->assertSame('de', $activity[0]['locale']);
        $this->assertSame(CommentMailer::EVENT_TYPE_AUTHOR_ACTION, $this->logged[0][0]);
    }

    public function testNoAssignedEditorMeansNoMailAtAll(): void
    {
        DB::$rows = [(object) ['user_id' => 1, 'role_id' => self::AUTHOR], (object) ['user_id' => 12, 'role_id' => self::ASSISTANT]];

        $sent = (new CommentMailer())->notifyEditorsAuthorAction(new \APP\submission\Submission(42, 1), 'Jana', 'replied');

        $this->assertSame(0, $sent);
        $this->assertSame([], Mail::$sent);
    }

    public function testNoAssignedAuthorMeansNoSharedMail(): void
    {
        DB::$rows = [(object) ['user_id' => 10, 'role_id' => self::SUB_EDITOR]];

        $this->assertSame(0, (new CommentMailer())->notifyAuthorsShared(new \APP\submission\Submission(42, 1), 2));
        $this->assertSame([], Mail::$sent);
    }

    public function testAFailingSmtpIsLoggedWithoutTheAddressAndNotCounted(): void
    {
        $this->captureErrorLog();
        Mail::$failure = new \RuntimeException('550 mailbox author1@example.org unavailable');

        $sent = (new CommentMailer())->notifyAuthorsShared(new \APP\submission\Submission(42, 1), 1);

        $this->assertSame(0, $sent);
        $log = $this->log();
        $this->assertStringContainsString('xmlEditor comment mail XMLEDITOR_COMMENTS_SHARED (submission 42): RuntimeException', $log);
        $this->assertStringNotContainsString('@example.org', $log);
        $this->assertStringNotContainsString('mailbox', $log);
    }

    public function testAMissingTemplateSendsNothingAndIsLogged(): void
    {
        $this->captureErrorLog();
        $this->templateExists = false;

        $this->assertSame(0, (new CommentMailer())->notifyAuthorsShared(new \APP\submission\Submission(42, 1), 1));
        $this->assertSame([], Mail::$sent);
        $this->assertStringContainsString('XMLEDITOR_COMMENTS_SHARED (submission 42): RuntimeException', $this->log());
    }

    public function testASentMailThatCannotBeLoggedStillCounts(): void
    {
        $this->captureErrorLog();
        $this->logFailure = new \RuntimeException('log table locked by sender@example.org');

        $sent = (new CommentMailer())->notifyAuthorsShared(new \APP\submission\Submission(42, 1), 1);

        $this->assertSame(2, $sent);
        $this->assertCount(2, Mail::$sent);
        $this->assertStringContainsString('XMLEDITOR_COMMENTS_SHARED log (submission 42): RuntimeException', $this->log());
        $this->assertStringNotContainsString('sender@example.org', $this->log());
    }

    public function testWithoutASignedInSenderTheMailIsLoggedAsTheSystem(): void
    {
        $this->requestUser = null;

        (new CommentMailer())->notifyAuthorsShared(new \APP\submission\Submission(42, 1), 1);

        $this->assertNull($this->logged[0][3]);
    }

    public function testASubmissionOfAnotherJournalUsesThatJournal(): void
    {
        $other = new \PKP\context\Context(5, 'other', 'en', ['contactEmail' => 'o@other.example', 'contactName' => 'Other']);
        Services::$services['context'] = new class ($other) {
            public array $asked = [];

            public function __construct(private $other)
            {
            }

            public function get($id)
            {
                $this->asked[] = $id;
                return $id === 5 ? $this->other : null;
            }
        };

        (new CommentMailer())->notifyAuthorsShared(new \APP\submission\Submission(42, 5), 1);

        $mail = Mail::$sent[0];
        $this->assertSame(['o@other.example', 'Other'], $mail->fromAddress);
        $this->assertSame('en', $mail->locale);
        $this->assertStringContainsString('/other/xmlEditor/comments/42', $mail->viewData['commentsUrl']);
        $this->assertSame([5, 'XMLEDITOR_COMMENTS_SHARED'], $this->templateLookups[0]);
    }

    public function testAnUnknownJournalSendsNothingAndIsLogged(): void
    {
        $this->captureErrorLog();
        Services::$services['context'] = new class () {
            public function get($id)
            {
                return null;
            }
        };

        $this->assertSame(0, (new CommentMailer())->notifyAuthorsShared(new \APP\submission\Submission(42, 9), 1));
        $this->assertSame([], Mail::$sent);
        $this->assertStringContainsString('XMLEDITOR_COMMENTS_SHARED (submission 42): RuntimeException', $this->log());
    }

    public function testOutsideAJournalRequestTheSubmissionsJournalIsLookedUp(): void
    {
        $this->wireOjs(null);
        Services::$services['context'] = new class () {
            public function get($id)
            {
                return new \PKP\context\Context((int) $id, 'jrnl', 'en');
            }
        };

        $this->assertSame(2, (new CommentMailer())->notifyAuthorsShared(new \APP\submission\Submission(42, 1), 1));
    }

    public function testTheDefaultTemplatesAreInstalledOnceForTheInstalledLocalesThePluginTranslates(): void
    {
        $this->installedDefaults = [CommentMailer::TEMPLATE_SHARED];

        CommentMailer::ensureEmailTemplates();
        CommentMailer::ensureEmailTemplates();

        // Only the missing one, only de + en (fr_CA has no plugin texts), once per process.
        $this->assertSame([['emailTemplates.xml', ['de', 'en'], CommentMailer::TEMPLATE_AUTHOR_ACTION, true]], $this->installed);
    }

    public function testNoTemplateIsInstalledWhenNoPluginLocaleIsInstalled(): void
    {
        DAORegistry::$daos['SiteDAO'] = new class () {
            public function getSite()
            {
                return new class () {
                    public function getInstalledLocales()
                    {
                        return ['fr_CA'];
                    }
                };
            }
        };

        CommentMailer::ensureEmailTemplates();

        $this->assertSame([], $this->installed);
    }

    public function testATemplateInstallFailureIsLoggedAndNeverThrown(): void
    {
        $this->captureErrorLog();
        $this->installFailure = new \RuntimeException('db down');

        CommentMailer::ensureEmailTemplates();

        $this->assertStringContainsString('xmlEditor comment mail templates could not be installed: RuntimeException', $this->log());
        $this->assertStringNotContainsString('db down', $this->log());
    }
}
