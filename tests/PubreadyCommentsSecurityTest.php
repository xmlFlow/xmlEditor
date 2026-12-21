<?php

use APP\plugins\generic\xmlEditor\CommentMailer;
use APP\plugins\generic\xmlEditor\PubreadyActor;
use APP\plugins\generic\xmlEditor\PubreadyCommentsAccess;
use APP\plugins\generic\xmlEditor\PubreadyCommentsClient;
use APP\plugins\generic\xmlEditor\PubreadyCommentsController;
use APP\plugins\generic\xmlEditor\PubreadyCommentsEntry;
use APP\plugins\generic\xmlEditor\PubreadySettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyTransport.php';
require_once dirname(__FILE__) . '/../PubreadyActor.php';
require_once dirname(__FILE__) . '/../PubreadyResult.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsClient.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsView.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsController.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsAccess.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsEntry.php';
require_once dirname(__FILE__) . '/../PubreadySettings.php';
require_once dirname(__FILE__) . '/../CommentMailer.php';
require_once dirname(__FILE__) . '/support/RecordingPubreadyTransport.php';

/**
 * What a security reviewer asks of the pubReady comments: the secret stays
 * in, ids cannot be bent into another path, nobody without a role on the
 * submission reaches pubReady, everything pubReady sends is shown as text,
 * and any pubReady failure is a friendly message, never an error page.
 */
class PubreadyCommentsSecurityTest extends TestCase
{
    private const SECRET = 'B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ';
    private const ROOT = __DIR__ . '/..';

    private string $logFile;
    private string|false $previousLog;

    protected function setUp(): void
    {
        $this->logFile = (string) tempnam(sys_get_temp_dir(), 'xmle-sec');
        $this->previousLog = ini_set('error_log', $this->logFile);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->previousLog);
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

    private function client(RecordingPubreadyTransport $transport, string $secret = self::SECRET, string $journalId = 'jrnl-1'): PubreadyCommentsClient
    {
        return new PubreadyCommentsClient('https://pubready.example', $journalId, $secret, $transport, fn () => 1766309400, fn () => 'n0nce');
    }

    private static function actor(string $role = 'author'): PubreadyActor
    {
        return PubreadyActor::create(17, 'Jana Novak', $role);
    }

    /** Every form the secret could leak in: as given, as key bytes, hex and standard base64. */
    private static function secretForms(): array
    {
        $key = PubreadyCommentsClient::decodeSecret(self::SECRET);
        return [self::SECRET, $key, bin2hex($key), base64_encode($key), rtrim(base64_encode($key), '=')];
    }

    private function assertNoSecretIn(string $haystack, string $where): void
    {
        foreach (self::secretForms() as $form) {
            $this->assertStringNotContainsString($form, $haystack, $where);
        }
    }

    // -- the secret --------------------------------------------------------------

    public function testTheSecretIsInNoPartOfASignedRequest(): void
    {
        $request = $this->client(new RecordingPubreadyTransport())->signedRequest('POST', '/api/ojs-plugin/v1/submissions/42/comments/c1/replies/', self::actor(), '{"content":"x"}');

        $this->assertNoSecretIn(json_encode($request, JSON_UNESCAPED_SLASHES), 'signed request');
        $this->assertSame(64, strlen($request['headers']['X-Pubready-Signature']));
    }

    public function testTheSecretIsInNoResultAndNoLogLineWhateverPubreadyAnswers(): void
    {
        $answers = [
            [new RecordingPubreadyTransport(500, '{"error":"internal"}'), 'internal'],
            [new RecordingPubreadyTransport(401, '{"error":"invalid_signature"}'), 'invalid_signature'],
            // A transport error that quotes the request, signature and all.
            [new RecordingPubreadyTransport(0, '', new \RuntimeException('cURL failed for X-Pubready-Signature with key ' . self::SECRET)), 'unreachable'],
        ];
        foreach ($answers as [$transport, $code]) {
            $result = $this->client($transport)->listComments(42, self::actor());
            $this->assertSame($code, $result->error);
            $this->assertNoSecretIn(var_export($result, true), $code);
            $this->assertNoSecretIn(PubreadyCommentsClient::logLine('list', 42, $result), $code);
        }
    }

    public function testTheControllersDefaultLogGoesToTheErrorLogWithoutTheSecretOrTheSignature(): void
    {
        $this->captureErrorLog();
        $transport = new RecordingPubreadyTransport(0, '', new \RuntimeException('down ' . self::SECRET));
        $controller = new PubreadyCommentsController($this->client($transport), fn () => 'author', 17, 'Jana Novak');

        $this->assertSame('unavailable', $controller->page(42)['state']);

        $log = (string) file_get_contents($this->logFile);
        $this->assertStringContainsString('XML Editor: pubReady comments list failed for submission 42 (status 0, unreachable)', $log);
        $this->assertNoSecretIn($log, 'error log');
        $this->assertStringNotContainsString($transport->requests[0]['headers']['X-Pubready-Signature'], $log);
    }

    public function testAnActionWordFromOutsideCannotForgeALogLine(): void
    {
        $line = PubreadyCommentsClient::logLine("reply\nXML Editor: forged <b>", 42, \APP\plugins\generic\xmlEditor\PubreadyResult::failure(500, 'x'));

        $this->assertStringNotContainsString("\n", $line);
        $this->assertStringStartsWith('XML Editor: pubReady comments replyditorforgedb failed', $line);
    }

    // -- ids in the path ------------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function forgedCommentIds(): array
    {
        return [
            'dot dot' => ['../../submissions/43/comments/c1'],
            'slash' => ['c1/resolve'],
            'query' => ['c1?journal=other'],
            'fragment' => ['c1#x'],
            'encoded slash' => ['c1%2F..'],
            'space' => ['c 1'],
            'newline' => ["c1\n"],
            'empty' => [''],
            'too long' => [str_repeat('a', 37)],
            'non-ascii' => ['cä1'],
            'underscore' => ['c_1'],
        ];
    }

    /**
     * @dataProvider forgedCommentIds
     */
    #[DataProvider('forgedCommentIds')]
    public function testAForgedCommentIdNeverReachesPubready(string $commentId): void
    {
        $transport = new RecordingPubreadyTransport();
        $client = $this->client($transport);

        $this->assertSame('invalid_request', $client->reply(42, $commentId, self::actor(), 'Hi')->error);
        $this->assertSame('invalid_request', $client->resolve(42, $commentId, self::actor(), 'note')->error);
        $this->assertSame('invalid_request', $client->reopen(42, $commentId, self::actor())->error);
        $this->assertSame([], $transport->requests);
    }

    public function testAThirtySixCharacterUuidIsTheLongestId(): void
    {
        $transport = new RecordingPubreadyTransport(200, '{}');
        $this->client($transport)->reopen(42, '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11', self::actor());

        $this->assertSame('https://pubready.example/api/ojs-plugin/v1/submissions/42/comments/7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11/reopen/', $transport->requests[0]['url']);
    }

    /** @return array<string, array{0: int}> */
    public static function badSubmissionIds(): array
    {
        return ['zero' => [0], 'negative' => [-42], 'past int32' => [2147483648]];
    }

    /**
     * @dataProvider badSubmissionIds
     */
    #[DataProvider('badSubmissionIds')]
    public function testASubmissionIdOutOfContractNeverReachesPubready(int $submissionId): void
    {
        $transport = new RecordingPubreadyTransport();
        $client = $this->client($transport);

        $this->assertSame('invalid_request', $client->listComments($submissionId, self::actor())->error);
        $this->assertSame('invalid_request', $client->reply($submissionId, 'c1', self::actor(), 'Hi')->error);
        $this->assertSame('invalid_request', $client->resolve($submissionId, 'c1', self::actor(), null)->error);
        $this->assertSame('invalid_request', $client->reopen($submissionId, 'c1', self::actor())->error);
        $this->assertSame([], $transport->requests);
    }

    public function testTheLargestSubmissionIdIsAccepted(): void
    {
        $transport = new RecordingPubreadyTransport(200, '{"comments":[]}');
        $this->assertTrue($this->client($transport)->listComments(2147483647, self::actor())->ok);
    }

    /** @return array<string, array{0: string}> */
    public static function badJournalIds(): array
    {
        return ['slash' => ['jrnl/../x'], 'newline' => ["jrnl\n"], 'empty' => [''], 'too long' => [str_repeat('j', 65)], 'header injection' => ["j\r\nX-Evil: 1"]];
    }

    /**
     * @dataProvider badJournalIds
     */
    #[DataProvider('badJournalIds')]
    public function testABadJournalIdIsNeverSentAsAHeader(string $journalId): void
    {
        $transport = new RecordingPubreadyTransport();
        $this->assertSame('not_configured', $this->client($transport, self::SECRET, $journalId)->listComments(42, self::actor())->error);
        $this->assertSame([], $transport->requests);
    }

    // -- the pubReady origin ---------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function refusedOrigins(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:text/html,x'],
            'file' => ['file:///etc/passwd'],
            'ftp' => ['ftp://pubready.example'],
            'plain http elsewhere' => ['http://pubready.example'],
            'http to a localhost look-alike' => ['http://localhost.evil.example'],
            'credentials' => ['https://user:pw@pubready.example'],
            'path' => ['https://pubready.example/api'],
            'query' => ['https://pubready.example?x=1'],
            'fragment' => ['https://pubready.example#x'],
            'protocol relative' => ['//pubready.example'],
            'leading dot' => ['https://.pubready.example'],
            'trailing dot' => ['https://pubready.example.'],
            'double dot' => ['https://pubready..example'],
            'port zero' => ['https://pubready.example:0'],
            'port too big' => ['https://pubready.example:65536'],
            'newline' => ["https://pubready.example\n"],
            'backslash' => ['https://pubready.example\\@evil.example'],
        ];
    }

    /**
     * @dataProvider refusedOrigins
     */
    #[DataProvider('refusedOrigins')]
    public function testOnlyAnHttpsOriginIsAcceptedForPubready(string $value): void
    {
        $this->assertNull(PubreadySettings::normaliseBaseUrl($value));
        $this->assertFalse(PubreadySettings::isConfigured($value, 'jrnl-1', self::SECRET));
    }

    public function testThePortRangeIsInclusive(): void
    {
        $this->assertSame('https://pubready.example:1', PubreadySettings::normaliseBaseUrl('https://pubready.example:1'));
        $this->assertSame('https://pubready.example:65535', PubreadySettings::normaliseBaseUrl('https://pubready.example:65535'));
        $this->assertSame('http://[::1]:3000', PubreadySettings::normaliseBaseUrl('http://[::1]:3000'));
        $this->assertSame('http://127.0.0.1', PubreadySettings::normaliseBaseUrl('http://127.0.0.1/'));
    }

    // -- who reaches pubReady ----------------------------------------------------------

    /** @return array<string, array{0: list<int>, 1: list<int>, 2: bool, 3: ?string}> */
    public static function people(): array
    {
        return [
            'outsider (a reader)' => [[], [1048576], false, null],
            'author of another submission' => [[], [65536], false, null],
            'reviewer of this submission' => [[4096], [], false, null],
            'unassigned section editor' => [[], [17], false, null],
            'unassigned assistant' => [[], [4097], false, null],
            'assigned author' => [[65536], [], false, 'author'],
            'assigned section editor' => [[17], [], false, 'editor'],
            'assigned assistant' => [[4097], [], false, 'editor'],
            'journal manager' => [[], [16], false, 'editor'],
            'site admin' => [[], [], true, 'editor'],
        ];
    }

    /**
     * @dataProvider people
     */
    #[DataProvider('people')]
    public function testOnlyAuthorsAndEditorsOfTheSubmissionReachPubready(array $stage, array $context, bool $admin, ?string $role): void
    {
        $this->assertSame($role, PubreadyCommentsAccess::roleFor($stage, $context, $admin));

        $transport = new RecordingPubreadyTransport(201, '{"notifyEditors":false}');
        $controller = new PubreadyCommentsController(
            $this->client($transport),
            fn () => PubreadyCommentsAccess::roleFor($stage, $context, $admin),
            17,
            'Jana Novak',
            fn () => null
        );
        $controller->page(42);
        $controller->openCount(42, 2.0);
        $controller->act(42, 'reply', 'c1', 'Hi');

        if ($role === null) {
            $this->assertSame([], $transport->requests);
            return;
        }
        $this->assertCount(3, $transport->requests);
        foreach ($transport->requests as $request) {
            $actor = json_decode(base64_decode(strtr($request['headers']['X-Pubready-Actor'], '-_', '+/')), true);
            $this->assertSame($role, $actor['role']);
        }
    }

    public function testAnActorThatCannotBeBuiltMakesNoCall(): void
    {
        $transport = new RecordingPubreadyTransport();
        // A user whose name is nothing but control characters.
        $controller = new PubreadyCommentsController($this->client($transport), fn () => 'author', 17, "\x01\x02", fn () => null);

        $this->assertNull($controller->openCount(42, 2.0));
        $this->assertSame(['state' => 'failed', 'messageKey' => 'plugins.generic.xmlEditor.comments.unavailable'], $controller->act(42, 'reply', 'c1', 'Hi'));
        $this->assertSame('unavailable', $controller->page(42)['state']);
        $this->assertSame([], $transport->requests);
    }

    public function testTheActorKeepsTheIdNameAndRoleItWasGiven(): void
    {
        $actor = PubreadyActor::create(2147483647, 'Ed', 'editor');

        $this->assertSame(2147483647, $actor->ojsUserId());
        $this->assertSame('Ed', $actor->name());
        $this->assertSame('editor', $actor->role());
        $author = PubreadyActor::create(1, 'Al', 'author');
        $this->assertSame(1, $author->ojsUserId());
        $this->assertSame('author', $author->role());
        $this->assertNull(PubreadyActor::create(17, 'Ed', 'Editor'));
        $this->assertNull(PubreadyActor::create(17, 'Ed', 'admin'));
    }

    // -- pubReady failures are a message, not an error page --------------------------

    /** @return array<string, array{0: RecordingPubreadyTransport}> */
    public static function brokenPubready(): array
    {
        return [
            'down' => [new RecordingPubreadyTransport(0, '', new \RuntimeException('Connection refused'))],
            'timeout' => [new RecordingPubreadyTransport(0, '', new \RuntimeException('cURL error 28'))],
            '500' => [new RecordingPubreadyTransport(500, 'Internal Server Error')],
            '502 html' => [new RecordingPubreadyTransport(502, '<html><body>Bad Gateway</body></html>')],
            'invalid JSON' => [new RecordingPubreadyTransport(200, '{"comments":[')],
            'JSON list' => [new RecordingPubreadyTransport(200, '[1,2]')],
            'empty list' => [new RecordingPubreadyTransport(200, '[]')],
            'JSON string' => [new RecordingPubreadyTransport(200, '"ok"')],
            'bad signature' => [new RecordingPubreadyTransport(401, '{"error":"invalid_signature"}')],
            'clock skew' => [new RecordingPubreadyTransport(401, '{"error":"timestamp_out_of_window"}')],
            'redirect' => [new RecordingPubreadyTransport(301, '')],
        ];
    }

    /**
     * @dataProvider brokenPubready
     */
    #[DataProvider('brokenPubready')]
    public function testABrokenPubreadyGivesTheFriendlyStateAndALogLine(RecordingPubreadyTransport $transport): void
    {
        $logged = [];
        $controller = new PubreadyCommentsController($this->client($transport), fn () => 'author', 17, 'Jana Novak', function (string $line) use (&$logged): void {
            $logged[] = $line;
        });

        $page = $controller->page(42);
        ksort($page);
        $this->assertSame(['comments' => [], 'openCount' => 0, 'role' => 'author', 'state' => 'unavailable', 'status' => 200], $page);
        $this->assertNull($controller->openCount(42, 2.0));
        $this->assertSame('plugins.generic.xmlEditor.comments.unavailable', $controller->act(42, 'reopen', 'c1', '')['messageKey']);
        $this->assertCount(3, $logged);
    }

    public function testAnEmptyJsonObjectIsAValidAnswer(): void
    {
        $result = $this->client(new RecordingPubreadyTransport(200, ' {} '))->reopen(42, 'c1', self::actor());

        $this->assertTrue($result->ok);
        $this->assertSame([], $result->data);
    }

    public function testAnErrorCodeIsTakenOnlyFromAJsonObject(): void
    {
        $this->assertSame('http_error', $this->client(new RecordingPubreadyTransport(409, '["comment_not_open"]'))->reopen(42, 'c1', self::actor())->error);
        $this->assertSame('http_error', $this->client(new RecordingPubreadyTransport(409, '{"error":["x"]}'))->reopen(42, 'c1', self::actor())->error);
        $this->assertSame('http_error', $this->client(new RecordingPubreadyTransport(409, '{"error":"' . str_repeat('a', 65) . '"}'))->reopen(42, 'c1', self::actor())->error);
    }

    // -- what the page and the tab show ---------------------------------------------

    public function testEveryValueTheCommentsTemplatePrintsIsEscaped(): void
    {
        $template = (string) file_get_contents(self::ROOT . '/templates/pubreadyComments.tpl');

        preg_match_all('/\{\$[^}]*\}/', $template, $prints);
        $this->assertNotEmpty($prints[0]);
        foreach ($prints[0] as $print) {
            $this->assertMatchesRegularExpression('/^\{\$[A-Za-z0-9_.]+\|escape(\|nl2br)?\}$/', $print, 'printed without |escape: ' . $print);
        }
        // Values handed to translated texts are escaped too (key= picks the
        // text itself, from a fixed list in the controller).
        preg_match_all('/\{translate [^}]*\}/', $template, $translates);
        preg_match_all('/\b(?!key=)[a-zA-Z]+=\$[A-Za-z0-9_.]+(\|[a-z0-9]+)*/', implode("\n", $translates[0]), $params);
        $this->assertCount(9, $params[0]);
        foreach ($params[0] as $param) {
            $this->assertStringEndsWith('|escape', $param, 'translate parameter without |escape: ' . $param);
        }
        foreach (['nofilter', 'strip_unsafe_html', '{literal}', '{php}'] as $unsafe) {
            $this->assertStringNotContainsString($unsafe, $template);
        }
    }

    public function testTheCommentsTemplateLinksOnlyToOjsBuiltAddresses(): void
    {
        $template = (string) file_get_contents(self::ROOT . '/templates/pubreadyComments.tpl');

        preg_match_all('/(?:href|action|src)="([^"]*)"/', $template, $m);
        $this->assertSame(['{$pubreadyBackUrl|escape}', '{$pubreadyOpenTabUrl|escape}', '{$pubreadyResolvedTabUrl|escape}', '{$pubreadyActionUrl|escape}', '{$pubreadyActionUrl|escape}', '{$pubreadyActionUrl|escape}'], $m[1]);
        // Comment text is never turned into links.
        $this->assertDoesNotMatchRegularExpression('/\$(comment|reply)\.[A-Za-z.]*\|[^}]*(url|link|markdown)/i', $template);
    }

    public function testTheCommentsListIsInertForVue(): void
    {
        $template = (string) file_get_contents(self::ROOT . '/templates/pubreadyComments.tpl');

        $this->assertMatchesRegularExpression('/<div class="xmlEditorComments" v-pre>/', $template);
        // The whole page, heading and submission title included, sits inside that v-pre block.
        $this->assertStringContainsString('{block name="page"}' . "\n" . '<div class="xmlEditorComments" v-pre>', $template);
        $this->assertStringEndsWith('</div>' . "\n" . '{/block}' . "\n", $template);
        $this->assertSame(1, substr_count($template, ' v-pre>'));
        $this->assertLessThan(strpos($template, '<h1'), strpos($template, 'v-pre'));
    }

    public function testEveryPostFormOnThePageCarriesTheCsrfToken(): void
    {
        $template = (string) file_get_contents(self::ROOT . '/templates/pubreadyComments.tpl');

        $forms = substr_count($template, '<form ');
        $this->assertSame(3, $forms);
        // Each form's first line is {csrf} (the forms sit at different depths).
        $this->assertSame($forms, preg_match_all('/<form [^>]*method="post" action="\{\$pubreadyActionUrl\|escape\}">\n\t+\{csrf\}\n/', $template));
    }

    /** @return array<string, array{0: string}> */
    public static function nonHttpLinks(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'mixed case javascript' => ['JaVaScRiPt:alert(1)'],
            'leading space' => [' javascript:alert(1)'],
            'data' => ['data:text/html,<script>x</script>'],
            'protocol relative' => ['//evil.example/'],
            'relative' => ['/index.php/j/xmlEditor/comments/42'],
            'empty' => [''],
        ];
    }

    /**
     * @dataProvider nonHttpLinks
     */
    #[DataProvider('nonHttpLinks')]
    public function testTheDashboardTabLinksOnlyToHttpAddresses(string $url): void
    {
        $this->assertSame('', PubreadyCommentsEntry::tab('Comments', 'Text', 'Open', $url));
    }

    public function testTheDashboardTabShowsHtmlAndVueSyntaxAsText(): void
    {
        $tab = PubreadyCommentsEntry::tab('<img src=x onerror=alert(1)>', '{{ constructor.constructor("alert(1)")() }}', '"><script>', 'HTTPS://ojs.example/c?a=1&b="2"');

        $this->assertStringNotContainsString('<img', $tab);
        $this->assertStringNotContainsString('<script>', $tab);
        $this->assertStringContainsString('href="HTTPS://ojs.example/c?a=1&amp;b=&quot;2&quot;"', $tab);
        $this->assertStringContainsString('v-pre', $tab);
    }

    // -- mail --------------------------------------------------------------------

    public function testAMailVariableCannotInjectHtmlOrABackReference(): void
    {
        $vars = CommentMailer::authorActionVariables('<a href="https://evil.example">Jana</a> $1 \\0', 'replied', 'https://ojs.example/c?a=1&b=2');

        $this->assertStringNotContainsString('<a', $vars['commentActorName']);
        $this->assertStringContainsString('\\$1', $vars['commentActorName']);
        $this->assertStringContainsString('\\\\0', $vars['commentActorName']);
        $this->assertSame('https://ojs.example/c?a=1&amp;b=2', $vars['commentsUrl']);
    }

    public function testAMailFailureWhileLookingUpTheSubmissionIsLoggedAsSubmissionZero(): void
    {
        $this->captureErrorLog();
        $submission = new class () {
            public function getId()
            {
                throw new \LogicException('broken submission object');
            }
        };

        $this->assertSame(0, (new CommentMailer())->notifyAuthorsShared($submission, 1));
        $log = (string) file_get_contents($this->logFile);
        $this->assertStringContainsString('xmlEditor comment mail XMLEDITOR_COMMENTS_SHARED (submission 0): LogicException', $log);
        $this->assertStringNotContainsString('broken submission object', $log);
    }

    /** @return array<string, string> msgid => msgstr */
    private static function po(string $path): array
    {
        $text = (string) file_get_contents($path);
        preg_match_all('/^msgid "(.*)"\nmsgstr ((?:".*"\n?)+)/m', $text, $m, PREG_SET_ORDER);
        $entries = [];
        foreach ($m as $match) {
            preg_match_all('/"(.*)"/', $match[2], $parts);
            $entries[$match[1]] = stripcslashes(implode('', $parts[1]));
        }
        return $entries;
    }

    private static function placeholders(string $text): array
    {
        preg_match_all('/\{\$([A-Za-z]+)\}/', $text, $m);
        $names = array_values(array_unique($m[1]));
        sort($names);
        return $names;
    }

    public function testEnglishAndGermanMailsUseTheSamePlaceholders(): void
    {
        $en = self::po(self::ROOT . '/locale/en/emails.po');
        $de = self::po(self::ROOT . '/locale/de/emails.po');
        $keys = array_filter(array_keys($en), fn ($k) => str_contains($k, 'commentMail') || str_contains($k, 'XMLEDITOR'));
        $this->assertNotEmpty($keys);
        foreach ($keys as $key) {
            $this->assertArrayHasKey($key, $de, $key);
            $this->assertSame(self::placeholders($en[$key]), self::placeholders($de[$key]), $key);
        }
    }

    public function testEnglishAndGermanCommentTextsUseTheSamePlaceholders(): void
    {
        $en = self::po(self::ROOT . '/locale/en/locale.po');
        $de = self::po(self::ROOT . '/locale/de/locale.po');
        $checked = 0;
        foreach ($en as $key => $text) {
            if (!preg_match('/^plugins\.generic\.xmlEditor\.(comments|commentMail|settings\.pubready)/', $key) || !isset($de[$key])) {
                continue;
            }
            $this->assertSame(self::placeholders($text), self::placeholders($de[$key]), $key);
            $checked++;
        }
        $this->assertGreaterThan(20, $checked);
    }
}
