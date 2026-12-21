<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/ErrorLogCapture.php';

/**
 * XmlEditorPlugin::showPubreadyComments (Template::Workflow) on the OJS 3.3
 * fakes: the "pubReady comments (N open)" tab on the author dashboard and
 * the workflow page. It appears only for a configured journal and a user who
 * may see the comments, asks pubReady with the short timeout, and never
 * breaks the OJS page.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class PubreadyCommentsEntryHookTest extends TestCase
{
    use ErrorLogCapture;

    /** @var PubreadyCommentsWorld */
    private $w;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/support/PubreadyCommentsWorld.php';
        require_once __DIR__ . '/../XmlEditorPlugin.inc.php';
        $this->w = PubreadyCommentsWorld::build(new XmlEditorPlugin());
        OjsStub::$translations = [
            'plugins.generic.xmlEditor.comments.entryWithCount' => 'pubReady comments ({$count} open)',
            'plugins.generic.xmlEditor.comments.entry' => 'pubReady comments',
            'plugins.generic.xmlEditor.comments.open' => 'Open the comments',
            'plugins.generic.xmlEditor.comments.unavailable' => 'Comments are not available right now. Please try again later.',
        ];
    }

    /** Runs the hook as $userId on $page/$args; returns [returned, output]. */
    private function hook($userId, $page = 'authorDashboard', array $args = ['42'], $before = '<tab id="x"></tab>'): array
    {
        $request = $this->w->signIn($userId);
        $request->page = $page;
        $request->args = $args;
        $output = $before;
        $hookArgs = [null, null, &$output];
        $returned = $this->w->plugin->showPubreadyComments('Template::Workflow', $hookArgs);
        return [$returned, $output];
    }

    public function testAnAuthorSeesTheTabWithTheOpenCountAfterTheExistingOutput(): void
    {
        $this->w->http->next = PubreadyCommentsWorld::listAnswer(null, 2);
        [$returned, $output] = $this->hook(PubreadyCommentsWorld::AUTHOR);

        $this->assertFalse($returned, 'other Template::Workflow hooks still run');
        $this->assertSame(
            '<tab id="x"></tab>'
            . '<tab id="xmlEditorPubreadyComments" label="pubReady comments (2 open)">'
            . '<div class="xmlEditor-pubready-comments" v-pre>'
            . '<p><a href="https://ojs.example/index.php/j/xmlEditor/comments/42">Open the comments</a></p>'
            . '</div></tab>',
            $output
        );
        $this->assertSame(['GET /api/ojs-plugin/v1/submissions/42/comments/'], $this->w->pubreadyCalls());
        $options = $this->w->http->calls[0]['options'];
        $this->assertSame(2, $options['timeout'], 'the dashboard is not held up for 5 s');
        $this->assertSame(2, $options['connect_timeout']);
    }

    public function testAnAssignedEditorSeesItOnTheWorkflowPage(): void
    {
        [, $output] = $this->hook(PubreadyCommentsWorld::SECTION_EDITOR, 'workflow', ['42', '5']);
        $this->assertStringContainsString('label="pubReady comments (1 open)"', $output);
        $actor = json_decode(base64_decode(strtr($this->w->http->calls[0]['options']['headers']['X-Pubready-Actor'], '-_', '+/')), true);
        $this->assertSame('editor', $actor['role']);
    }

    public function testWhenPubreadyDoesNotAnswerTheTabSaysSo(): void
    {
        $this->w->http->next = new \RuntimeException('cURL error 28');
        $output = null;
        self::errorLogOf(function () use (&$output) {
            [, $output] = $this->hook(PubreadyCommentsWorld::AUTHOR);
        });

        $this->assertStringContainsString('label="pubReady comments"', $output);
        $this->assertStringContainsString('<p>Comments are not available right now. Please try again later.</p>', $output);
        $this->assertStringContainsString('href="https://ojs.example/index.php/j/xmlEditor/comments/42"', $output);
    }

    public function testNoTabAndNoCallForAnyoneWhoMayNotSeeTheComments(): void
    {
        foreach ([
            PubreadyCommentsWorld::OTHER_AUTHOR,
            PubreadyCommentsWorld::UNASSIGNED_EDITOR,
            PubreadyCommentsWorld::REVIEWER,
            PubreadyCommentsWorld::READER,
            null,
        ] as $userId) {
            $this->assertSame([false, '<tab id="x"></tab>'], $this->hook($userId), var_export($userId, true));
        }
        $this->assertSame([], $this->w->http->calls);
    }

    public function testNoTabOnOtherPagesOrWithoutASubmission(): void
    {
        $this->assertSame([false, ''], $this->hook(PubreadyCommentsWorld::AUTHOR, 'submissions', ['42'], ''));
        $this->assertSame([false, ''], $this->hook(PubreadyCommentsWorld::AUTHOR, 'authorDashboard', [], ''));
        $this->assertSame([false, ''], $this->hook(PubreadyCommentsWorld::AUTHOR, 'authorDashboard', ['42x'], ''));
        $this->assertSame([false, ''], $this->hook(PubreadyCommentsWorld::MANAGER, 'workflow', ['99'], ''), 'another journal');
        $this->assertSame([], $this->w->http->calls);
    }

    public function testNoTabWhenTheFeatureIsOff(): void
    {
        $this->w->configure('', '', '');
        $this->assertSame([false, ''], $this->hook(PubreadyCommentsWorld::AUTHOR, 'authorDashboard', ['42'], ''));
        $this->assertSame([], $this->w->http->calls);
    }

    public function testNoTabWithoutAJournal(): void
    {
        $request = $this->w->signIn(PubreadyCommentsWorld::AUTHOR, null);
        $request->args = ['42'];
        $output = '';
        $args = [null, null, &$output];
        $this->assertFalse($this->w->plugin->showPubreadyComments('Template::Workflow', $args));
        $this->assertSame('', $output);
    }

    public function testAnErrorInsideNeverBreaksThePageAndIsLoggedByClassOnly(): void
    {
        OjsStub::$daos['RoleDAO'] = null;
        $result = null;
        $log = self::errorLogOf(function () use (&$result) {
            $result = $this->hook(PubreadyCommentsWorld::AUTHOR);
        });

        $this->assertSame([false, '<tab id="x"></tab>'], $result);
        $this->assertSame("XML Editor pubReady comments entry error: LogicException\n", preg_replace('/^\[[^\]]*\] /', '', $log));
        $this->assertSame([], $this->w->http->calls);
    }

    public function testAnUntranslatedTextShowsNoTab(): void
    {
        OjsStub::$translations['plugins.generic.xmlEditor.comments.open'] = '##plugins.generic.xmlEditor.comments.open##';
        $this->assertSame([false, ''], $this->hook(PubreadyCommentsWorld::AUTHOR, 'authorDashboard', ['42'], ''));
    }

    public static function commentsOps(): array
    {
        return ['the page' => ['comments'], 'the POST action' => ['commentAction']];
    }

    /**
     * One op per process: the route defines constants.
     *
     * @dataProvider commentsOps
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('commentsOps')]
    public function testTheCommentsPagesAreRoutedToTheCommentsHandler(string $op): void
    {
        $page = 'xmlEditor';
        $sourceFile = null;
        // OJS hands the three values in by reference.
        $args = [&$page, &$op, &$sourceFile];
        $returned = null;
        self::errorLogOf(function () use (&$returned, &$args) {
            $returned = $this->w->plugin->callbackLoadHandler('LoadHandler', $args);
        });

        $this->assertFalse($returned);
        $this->assertSame('PubreadyCommentsHandler', HANDLER_CLASS);
        $this->assertSame('xmleditorplugin', XMLEDITOR_PLUGIN_NAME);
        $this->assertSame('plugins/generic/xmlEditor/controllers/PubreadyCommentsHandler.inc.php', $sourceFile);
        $this->assertFileExists(__DIR__ . '/../controllers/PubreadyCommentsHandler.inc.php');
    }

    public function testAnyOtherPageIsLeftToOjs(): void
    {
        $page = 'xmlEditor';
        $op = 'commentsX';
        $sourceFile = null;
        $args = [&$page, &$op, &$sourceFile];
        self::errorLogOf(function () use (&$args) {
            $this->assertFalse($this->w->plugin->callbackLoadHandler('LoadHandler', $args));
        });
        $this->assertNull($sourceFile);
        $this->assertFalse(defined('HANDLER_CLASS'));
    }

    public function testThePluginInstallsItsEmailTemplatesFile(): void
    {
        $this->assertSame('plugins/generic/xmlEditor/emailTemplates.xml', $this->w->plugin->getInstallEmailTemplatesFile());
        $this->assertFileExists(__DIR__ . '/../emailTemplates.xml');
    }
}
