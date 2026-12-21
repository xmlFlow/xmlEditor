<?php

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\xmlEditor\controllers\PubreadyCommentsHandler;
use APP\plugins\generic\xmlEditor\PubreadyCommentsController;
use APP\plugins\generic\xmlEditor\PubreadySettings;
use APP\plugins\generic\xmlEditor\XmlEditorPlugin;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use PKP\db\DAORegistry;

/**
 * The plugin's pubReady comments wiring against the OJS stand-ins of
 * support/ojs-stubs.php, one process per test: the client from the journal
 * settings, the role lookup on THIS submission, the dashboard tab, the page
 * route, the mailables hook, and the comments page handler with its POST
 * actions. pubReady itself is a fake OJS HTTP client.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class PubreadyCommentsPluginWiringTest extends TestCase
{
    private const SECRET = 'B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ';
    private const JOURNAL = 1;

    private XmlEditorPlugin $plugin;
    private \FakeOjsRequest $request;
    private string $logFile;

    /** pubReady's answers and the requests it saw. */
    public array $pubreadyCalls = [];
    public int $pubreadyStatus = 200;
    public string $pubreadyBody = '{"openCount":2,"comments":[]}';
    public ?\Throwable $pubreadyFailure = null;
    public array $submissions = [];
    public array $submissionLookups = [];

    protected function setUp(): void
    {
        require_once __DIR__ . '/support/ojs-stubs.php';
        foreach (['PubreadyTransport', 'GuzzlePubreadyTransport', 'PubreadyActor', 'PubreadyResult', 'PubreadyCommentsClient',
            'PubreadyCommentsView', 'PubreadyCommentsController', 'PubreadyCommentsAccess', 'PubreadyCommentsEntry',
            'PubreadyCommentsPage', 'PubreadySettings', 'JournalMetadataService', 'CommentMailer', 'mailables/CommentsSharedMail',
            'mailables/CommentsAuthorActionMail', 'controllers/PubreadyCommentsHandler', 'XmlEditorPlugin', 'SettingsForm'] as $file) {
            require_once __DIR__ . '/../' . $file . '.php';
        }
        OjsStub::reset();
        $_POST = [];

        $this->logFile = (string) tempnam(sys_get_temp_dir(), 'xmle-wiring');
        ini_set('error_log', $this->logFile);

        $this->plugin = new XmlEditorPlugin();
        $this->plugin->settings[self::JOURNAL] = [
            PubreadySettings::BASE_URL => 'https://pubready.example',
            PubreadySettings::JOURNAL_ID => 'jrnl-1',
            PubreadySettings::SECRET => self::SECRET,
        ];
        $this->request = new \FakeOjsRequest(new \PKP\context\Context(self::JOURNAL, 'jrnl', 'en'), new \FakeOjsUser(17, 'Jana Novak'));
        $this->plugin->request = $this->request;
        $this->submissions[42] = new \APP\submission\Submission(42, self::JOURNAL, new class () {
            public function getLocalizedFullTitle()
            {
                return 'A <i>study</i>';
            }
        });
        $this->wire();
    }

    protected function tearDown(): void
    {
        @unlink($this->logFile);
        $_POST = [];
    }

    /**
     * PHPUnit 12 points error_log at its own capture right before the test
     * method runs (after setUp), so a test that reads the log sets it here.
     */
    private function captureErrorLog(): void
    {
        ini_set('error_log', $this->logFile);
    }

    private function wire(): void
    {
        $test = $this;
        $http = new class ($test) {
            public function __construct(private $test)
            {
            }

            public function request($method, $url, $options)
            {
                $this->test->pubreadyCalls[] = [$method, $url, $options];
                if ($this->test->pubreadyFailure) {
                    throw $this->test->pubreadyFailure;
                }
                $status = $this->test->pubreadyStatus;
                $body = $this->test->pubreadyBody;
                return new class ($status, $body) {
                    public function __construct(private int $status, private string $body)
                    {
                    }

                    public function getStatusCode()
                    {
                        return $this->status;
                    }

                    public function getBody()
                    {
                        return $this->body;
                    }
                };
            }
        };
        $dispatcher = new class () {
            public function url($request, $route, $contextPath, $page, $op, $path, $params = null, $anchor = null)
            {
                return 'https://ojs.example/index.php/' . ($contextPath ?? 'current') . '/' . $page . '/' . $op . '/' . $path[0]
                    . ($anchor === null ? '' : '#' . $anchor);
            }
        };
        Application::$instance = new class ($http, $dispatcher, $this->request) {
            public function __construct(private $http, private $dispatcher, private $request)
            {
            }

            public function getHttpClient()
            {
                return $this->http;
            }

            public function getDispatcher()
            {
                return $this->dispatcher;
            }

            public function getRequest()
            {
                return $this->request;
            }
        };
        Repo::$repos['submission'] = new class ($test) {
            public function __construct(private $test)
            {
            }

            public function get($id)
            {
                $this->test->submissionLookups[] = $id;
                return $this->test->submissions[$id] ?? null;
            }
        };
    }

    /** The user's stage assignment roles on the submission (what the role query plucks). */
    private function assignedAs(int ...$roleIds): void
    {
        DB::$pluck = $roleIds;
    }

    private function log(): string
    {
        return (string) file_get_contents($this->logFile);
    }

    private function controller(): PubreadyCommentsController
    {
        return $this->plugin->pubreadyCommentsController($this->request, $this->submissions[42]);
    }

    // -- client from the settings ---------------------------------------------

    public function testNoClientWhileTheSettingsAreIncomplete(): void
    {
        foreach ([PubreadySettings::BASE_URL => 'http://pubready.example', PubreadySettings::JOURNAL_ID => 'bad id', PubreadySettings::SECRET => 'short'] as $key => $bad) {
            $plugin = new XmlEditorPlugin();
            $plugin->settings[self::JOURNAL] = $this->plugin->settings[self::JOURNAL];
            $plugin->settings[self::JOURNAL][$key] = $bad;
            $this->assertNull($plugin->pubreadyCommentsClient(self::JOURNAL), $key);
        }
        $this->assertNull((new XmlEditorPlugin())->pubreadyCommentsClient(self::JOURNAL));
    }

    public function testTheClientCallsTheNormalisedOriginThroughOjs(): void
    {
        $this->plugin->settings[self::JOURNAL][PubreadySettings::BASE_URL] = ' HTTPS://PubReady.Example/ ';
        $this->assignedAs(65536);

        $this->controller()->page(42);

        $this->assertSame('https://pubready.example/api/ojs-plugin/v1/submissions/42/comments/', $this->pubreadyCalls[0][1]);
        $this->assertSame('jrnl-1', $this->pubreadyCalls[0][2]['headers']['X-Pubready-Journal']);
        $this->assertFalse($this->pubreadyCalls[0][2]['allow_redirects']);
    }

    // -- the role on THIS submission ------------------------------------------

    public function testTheRoleIsReadFromThisUsersAssignmentsOnThisSubmissionOnce(): void
    {
        $this->assignedAs(65536);
        $controller = $this->controller();

        $this->assertTrue($controller->mayAccess());
        $this->assertTrue($controller->mayAccess());
        $controller->page(42);

        $this->assertCount(1, DB::$queries);
        $query = DB::$queries[0];
        $this->assertContains(['where', 'sa.submission_id', '=', 42], $query);
        $this->assertContains(['where', 'sa.user_id', '=', 17], $query);
        $this->assertContains(['pluck', 'ug.role_id'], $query);
        // The actor pubReady sees is the author.
        $actor = json_decode(base64_decode(strtr($this->pubreadyCalls[0][2]['headers']['X-Pubready-Actor'], '-_', '+/')), true);
        $this->assertSame(['ojsUserId' => 17, 'name' => 'Jana Novak', 'role' => 'author'], $actor);
    }

    public function testAnOutsiderOrAnUnassignedSectionEditorHasNoAccessAndPubreadyIsNeverCalled(): void
    {
        $this->assignedAs();
        // A section editor of the journal, not assigned to this submission.
        $this->request->user = new \FakeOjsUser(17, 'Jana Novak', [self::JOURNAL => [17]]);

        $controller = $this->controller();

        $this->assertFalse($controller->mayAccess());
        $this->assertSame('forbidden', $controller->page(42)['state']);
        $this->assertNull($controller->openCount(42, 2.0));
        $this->assertSame([], $this->pubreadyCalls);
    }

    public function testNobodySignedInHasNoAccessAndNoQueryIsMade(): void
    {
        $this->request->user = null;

        $this->assertFalse($this->controller()->mayAccess());
        $this->assertSame([], DB::$queries);
    }

    public function testAJournalManagerOfThisJournalIsAnEditorWithoutAnAssignment(): void
    {
        $this->assignedAs();
        $user = new \FakeOjsUser(17, 'Mia Manager', [self::JOURNAL => [16]]);
        $this->request->user = $user;

        $this->controller()->page(42);

        $this->assertContains([[16], self::JOURNAL], $user->hasRoleCalls);
        $actor = json_decode(base64_decode(strtr($this->pubreadyCalls[0][2]['headers']['X-Pubready-Actor'], '-_', '+/')), true);
        $this->assertSame('editor', $actor['role']);
    }

    public function testAManagerOfAnotherJournalIsNotAnEditorHere(): void
    {
        $this->assignedAs();
        $this->request->user = new \FakeOjsUser(17, 'Max', [7 => [16]]);

        $this->assertFalse($this->controller()->mayAccess());
    }

    public function testASiteAdminIsAnEditor(): void
    {
        $this->assignedAs();
        $user = new \FakeOjsUser(17, 'Ada Admin', [0 => [1]]);
        $this->request->user = $user;

        $this->assertSame('plugins.generic.xmlEditor.comments.tabTextEditor', $this->controller()->entryTextKey());
        $this->assertContains([[1], 0], $user->hasRoleCalls);
    }

    // -- notify editors after an author's action ------------------------------

    private function wireMail(): void
    {
        DB::$rows = [
            (object) ['user_id' => 17, 'role_id' => 65536],
            (object) ['user_id' => 30, 'role_id' => 17],
        ];
        $editor = new class () {
            public function getId()
            {
                return 30;
            }

            public function getEmail()
            {
                return 'editor@example.org';
            }

            public function getDisabled()
            {
                return false;
            }
        };
        Repo::$repos['user'] = new class ($editor) {
            public function __construct(private $editor)
            {
            }

            public function get($id)
            {
                return $id === 30 ? $this->editor : null;
            }
        };
        Repo::$repos['emailTemplate'] = new class () {
            public object $dao;

            public function __construct()
            {
                $this->dao = new class () {
                    public function defaultTemplateIsInstalled($key)
                    {
                        return true;
                    }
                };
            }

            public function getByKey($contextId, $key)
            {
                return new class () {
                    public function getLocalizedData($field, $locale)
                    {
                        return $field;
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
                        return ['en'];
                    }
                };
            }
        };
        DAORegistry::$daos['SubmissionEmailLogDAO'] = new class () {
            public function logMailable(...$args)
            {
            }
        };
    }

    public function testAnAuthorsReplyThatPubreadyFlagsMailsTheAssignedEditorWithTheAuthorsName(): void
    {
        $this->assignedAs(65536);
        $this->wireMail();
        $this->pubreadyStatus = 201;
        $this->pubreadyBody = '{"reply":{"id":"r1"},"notifyEditors":true}';

        $result = $this->controller()->act(42, 'reply', 'c1', 'Done.');

        $this->assertSame('done', $result['state']);
        $this->assertCount(1, Mail::$sent);
        $this->assertSame(30, Mail::$sent[0]->to[0]->getId());
        $this->assertSame('Jana Novak', Mail::$sent[0]->viewData['commentActorName']);
        $this->assertSame('plugins.generic.xmlEditor.commentMail.activity.replied', Mail::$sent[0]->viewData['commentActivity']);
    }

    public function testAnEditorsReplyNeverMailsTheEditors(): void
    {
        $this->assignedAs(17);
        $this->wireMail();
        $this->pubreadyStatus = 201;
        $this->pubreadyBody = '{"reply":{"id":"r1"},"notifyEditors":true}';

        $this->assertSame('done', $this->controller()->act(42, 'reply', 'c1', 'Done.')['state']);
        $this->assertSame([], Mail::$sent);
    }

    public function testAFailingMailNeverFailsTheAuthorsAction(): void
    {
        $this->captureErrorLog();
        $this->assignedAs(65536);
        $this->wireMail();
        Mail::$failure = new \RuntimeException('SMTP down for editor@example.org');
        $this->pubreadyBody = '{"comment":{"id":"c1"},"notifyEditors":true}';

        $this->assertSame('done', $this->controller()->act(42, 'resolve', 'c1', '')['state']);
        $this->assertStringNotContainsString('editor@example.org', $this->log());
    }

    // -- the dashboard tab ----------------------------------------------------

    /** Run the Template::Workflow hook as OJS does: output by reference. */
    private function runEntryHook($submission, string $page = 'workflow'): string
    {
        $this->request->requestedPage = $page;
        $smarty = new class ($submission) {
            public function __construct(private $submission)
            {
            }

            public function getTemplateVars($name)
            {
                return $name === 'submission' ? $this->submission : null;
            }
        };
        $output = '<existing>';
        $args = [[], $smarty, &$output];
        $this->assertFalse($this->plugin->addPubreadyCommentsEntry('Template::Workflow', $args));
        return $output;
    }

    public function testTheAuthorDashboardGetsATabWithTheOpenCount(): void
    {
        $this->assignedAs(65536);

        $output = $this->runEntryHook($this->submissions[42], 'authorDashboard');

        $this->assertStringStartsWith('<existing><tab id="xmlEditorPubreadyComments"', $output);
        $this->assertStringContainsString('label="plugins.generic.xmlEditor.comments.tabWithCount{&quot;count&quot;:2}"', $output);
        $this->assertStringContainsString('plugins.generic.xmlEditor.comments.tabText<', $output);
        $this->assertStringContainsString('href="https://ojs.example/index.php/current/xmlEditor/comments/42"', $output);
        // The dashboard does not wait long for pubReady.
        $this->assertSame(2.0, $this->pubreadyCalls[0][2]['timeout']);
    }

    public function testATabWithoutCountWhenPubreadyDoesNotAnswer(): void
    {
        $this->captureErrorLog();
        $this->assignedAs(17);
        $this->pubreadyFailure = new \RuntimeException('timeout');

        $output = $this->runEntryHook($this->submissions[42]);

        $this->assertStringContainsString('label="plugins.generic.xmlEditor.comments.tab"', $output);
        $this->assertStringContainsString('plugins.generic.xmlEditor.comments.tabTextEditor<', $output);
        $this->assertStringContainsString('pubReady comments list failed for submission 42 (status 0, unreachable)', $this->log());
        $this->assertStringNotContainsString(self::SECRET, $this->log());
    }

    public function testNoTabOnOtherPagesForOutsidersOtherJournalsOrWhenOff(): void
    {
        $this->assignedAs(65536);
        $this->assertSame('<existing>', $this->runEntryHook($this->submissions[42], 'submission'));

        $this->assertSame('<existing>', $this->runEntryHook(new \APP\submission\Submission(43, 9)));
        $this->assertSame('<existing>', $this->runEntryHook(null));

        $this->assignedAs();
        $this->assertSame('<existing>', $this->runEntryHook($this->submissions[42]));

        $this->assignedAs(65536);
        $this->plugin->settings[self::JOURNAL][PubreadySettings::SECRET] = '';
        $this->assertSame('<existing>', $this->runEntryHook($this->submissions[42]));

        $this->assertSame([], $this->pubreadyCalls);
    }

    public function testAFailureInTheTabNeverBreaksTheWorkflowPage(): void
    {
        $this->captureErrorLog();
        $this->request->requestedPage = 'workflow';
        $smarty = new class () {
            public function getTemplateVars($name)
            {
                throw new \LogicException('smarty exploded with secret ' . 'B6cNFdr');
            }
        };
        $output = '<existing>';
        $args = [[], $smarty, &$output];

        $this->assertFalse($this->plugin->addPubreadyCommentsEntry('Template::Workflow', $args));
        $this->assertSame('<existing>', $output);
        $this->assertStringContainsString('XML Editor pubReady comments entry error: LogicException', $this->log());
        $this->assertStringNotContainsString('B6cNFdr', $this->log());
    }

    // -- route, mailables, install file ----------------------------------------

    public function testTheCommentsOpsAreClaimedWithTheCommentsHandler(): void
    {
        foreach (['comments', 'commentAction'] as $op) {
            $handler = null;
            $args = ['xmlEditor', $op, null, &$handler];
            $this->assertTrue($this->plugin->callbackLoadHandler('LoadHandler', $args), $op);
            $this->assertInstanceOf(PubreadyCommentsHandler::class, $handler, $op);
        }
        $handler = null;
        $args = ['xmlEditor', 'commentsX', null, &$handler];
        $this->assertFalse($this->plugin->callbackLoadHandler('LoadHandler', $args));
        $this->assertNull($handler);
    }

    public function testTheMailablesHookListsBothMailsAndContinues(): void
    {
        $this->wireMail();
        $list = new class () {
            public array $items = [];

            public function push($item)
            {
                $this->items[] = $item;
            }
        };

        $this->assertFalse($this->plugin->addMailables('Mailer::Mailables', [$list]));
        $this->assertSame([
            \APP\plugins\generic\xmlEditor\mailables\CommentsSharedMail::class,
            \APP\plugins\generic\xmlEditor\mailables\CommentsAuthorActionMail::class,
        ], $list->items);
    }

    public function testTheInstallFileIsThePluginsEmailTemplates(): void
    {
        $this->assertSame('plugins/generic/xmlEditor/emailTemplates.xml', $this->plugin->getInstallEmailTemplatesFile());
        $this->assertFileExists(__DIR__ . '/../emailTemplates.xml');
    }

    // -- the comments page handler --------------------------------------------

    private function handler(): PubreadyCommentsHandler
    {
        return new PubreadyCommentsHandler($this->plugin);
    }

    private function assigned(): array
    {
        return TemplateManager::getManager()->assigned;
    }

    public function testTheHandlerIsOpenToJournalRolesOnlyAndChecksTheJournal(): void
    {
        $handler = $this->handler();
        $this->assertSame([[[1, 16, 17, 4097, 65536], ['comments', 'commentAction']]], $handler->roleAssignments);

        $args = [];
        $this->assertTrue($handler->authorize($this->request, $args, []));
        $this->assertInstanceOf(\PKP\security\authorization\ContextAccessPolicy::class, $handler->policies[0]);
    }

    /** @return array<string, array{0: array}> */
    public static function badSubmissionPaths(): array
    {
        return [
            'none' => [[]],
            'zero' => [['0']],
            'negative' => [['-1']],
            'leading zero' => [['042']],
            'not a number' => [['abc']],
            'trailing text' => [['42abc']],
            'path injection' => [['42/../43']],
            'too big for int32' => [['2147483648']],
            'eleven digits' => [['12345678901']],
        ];
    }

    /**
     * @dataProvider badSubmissionPaths
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('badSubmissionPaths')]
    public function testAMalformedSubmissionIdIsANotFoundWithoutALookup(array $args): void
    {
        try {
            $this->handler()->comments($args, $this->request);
            $this->fail('expected the 404');
        } catch (\OjsStubExit $e) {
            $this->assertSame('404', $e->getMessage());
        }
        $this->assertSame([], $this->submissionLookups);
        $this->assertSame([], $this->pubreadyCalls);
    }

    public function testASubmissionOfAnotherJournalOrAnUnknownOneIsANotFound(): void
    {
        $this->submissions[43] = new \APP\submission\Submission(43, 9);
        foreach (['43', '44'] as $id) {
            try {
                $this->handler()->comments([$id], $this->request);
                $this->fail('expected the 404 for ' . $id);
            } catch (\OjsStubExit $e) {
                $this->assertSame('404', $e->getMessage());
            }
        }
        $this->assertSame([], TemplateManager::getManager()->displayed);
    }

    public function testAnOutsiderGetsOjsAccessDeniedAndNoPageOrTitle(): void
    {
        $this->assignedAs();
        try {
            $this->handler()->comments(['42'], $this->request);
            $this->fail('expected the refusal');
        } catch (\OjsStubExit $e) {
            $this->assertSame('403', $e->getMessage());
        }
        $this->assertSame(['user.authorization.accessDenied'], $this->request->denied);
        $this->assertSame([], TemplateManager::getManager()->displayed);
        $this->assertSame([], $this->pubreadyCalls);
    }

    public function testAnOutsidersPostIsRefusedBeforeTheCsrfCheck(): void
    {
        $this->assignedAs();
        $this->request->csrf = false;

        try {
            $this->handler()->commentAction(['42'], $this->request);
            $this->fail('expected the refusal');
        } catch (\OjsStubExit $e) {
            $this->assertSame('403', $e->getMessage());
        }
        $this->assertSame([], TemplateManager::getManager()->displayed);
    }

    public function testTheAuthorSeesThePageWithTheCommentsAndABackLinkToTheDashboard(): void
    {
        $this->assignedAs(65536);
        $this->pubreadyBody = json_encode(['openCount' => 1, 'comments' => [['id' => 'c1', 'status' => 'open', 'content' => '<script>x</script>']]]);

        $this->handler()->comments(['42'], $this->request);

        $vars = $this->assigned();
        $this->assertSame(['plugins-generic-xmlEditor:templates/pubreadyComments.tpl'], TemplateManager::getManager()->displayed);
        $this->assertSame('ok', $vars['pubreadyState']);
        // Raw here; the template escapes it.
        $this->assertSame('<script>x</script>', $vars['pubreadyComments'][0]['content']);
        $this->assertSame('A <i>study</i>', $vars['pubreadySubmissionTitle']);
        $this->assertSame('https://ojs.example/authorDashboard/submission/42', $vars['pubreadyBackUrl']);
        $this->assertSame('https://ojs.example/index.php/current/xmlEditor/commentAction/42', $vars['pubreadyActionUrl']);
        $this->assertSame(['commentId' => '', 'action' => '', 'text' => ''], $vars['pubreadyKept']);
        $this->assertSame(5000, $vars['pubreadyMaxContent']);
        $this->assertSame(2000, $vars['pubreadyMaxNote']);
        $this->assertSame('xmlEditorPubreadyComments', TemplateManager::getManager()->styleSheets[0][0]);
        $this->assertSame('https://ojs.example/plugins/generic/xmlEditor/css/pubreadyComments.css', TemplateManager::getManager()->styleSheets[0][1]);
    }

    public function testAnEditorsBackLinkIsTheWorkflow(): void
    {
        $this->assignedAs(17);

        $this->handler()->comments(['42'], $this->request);

        $this->assertSame('https://ojs.example/workflow/access/42', $this->assigned()['pubreadyBackUrl']);
    }

    public function testPubreadyDownStillRendersThePageWithAFriendlyState(): void
    {
        $this->captureErrorLog();
        $this->assignedAs(65536);
        $this->pubreadyStatus = 503;
        $this->pubreadyBody = '<html>Bad gateway</html>';

        $this->handler()->comments(['42'], $this->request);

        $this->assertSame('unavailable', $this->assigned()['pubreadyState']);
        $this->assertSame([], $this->assigned()['pubreadyComments']);
        $this->assertCount(1, TemplateManager::getManager()->displayed);
        $this->assertStringContainsString('(status 503, http_error)', $this->log());
        $this->assertStringNotContainsString(self::SECRET, $this->log());
    }

    /** @return array<string, array{0: bool, 1: bool}> */
    public static function badPosts(): array
    {
        return ['a GET' => [false, true], 'a bad CSRF token' => [true, false]];
    }

    /**
     * @dataProvider badPosts
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('badPosts')]
    public function testAnActionWithoutPostOrCsrfIsA400AndNothingGoesToPubready(bool $post, bool $csrf): void
    {
        $this->assignedAs(65536);
        $this->request->post = $post;
        $this->request->csrf = $csrf;
        $this->request->userVars = ['action' => 'reply', 'commentId' => 'c1'];
        $_POST['text'] = 'hello';

        $this->handler()->commentAction(['42'], $this->request);

        $this->assertSame(400, http_response_code());
        $this->assertSame('plugins.generic.xmlEditor.comments.error.expired', $this->assigned()['pubreadyMessageKey']);
        $this->assertSame([], $this->pubreadyCalls);
    }

    public function testADoneActionRedirectsToTheCommentAndThePageSaysWhatHappened(): void
    {
        $this->assignedAs(65536);
        $this->pubreadyStatus = 201;
        $this->pubreadyBody = '{"reply":{"id":"r1"},"notifyEditors":false}';
        $this->request->userVars = ['action' => 'reply', 'commentId' => 'c1'];
        $_POST['text'] = "  Kept as typed \n";

        $this->handler()->commentAction(['42'], $this->request);

        $this->assertSame(['https://ojs.example/index.php/current/xmlEditor/comments/42#comment-c1'], $this->request->redirects);
        // The page's own notice (done=reply) says it, not an OJS notification.
        $this->assertSame([], \APP\notification\NotificationManager::$created);
        // The text goes to pubReady untrimmed.
        $this->assertSame('{"content":"  Kept as typed \n"}', $this->pubreadyCalls[0][2]['body']);
        $this->assertSame([], TemplateManager::getManager()->displayed);
    }

    public function testAFailedActionShowsThePageAgainWithTheTypedTextAndTheMessage(): void
    {
        $this->assignedAs(65536);
        $this->request->userVars = ['action' => 'reply', 'commentId' => 'c1'];
        $_POST['text'] = '   ';

        $this->handler()->commentAction(['42'], $this->request);

        $vars = $this->assigned();
        $this->assertSame('plugins.generic.xmlEditor.comments.error.content', $vars['pubreadyMessageKey']);
        $this->assertSame(['commentId' => 'c1', 'action' => 'reply', 'text' => '   '], $vars['pubreadyKept']);
        $this->assertSame([], $this->request->redirects);
        // Only the list for the page again; the blank reply never left OJS.
        $this->assertCount(1, $this->pubreadyCalls);
        $this->assertSame('GET', $this->pubreadyCalls[0][0]);
    }

    public function testATextThatIsNotAStringIsTreatedAsEmpty(): void
    {
        $this->assignedAs(65536);
        $this->request->userVars = ['action' => 'reply', 'commentId' => 'c1'];
        $_POST['text'] = ['array' => 'injection'];

        $this->handler()->commentAction(['42'], $this->request);

        $this->assertSame('', $this->assigned()['pubreadyKept']['text']);
        $this->assertSame('plugins.generic.xmlEditor.comments.error.content', $this->assigned()['pubreadyMessageKey']);
    }

    public function testARoleLostBetweenTheCheckAndTheActionRendersForbiddenWithoutTheTitle(): void
    {
        $plugin = new class () extends XmlEditorPlugin {
            public function pubreadyCommentsController($request, $submission): PubreadyCommentsController
            {
                $calls = 0;
                return new PubreadyCommentsController(null, function () use (&$calls): ?string {
                    return ++$calls === 1 ? 'author' : null;
                }, 17, 'Jana');
            }
        };
        $this->request->userVars = ['action' => 'reply', 'commentId' => 'c1'];

        (new PubreadyCommentsHandler($plugin))->commentAction(['42'], $this->request);

        $vars = $this->assigned();
        $this->assertSame(403, http_response_code());
        $this->assertSame('forbidden', $vars['pubreadyState']);
        $this->assertSame('', $vars['pubreadySubmissionTitle']);
        $this->assertSame([], $vars['pubreadyComments']);
    }

    // -- settings form --------------------------------------------------------

    private function form(array $typed): \APP\plugins\generic\xmlEditor\SettingsForm
    {
        $form = new \APP\plugins\generic\xmlEditor\SettingsForm($this->plugin, self::JOURNAL);
        $form->userVars = $typed;
        $form->readInputData();
        return $form;
    }

    public function testTheFormNeverShowsTheStoredSecret(): void
    {
        $form = new \APP\plugins\generic\xmlEditor\SettingsForm($this->plugin, self::JOURNAL);
        $form->initData();

        $this->assertSame('', $form->getData(PubreadySettings::SECRET));
        $this->assertSame('https://pubready.example', $form->getData(PubreadySettings::BASE_URL));
        $this->assertSame('jrnl-1', $form->getData(PubreadySettings::JOURNAL_ID));
    }

    public function testAValidSubmissionStoresTheNormalisedValuesAndKeepsTheSecretOnBlank(): void
    {
        $form = $this->form([PubreadySettings::BASE_URL => 'https://New.Example/', PubreadySettings::JOURNAL_ID => 'jrnl-2', PubreadySettings::SECRET => '']);

        $this->assertTrue($form->validate());
        $form->execute();

        $stored = $this->plugin->settings[self::JOURNAL];
        $this->assertSame('https://new.example', $stored[PubreadySettings::BASE_URL]);
        $this->assertSame('jrnl-2', $stored[PubreadySettings::JOURNAL_ID]);
        $this->assertSame(self::SECRET, $stored[PubreadySettings::SECRET]);
        $this->assertSame(1, $form->executed);
    }

    public function testAnInvalidSubmissionIsRefusedStoresNothingAndNeverEchoesTheTypedSecret(): void
    {
        $typedSecret = 'not-a-secret-but-typed-by-the-manager';
        $form = $this->form([PubreadySettings::BASE_URL => 'javascript:alert(1)', PubreadySettings::JOURNAL_ID => 'jrnl-2', PubreadySettings::SECRET => $typedSecret]);

        $this->assertFalse($form->validate());

        $this->assertSame('', $form->getData(PubreadySettings::SECRET));
        $this->assertSame([PubreadySettings::BASE_URL, PubreadySettings::SECRET], $form->errorFields);
        $this->assertStringNotContainsString($typedSecret, json_encode($form->errors));
        $this->assertSame([], $this->plugin->updated);
    }

    public function testTheParentFormChecksStillDecide(): void
    {
        \PKP\form\Form::$parentValid = false;
        $form = $this->form([PubreadySettings::BASE_URL => '', PubreadySettings::JOURNAL_ID => '', PubreadySettings::SECRET => '']);

        $this->assertFalse($form->validate());
        $this->assertSame([], $form->errors);
    }

    public function testEmptyingTheFieldsTurnsTheFeatureOffAndClearsTheSecret(): void
    {
        $form = $this->form([PubreadySettings::BASE_URL => '', PubreadySettings::JOURNAL_ID => '', PubreadySettings::SECRET => '']);

        $this->assertTrue($form->validate());
        $form->execute();

        $this->assertSame('', $this->plugin->settings[self::JOURNAL][PubreadySettings::SECRET]);
        $this->assertNull($this->plugin->pubreadyCommentsClient(self::JOURNAL));
    }

    public function testTheFormPageSaysWhetherASecretIsStoredButNeverWhichOne(): void
    {
        $form = new \APP\plugins\generic\xmlEditor\SettingsForm($this->plugin, self::JOURNAL);

        $this->assertSame('form html', $form->fetch($this->request));
        $assigned = TemplateManager::getManager()->assigned;
        $this->assertTrue($assigned['pubreadyHasSecret']);
        $this->assertStringNotContainsString(self::SECRET, json_encode($assigned));

        $this->plugin->settings[self::JOURNAL][PubreadySettings::SECRET] = '';
        $form->fetch($this->request);
        $this->assertFalse(TemplateManager::getManager()->assigned['pubreadyHasSecret']);
    }

    public function testTheSecretFieldIsAnEmptyPasswordField(): void
    {
        $template = (string) file_get_contents(__DIR__ . '/../templates/settingsForm.tpl');

        $this->assertMatchesRegularExpression('/\{fbvElement type="text" password="true" id="pubreadyCommentsSecret" value="" [^}]*autocomplete="off"\}/', $template);
        $this->assertStringNotContainsString('$pubreadyCommentsSecret', $template);
    }
}
