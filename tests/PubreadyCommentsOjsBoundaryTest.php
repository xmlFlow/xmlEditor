<?php

use APP\core\Application;
use APP\plugins\generic\xmlEditor\GuzzlePubreadyTransport;
use APP\plugins\generic\xmlEditor\mailables\CommentsAuthorActionMail;
use APP\plugins\generic\xmlEditor\mailables\CommentsSharedMail;
use APP\plugins\generic\xmlEditor\PubreadyCommentsPage;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The thin classes between the pubReady comments and OJS: the Guzzle
 * transport, the comments page address and the two mailables. They need OJS
 * classes, so each test runs in its own process with the stand-ins of
 * support/ojs-stubs.php.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class PubreadyCommentsOjsBoundaryTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/support/ojs-stubs.php';
        require_once __DIR__ . '/../PubreadyTransport.php';
        require_once __DIR__ . '/../GuzzlePubreadyTransport.php';
        require_once __DIR__ . '/../PubreadyCommentsPage.php';
        require_once __DIR__ . '/../mailables/CommentsSharedMail.php';
        require_once __DIR__ . '/../mailables/CommentsAuthorActionMail.php';
        OjsStub::reset();
    }

    /** An OJS HTTP client that records its one request. */
    private function httpClient(int $status = 201, string $body = '{"ok":true}'): object
    {
        return new class ($status, $body) {
            public array $calls = [];

            public function __construct(private int $status, private string $body)
            {
            }

            public function request($method, $url, $options)
            {
                $this->calls[] = [$method, $url, $options];
                $status = $this->status;
                $body = $this->body;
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
    }

    private function application(?object $httpClient = null, ?object $dispatcher = null): void
    {
        Application::$instance = new class ($httpClient, $dispatcher) {
            public function __construct(public $httpClient, public $dispatcher)
            {
            }

            public function getHttpClient()
            {
                return $this->httpClient;
            }

            public function getDispatcher()
            {
                return $this->dispatcher;
            }
        };
    }

    public function testTheGuzzleTransportSendsThroughOjsWithTheClientsOptionsAndHeaders(): void
    {
        $client = $this->httpClient(201, '{"id":"r1"}');
        $this->application($client);
        $options = ['timeout' => 5.0, 'connect_timeout' => 5.0, 'allow_redirects' => false, 'verify' => true, 'http_errors' => false];

        $answer = (new GuzzlePubreadyTransport())->send('POST', 'https://pubready.example/api/x/', ['X-Pubready-Journal' => 'j1'], '{"content":"Hi"}', $options);

        $this->assertSame(['status' => 201, 'body' => '{"id":"r1"}'], $answer);
        $this->assertCount(1, $client->calls);
        [$method, $url, $sent] = $client->calls[0];
        $this->assertSame('POST', $method);
        $this->assertSame('https://pubready.example/api/x/', $url);
        $this->assertSame('{"content":"Hi"}', $sent['body']);
        $this->assertSame(['X-Pubready-Journal' => 'j1'], $sent['headers']);
        // The per-request options win over the OJS client defaults: no redirects, TLS verified.
        $this->assertFalse($sent['allow_redirects']);
        $this->assertTrue($sent['verify']);
        $this->assertFalse($sent['http_errors']);
        $this->assertSame(5.0, $sent['timeout']);
    }

    public function testTheGuzzleTransportSendsNoBodyForAGet(): void
    {
        $client = $this->httpClient(200, '{}');
        $this->application($client);

        (new GuzzlePubreadyTransport())->send('GET', 'https://pubready.example/', [], '', ['timeout' => 2.0]);

        $this->assertArrayNotHasKey('body', $client->calls[0][2]);
    }

    public function testTheGuzzleTransportLetsANetworkErrorThroughForTheClientToCatch(): void
    {
        $this->application(new class () {
            public function request($method, $url, $options)
            {
                throw new \RuntimeException('cURL error 28: timed out');
            }
        });

        $this->expectException(\RuntimeException::class);
        (new GuzzlePubreadyTransport())->send('GET', 'https://pubready.example/', [], '', []);
    }

    public function testTheCommentsPageAddressGoesThroughThePageRouter(): void
    {
        $dispatcher = new class () {
            public array $calls = [];

            public function url(...$args)
            {
                $this->calls[] = $args;
                return 'https://ojs.example/index.php/j/xmlEditor/comments/42#comment-c1';
            }
        };
        $this->application(null, $dispatcher);
        $request = new \stdClass();

        $url = PubreadyCommentsPage::url($request, 'j', 42, PubreadyCommentsPage::OP_COMMENTS, 'comment-c1');

        $this->assertSame('https://ojs.example/index.php/j/xmlEditor/comments/42#comment-c1', $url);
        $this->assertSame([$request, 'page', 'j', 'xmlEditor', 'comments', [42], null, 'comment-c1'], $dispatcher->calls[0]);
    }

    public function testTheCommentsPageAddressDefaultsToTheCommentsOpOfTheRequestsJournal(): void
    {
        $dispatcher = new class () {
            public array $calls = [];

            public function url(...$args)
            {
                $this->calls[] = $args;
                return 'u';
            }
        };
        $this->application(null, $dispatcher);

        PubreadyCommentsPage::url(null, null, 7);

        $this->assertSame([null, 'page', null, 'xmlEditor', 'comments', [7], null, null], $dispatcher->calls[0]);
    }

    public function testTheSharedMailCarriesItsVariablesAndIsBoundToItsTemplate(): void
    {
        $context = new \PKP\context\Context();
        $submission = new \APP\submission\Submission();

        $mail = new CommentsSharedMail($context, $submission, ['commentCount' => '3', 'commentsUrl' => 'https://ojs.example/c']);

        $this->assertSame([$context, $submission], $mail->constructedWith);
        $this->assertSame(['commentCount' => '3', 'commentsUrl' => 'https://ojs.example/c'], $mail->viewData);
        $config = CommentsSharedMail::staticConfig();
        $this->assertSame('XMLEDITOR_COMMENTS_SHARED', $config['emailTemplateKey']);
        // To the authors only.
        $this->assertSame([65536], $config['toRoleIds']);
        $this->assertSame(['production'], $config['groupIds']);
    }

    public function testTheAuthorActionMailCarriesItsVariablesAndGoesToEditorsOnly(): void
    {
        $vars = ['commentActorName' => 'Jana', 'commentActivity' => 'replied', 'commentsUrl' => 'https://ojs.example/c'];

        $mail = new CommentsAuthorActionMail(new \PKP\context\Context(), new \APP\submission\Submission(), $vars);

        $this->assertSame($vars, $mail->viewData);
        $config = CommentsAuthorActionMail::staticConfig();
        $this->assertSame('XMLEDITOR_COMMENTS_AUTHOR_ACTION', $config['emailTemplateKey']);
        $this->assertSame([16, 17], $config['toRoleIds']);
        $this->assertNotContains(65536, $config['toRoleIds']);
    }

    public function testTheMailablesDescribeExactlyTheVariablesTheyCarry(): void
    {
        $shared = CommentsSharedMail::getDataDescriptions();
        $action = CommentsAuthorActionMail::getDataDescriptions();

        // The core variables stay, the plugin's are added.
        $this->assertArrayHasKey('contextName', $shared);
        $this->assertArrayHasKey('contextName', $action);
        $this->assertSame(['contextName', 'commentCount', 'commentsUrl'], array_keys($shared));
        $this->assertSame(['contextName', 'commentActorName', 'commentActivity', 'commentsUrl'], array_keys($action));
        $this->assertSame('plugins.generic.xmlEditor.commentMail.variable.commentCount', $shared['commentCount']);
    }
}
