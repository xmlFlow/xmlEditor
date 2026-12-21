<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/ErrorLogCapture.php';

/**
 * The comments page and its POST actions (PubreadyCommentsHandler and
 * PubreadyCommentsService) run end to end on the OJS 3.3 fakes in
 * tests/support/Ojs33Stubs.php: who gets in, what reaches pubReady, what the
 * page shows when pubReady fails, and which e-mails an author action sends.
 *
 * Each test runs in its own process because the fakes are global classes
 * named like core's.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class PubreadyCommentsHandlerTest extends TestCase
{
    use ErrorLogCapture;

    /** @var PubreadyCommentsWorld */
    private $w;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/support/PubreadyCommentsWorld.php';
        $this->w = PubreadyCommentsWorld::build();
        if (!defined('XMLEDITOR_PLUGIN_NAME')) {
            define('XMLEDITOR_PLUGIN_NAME', 'xmleditorplugin');
        }
        require_once __DIR__ . '/../controllers/PubreadyCommentsHandler.inc.php';
        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_POST = [];
        parent::tearDown();
    }

    /** GET comments/{id} as $userId; returns 'display', 'handle404', 'redirectLogin' or 'forbidden'. */
    private function open($userId, array $args = ['42']): string
    {
        $this->w->signIn($userId);
        return $this->outcome(function () use ($args) {
            (new PubreadyCommentsHandler())->comments($args, OjsStub::$request);
        });
    }

    /** POST commentAction/{id}; $vars are the form fields. */
    private function post($userId, array $vars, array $args = ['42'], $csrf = true, $isPost = true): string
    {
        $request = $this->w->signIn($userId);
        $request->post = $isPost;
        $request->csrf = $csrf;
        $request->userVars = $vars;
        $_POST = $vars;
        return $this->outcome(function () use ($args, $request) {
            (new PubreadyCommentsHandler())->commentAction($args, $request);
        });
    }

    private function outcome(callable $run): string
    {
        try {
            $run();
        } catch (OjsStubFatal $e) {
            return 'forbidden';
        }
        $last = end(OjsStub::$events);
        if ($last === false) {
            return 'nothing';
        }
        if (strpos($last, 'display:') === 0) {
            return 'display';
        }
        if (strpos($last, 'redirect:') === 0) {
            return 'redirect';
        }
        return $last;
    }

    private function assigned(): array
    {
        return TemplateManager::getManager()->assigned;
    }

    private function sentActor(int $call = 0): array
    {
        $header = $this->w->http->calls[$call]['options']['headers']['X-Pubready-Actor'];
        return json_decode(base64_decode(strtr($header, '-_', '+/')), true);
    }

    private function sentBody(int $call): array
    {
        return json_decode($this->w->http->calls[$call]['options']['body'], true);
    }

    // --- who gets in --------------------------------------------------------

    public function testAuthorsAndEditorsOfTheSubmissionSeeTheCommentsAsTheirRole(): void
    {
        $allowed = [
            PubreadyCommentsWorld::AUTHOR => 'author',
            PubreadyCommentsWorld::SECTION_EDITOR => 'editor',
            PubreadyCommentsWorld::ASSISTANT => 'editor',
            PubreadyCommentsWorld::MANAGER => 'editor',
            PubreadyCommentsWorld::SITE_ADMIN => 'editor',
        ];
        foreach ($allowed as $userId => $role) {
            $this->w->http->calls = [];
            $this->assertSame('display', $this->open($userId), "user $userId");
            $this->assertSame(['GET /api/ojs-plugin/v1/submissions/42/comments/'], $this->w->pubreadyCalls());
            $actor = $this->sentActor();
            $this->assertSame($userId, $actor['ojsUserId']);
            $this->assertSame($role, $actor['role'], "user $userId");
        }
    }

    public function testEveryoneElseIsRefusedBeforeAnyCallToPubready(): void
    {
        $refused = [
            PubreadyCommentsWorld::OTHER_AUTHOR,
            PubreadyCommentsWorld::UNASSIGNED_EDITOR,
            PubreadyCommentsWorld::REVIEWER,
            PubreadyCommentsWorld::READER,
            PubreadyCommentsWorld::OTHER_MANAGER,
            PubreadyCommentsWorld::NAMELESS,
        ];
        foreach ($refused as $userId) {
            OjsStub::$events = [];
            $this->assertSame('forbidden', $this->open($userId), "user $userId");
            $this->assertSame('forbidden', $this->post($userId, ['commentAction' => 'reopen', 'commentId' => 'abc']), "user $userId");
        }
        $this->assertSame([], $this->w->http->calls);
        $this->assertSame([], TemplateManager::getManager()->displayed);
    }

    public function testAStageAssignmentInAnotherJournalsGroupGivesNoRole(): void
    {
        $this->w->stages->assignments[] = new FakeOjsStageAssignment(42, PubreadyCommentsWorld::OTHER_MANAGER, 30);
        $this->assertSame('forbidden', $this->open(PubreadyCommentsWorld::OTHER_MANAGER));
        $this->assertSame([], $this->w->http->calls);
    }

    public function testASubmissionOfAnotherJournalIsTheSame404AsAMissingOne(): void
    {
        $this->assertSame('handle404', $this->open(PubreadyCommentsWorld::MANAGER, ['99']));
        $this->assertSame('handle404', $this->open(PubreadyCommentsWorld::MANAGER, ['12345']));
        $this->assertSame([], $this->w->http->calls);
    }

    public function testASubmissionIdThatIsNotACanonicalNumberIs404WithoutALookup(): void
    {
        foreach ([[], ['abc'], ['-1'], ['0'], ['042'], ['42abc'], ['4 2'], ['99999999999'], ['42/../43'], [42], [['42']]] as $args) {
            OjsStub::$events = [];
            $this->assertSame('handle404', $this->open(PubreadyCommentsWorld::AUTHOR, $args), json_encode($args));
        }
        $this->assertSame([], $this->w->submissions->asked);
        $this->assertSame([], $this->w->http->calls);
    }

    public function testNobodySignedInIsSentToTheLogin(): void
    {
        $this->assertSame('redirectLogin', $this->open(null));
        $this->assertSame([], $this->w->http->calls);
    }

    public function testWithoutAJournalThePageIs404(): void
    {
        $this->w->signIn(PubreadyCommentsWorld::AUTHOR, null);
        $service = new PubreadyCommentsService($this->w->plugin);
        $this->assertSame(['status' => 404], $service->authorise(OjsStub::$request, 42));
        $this->assertSame(['status' => 404], $service->authorise($this->w->signIn(PubreadyCommentsWorld::AUTHOR), 0));
    }

    public function testTheHandlerIsOpenOnlyToRolesThatCanHoldAnAssignment(): void
    {
        $handler = new PubreadyCommentsHandler();
        $this->assertSame(
            [[[ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR], ['comments', 'commentAction']]],
            $handler->roleAssignments
        );
        $args = [];
        $this->assertTrue($handler->authorize(OjsStub::$request, $args, $handler->roleAssignments));
        $this->assertInstanceOf(ContextAccessPolicy::class, $handler->policies[0]);
    }

    // --- the page -----------------------------------------------------------

    public function testThePageShowsTheCommentsWithALinkBackToTheAuthorDashboard(): void
    {
        $this->assertSame('display', $this->open(PubreadyCommentsWorld::AUTHOR));

        $a = $this->assigned();
        $this->assertFalse($a['unavailable']);
        $this->assertSame(1, $a['openCount']);
        $this->assertSame(PubreadyCommentsWorld::COMMENT_ID, $a['comments'][0]['id']);
        $this->assertSame('https://ojs.example/index.php/j/authorDashboard/submission/42', $a['backUrl']);
        $this->assertSame('Cells & <b>tissues</b>', $a['submissionTitle'], 'the template escapes it');
        $this->assertNull($a['errorKey']);
        $this->assertSame(['commentId' => '', 'content' => '', 'note' => ''], $a['keep']);
        $this->assertSame(['plugins-generic-xmlEditor:templates/pubreadyComments.tpl'], TemplateManager::getManager()->displayed);
        $this->assertSame(
            ['https://ojs.example/plugins/generic/xmlEditor/css/pubreadyComments.css', ['contexts' => 'backend']],
            TemplateManager::getManager()->styleSheets['xmlEditorPubreadyComments']
        );
    }

    public function testAnEditorIsLinkedBackToTheWorkflow(): void
    {
        $this->open(PubreadyCommentsWorld::SECTION_EDITOR);
        $this->assertSame('https://ojs.example/index.php/j/workflow/access/42', $this->assigned()['backUrl']);
    }

    public function testTheActorIsTheSignedInUserNeverARequestValue(): void
    {
        $request = $this->w->signIn(PubreadyCommentsWorld::AUTHOR);
        $request->userVars = ['role' => 'editor', 'ojsUserId' => '22', 'name' => 'Mallory'];
        (new PubreadyCommentsHandler())->comments(['42'], $request);

        $this->assertSame(['ojsUserId' => 17, 'name' => 'Jana <Novak>', 'role' => 'author'], $this->sentActor());
    }

    public function testWhenPubreadyFailsThePageStillRendersAndSaysCommentsAreUnavailable(): void
    {
        $failures = [
            'timeout' => new \RuntimeException('cURL error 28: Operation timed out'),
            'tls' => new \RuntimeException('cURL error 60: SSL certificate problem'),
            '500' => new FakeOjsHttpResponse(500, '{"error":"internal_error"}'),
            '502 html' => new FakeOjsHttpResponse(502, '<html>Bad gateway</html>'),
            'invalid JSON' => new FakeOjsHttpResponse(200, '{"comments":['),
            'wrong signature' => new FakeOjsHttpResponse(404, '{"error":"not_found"}'),
            'clock' => new FakeOjsHttpResponse(401, '{"error":"timestamp_out_of_window"}'),
            'rate limit' => new FakeOjsHttpResponse(429, '{"error":"rate_limited"}'),
            'redirect' => new FakeOjsHttpResponse(308, ''),
        ];
        foreach ($failures as $what => $answer) {
            TemplateManager::$instance = null;
            $this->w->http->next = $answer;
            $outcome = null;
            $log = self::errorLogOf(function () use (&$outcome) {
                $outcome = $this->open(PubreadyCommentsWorld::AUTHOR);
            });
            $this->assertSame('display', $outcome, $what);
            $this->assertStringContainsString('XML Editor pubReady comments: submission 42, status ', $log, $what);
            $this->assertStringNotContainsString(PubreadyCommentsWorld::SECRET, $log, $what);
            $this->assertStringNotContainsString('cURL', $log, "$what: only the exception class is logged");
            $a = $this->assigned();
            $this->assertTrue($a['unavailable'], $what);
            $this->assertSame([], $a['comments'], $what);
            $this->assertSame(0, $a['openCount'], $what);
            $this->assertNull($a['errorKey'], "$what: pubReady's code is never shown");
        }
    }

    public function testAnUnconfiguredOrInvalidSetupNeverCallsPubreadyButStillRenders(): void
    {
        foreach ([[null, null, null], ['http://www.pubready.app', 'j', PubreadyCommentsWorld::SECRET], ['https://www.pubready.app', 'j', 'short']] as [$url, $journal, $secret]) {
            TemplateManager::$instance = null;
            $this->w->configure($url, $journal, $secret);
            $this->assertSame('display', $this->open(PubreadyCommentsWorld::AUTHOR));
            $this->assertTrue($this->assigned()['unavailable']);
        }
        $this->assertSame([], $this->w->http->calls);
    }

    public function testTheServiceBuildsItsClientOnOjsHttpClientAndTheStoredOrigin(): void
    {
        $this->w->configure('https://PUBREADY.example:8443/', 'jrnl-1', PubreadyCommentsWorld::SECRET);
        $service = new PubreadyCommentsService($this->w->plugin);
        $config = $service->config(1);

        $this->assertSame(['baseUrl' => 'https://pubready.example:8443', 'journalId' => 'jrnl-1', 'secret' => PubreadyCommentsWorld::SECRET], $config);
        $this->assertNull($service->config(2));
        $service->client($config)->listComments(42, ['ojsUserId' => 17, 'name' => 'J', 'role' => 'author']);
        $this->assertSame('https://pubready.example:8443/api/ojs-plugin/v1/submissions/42/comments/', $this->w->http->calls[0]['url']);
        $this->assertSame('jrnl-1', $this->w->http->calls[0]['options']['headers']['X-Pubready-Journal']);
    }

    // --- POST actions -------------------------------------------------------

    public function testAnActionNeedsAPostAndTheCsrfTokenBeforeAnythingElse(): void
    {
        $this->assertSame('forbidden', $this->post(PubreadyCommentsWorld::AUTHOR, ['commentAction' => 'reopen', 'commentId' => 'abc'], ['42'], true, false));
        $this->assertSame('forbidden', $this->post(PubreadyCommentsWorld::AUTHOR, ['commentAction' => 'reopen', 'commentId' => 'abc'], ['42'], false, true));
        $this->assertSame([], $this->w->submissions->asked, 'no lookup before the CSRF check');
        $this->assertSame([], $this->w->http->calls);
    }

    public function testAnActionOnABadOrForeignSubmissionOrWithoutLoginNeverReachesPubready(): void
    {
        $vars = ['commentAction' => 'reopen', 'commentId' => 'abc'];
        $this->assertSame('handle404', $this->post(PubreadyCommentsWorld::AUTHOR, $vars, ['abc']));
        $this->assertSame('handle404', $this->post(PubreadyCommentsWorld::MANAGER, $vars, ['99']));
        $this->assertSame('redirectLogin', $this->post(null, $vars));
        $this->assertSame([], $this->w->http->calls);
    }

    public function testAReplySendsTheTypedTextUntrimmedAndRedirectsToTheComment(): void
    {
        $this->w->http->next = PubreadyCommentsWorld::actionAnswer(false, 201);
        $outcome = $this->post(PubreadyCommentsWorld::AUTHOR, [
            'commentAction' => 'reply',
            'commentId' => PubreadyCommentsWorld::COMMENT_ID,
            'content' => "  Danke \u{2013} fixed.\n",
        ]);

        $this->assertSame('redirect', $outcome);
        $this->assertSame(
            'https://ojs.example/index.php/j/xmlEditor/comments/42?done=reply#comment-' . PubreadyCommentsWorld::COMMENT_ID,
            OjsStub::$request->redirectedTo
        );
        $this->assertSame(['POST /api/ojs-plugin/v1/submissions/42/comments/' . PubreadyCommentsWorld::COMMENT_ID . '/replies/'], $this->w->pubreadyCalls());
        $this->assertSame(['content' => "  Danke \u{2013} fixed.\n"], $this->sentBody(0));
        $this->assertSame([], OjsStub::$mails);
    }

    public function testResolveAndReopenReachTheirPubreadyRoutes(): void
    {
        $this->w->http->next = PubreadyCommentsWorld::actionAnswer(false);
        $this->post(PubreadyCommentsWorld::SECTION_EDITOR, ['commentAction' => 'resolve', 'commentId' => 'abc', 'note' => ' done ']);
        $this->post(PubreadyCommentsWorld::SECTION_EDITOR, ['commentAction' => 'resolve', 'commentId' => 'abc', 'note' => '   ']);
        $this->post(PubreadyCommentsWorld::SECTION_EDITOR, ['commentAction' => 'reopen', 'commentId' => 'abc']);

        $this->assertSame([
            'POST /api/ojs-plugin/v1/submissions/42/comments/abc/resolve/',
            'POST /api/ojs-plugin/v1/submissions/42/comments/abc/resolve/',
            'POST /api/ojs-plugin/v1/submissions/42/comments/abc/reopen/',
        ], $this->w->pubreadyCalls());
        $this->assertSame(['note' => ' done '], $this->sentBody(0));
        $this->assertSame([], $this->sentBody(1), 'a blank note is no note');
        $this->assertSame('editor', $this->sentActor(2)['role']);
    }

    public function testAFailedActionRendersThePageAgainWithTheMessageAndTheTypedText(): void
    {
        $this->w->http->next = function ($method) {
            return $method === 'POST'
                ? new FakeOjsHttpResponse(409, '{"error":"comment_not_open"}')
                : PubreadyCommentsWorld::listAnswer();
        };
        $log = self::errorLogOf(function () use (&$outcome) {
            $outcome = $this->post(PubreadyCommentsWorld::AUTHOR, ['commentAction' => 'resolve', 'commentId' => 'abc', 'note' => 'my note']);
        });

        $this->assertSame('display', $outcome);
        $this->assertStringContainsString('status 409: comment_not_open', $log);
        $this->assertStringNotContainsString('my note', $log, 'typed text is never logged');
        $a = $this->assigned();
        $this->assertSame('plugins.generic.xmlEditor.comments.error.changed', $a['errorKey']);
        $this->assertSame(['commentId' => 'abc', 'content' => '', 'note' => 'my note'], $a['keep']);
        $this->assertFalse($a['unavailable'], 'the list is read again');
        $this->assertSame(['POST', 'GET'], array_column($this->w->http->calls, 'method'));
    }

    public function testAnActionWhilePubreadyIsDownSaysUnavailableAndKeepsTheText(): void
    {
        $this->w->http->next = new \RuntimeException('down');
        $log = self::errorLogOf(function () use (&$outcome) {
            $outcome = $this->post(PubreadyCommentsWorld::AUTHOR, ['commentAction' => 'reply', 'commentId' => 'abc', 'content' => 'my reply']);
        });
        $this->assertStringNotContainsString('my reply', $log);

        $this->assertSame('display', $outcome);
        $this->assertSame('plugins.generic.xmlEditor.comments.error.unavailable', $this->assigned()['errorKey']);
        $this->assertSame('my reply', $this->assigned()['keep']['content']);
        $this->assertTrue($this->assigned()['unavailable']);
    }

    public function testAnActionWithoutConfigurationOrWithAForgedCommentIdNeverReachesPubready(): void
    {
        $this->assertSame('display', $this->post(PubreadyCommentsWorld::AUTHOR, ['commentAction' => 'reply', 'commentId' => '../../x', 'content' => 'x']));
        $this->assertSame('plugins.generic.xmlEditor.comments.error.unavailable', $this->assigned()['errorKey']);
        $this->assertSame('display', $this->post(PubreadyCommentsWorld::AUTHOR, ['commentAction' => 'delete', 'commentId' => 'abc']));
        $this->assertSame(['GET', 'GET'], array_column($this->w->http->calls, 'method'), 'only the list is read');

        $this->w->http->calls = [];
        $this->w->configure(null, null, null);
        $this->assertSame('display', $this->post(PubreadyCommentsWorld::AUTHOR, ['commentAction' => 'reply', 'commentId' => 'abc', 'content' => 'x']));
        $this->assertSame('plugins.generic.xmlEditor.comments.error.unavailable', $this->assigned()['errorKey']);
        $this->assertSame([], $this->w->http->calls);
    }

    // --- the editors' e-mail after an author action ----------------------------

    public function testAnAuthorActionThatPubreadyFlagsMailsOnlyTheAssignedEditors(): void
    {
        $this->w->http->next = PubreadyCommentsWorld::actionAnswer(true, 201);
        $outcome = $this->post(PubreadyCommentsWorld::AUTHOR, ['commentAction' => 'reply', 'commentId' => 'abc', 'content' => 'Fixed.']);

        $this->assertSame('redirect', $outcome);
        // The section editor on 42 only: not the unassigned section editor,
        // not the unassigned manager, not the assistant, not the author.
        $this->assertCount(1, OjsStub::$mails);
        $mail = OjsStub::$mails[0];
        $this->assertSame('XMLEDITOR_COMMENTS_AUTHOR_ACTION', $mail['key']);
        $this->assertSame([['sara@example.org', 'Sara Section']], $mail['recipients']);
        $this->assertSame(['office@journal.example', 'Journal Office'], $mail['from']);
        $this->assertSame(CommentMailer::EVENT_AUTHOR_ACTION, $mail['eventType']);
        $this->assertSame('Jana &lt;Novak&gt;', $mail['params']['actorName']);
        $this->assertSame('replied to', $mail['params']['commentAction']);
        $this->assertSame('https://ojs.example/index.php/j/xmlEditor/comments/42', $mail['params']['commentsUrl']);
    }

    public function testNoEditorAssignedMeansNoMailAtAll(): void
    {
        $this->w->stages->assignments = array_values(array_filter($this->w->stages->assignments, function ($a) {
            return $a->userId !== PubreadyCommentsWorld::SECTION_EDITOR;
        }));
        $this->w->http->next = PubreadyCommentsWorld::actionAnswer(true);

        $this->assertSame('redirect', $this->post(PubreadyCommentsWorld::AUTHOR, ['commentAction' => 'reopen', 'commentId' => 'abc']));
        $this->assertSame([], OjsStub::$mails);
    }

    public function testNoMailWhenPubreadySaysNoOrTheActorIsAnEditor(): void
    {
        $this->w->http->next = PubreadyCommentsWorld::actionAnswer(false);
        $this->post(PubreadyCommentsWorld::AUTHOR, ['commentAction' => 'resolve', 'commentId' => 'abc']);
        $this->w->http->next = new FakeOjsHttpResponse(200, '{"comment":{},"notifyEditors":"true"}');
        $this->post(PubreadyCommentsWorld::AUTHOR, ['commentAction' => 'resolve', 'commentId' => 'abc']);
        $this->w->http->next = PubreadyCommentsWorld::actionAnswer(true);
        $this->post(PubreadyCommentsWorld::SECTION_EDITOR, ['commentAction' => 'resolve', 'commentId' => 'abc']);
        $this->post(PubreadyCommentsWorld::MANAGER, ['commentAction' => 'resolve', 'commentId' => 'abc']);

        $this->assertCount(4, $this->w->http->calls);
        $this->assertSame([], OjsStub::$mails);
    }

    public function testAFailingMailNeverFailsTheAuthorsAction(): void
    {
        $this->w->http->next = PubreadyCommentsWorld::actionAnswer(true);
        OjsStub::$mailBehaviour['send'] = new \RuntimeException('SMTP said no to sara@example.org');

        $log = self::errorLogOf(function () {
            $this->assertSame('redirect', $this->post(PubreadyCommentsWorld::AUTHOR, ['commentAction' => 'resolve', 'commentId' => 'abc']));

            // The recipient lookup itself fails (the access check still works).
            $broken = new class extends FakeOjsStageAssignmentDAO {
                public function getBySubmissionAndRoleId($submissionId, $roleId, $stageId = null, $userId = null)
                {
                    throw new \LogicException('SQL error near sara@example.org');
                }
            };
            $broken->assignments = $this->w->stages->assignments;
            $broken->userGroups = $this->w->groups;
            OjsStub::$daos['StageAssignmentDAO'] = $broken;
            $this->assertSame('redirect', $this->post(PubreadyCommentsWorld::AUTHOR, ['commentAction' => 'resolve', 'commentId' => 'abc']));
        });
        $this->assertStringContainsString('XML Editor comment mail: XMLEDITOR_COMMENTS_AUTHOR_ACTION to user 20 failed (RuntimeException)', $log);
        $this->assertStringContainsString('XML Editor comment mail: author action notice failed (LogicException)', $log);
        $this->assertStringNotContainsString('@example.org', $log);
    }
}
