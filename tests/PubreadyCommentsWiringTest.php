<?php

use PHPUnit\Framework\TestCase;

/**
 * Source-level contract of the pubReady comments wiring. The handler, hook
 * and form need a running OJS, so these tests pin the order of checks and
 * the escaping (as PluginSigningHooksTest does for the signing hooks).
 */
class PubreadyCommentsWiringTest extends TestCase
{
    private static function read($relative)
    {
        return file_get_contents(dirname(__FILE__) . '/../' . $relative);
    }

    private static function method($source, $name, $length = 3000)
    {
        $start = strpos($source, 'function ' . $name . '(');
        return $start === false ? '' : substr($source, $start, $length);
    }

    public function testThePagesAreRoutedToTheirOwnHandler(): void
    {
        $plugin = self::read('XmlEditorPlugin.inc.php');
        $this->assertStringContainsString("case 'xmlEditor/comments':", $plugin);
        $this->assertStringContainsString("case 'xmlEditor/commentAction':", $plugin);
        $this->assertStringContainsString("define('HANDLER_CLASS', 'PubreadyCommentsHandler');", $plugin);
        $this->assertStringContainsString("'PubreadyCommentsHandler.inc.php'", $plugin);
    }

    public function testAnActionChecksMethodAndCsrfThenTheUserBeforeCallingPubready(): void
    {
        $handler = self::read('controllers/PubreadyCommentsHandler.inc.php');
        $action = self::method($handler, 'commentAction');

        $csrf = strpos($action, '$request->checkCSRF()');
        $post = strpos($action, '$request->isPost()');
        $auth = strpos($action, '$this->authorised(');
        $call = strpos($action, 'PubreadyCommentsActions::perform(');

        $this->assertNotFalse($csrf);
        $this->assertNotFalse($post);
        $this->assertNotFalse($auth);
        $this->assertNotFalse($call);
        $this->assertLessThan($auth, $csrf);
        $this->assertLessThan($call, $auth);
        // The actor comes from the authorisation, never from the request.
        $this->assertStringContainsString("\$access['actor']", $action);
        $this->assertStringNotContainsString("getUserVar('role')", $handler);
        $this->assertStringNotContainsString("getUserVar('submissionId')", $handler);
    }

    public function testTheListIsOnlyFetchedAfterAuthorisation(): void
    {
        $handler = self::read('controllers/PubreadyCommentsHandler.inc.php');
        $comments = self::method($handler, 'comments', 600);
        $this->assertLessThan(strpos($comments, '$this->render('), strpos($comments, '$this->authorised('));

        $authorised = self::method($handler, 'authorised', 600);
        $this->assertStringContainsString("if (\$access['status'] !== 200)", $authorised);
    }

    public function testTheTemplateEscapesEveryValueAndKeepsVueAway(): void
    {
        $tpl = self::read('templates/pubreadyComments.tpl');

        $this->assertStringNotContainsString('nofilter', $tpl);
        $this->assertStringContainsString(' v-pre', $tpl);
        $this->assertStringContainsString('{csrf}', $tpl);

        preg_match_all('/\{\$[^}]+\}/', $tpl, $m);
        $this->assertNotEmpty($m[0]);
        foreach ($m[0] as $output) {
            $this->assertMatchesRegularExpression('/\|escape/', $output, $output . ' is printed without |escape');
        }
    }

    public function testTheEntryIsOnTheAuthorDashboardAndTheWorkflowPage(): void
    {
        $plugin = self::read('XmlEditorPlugin.inc.php');
        $this->assertStringContainsString("HookRegistry::register('Template::Workflow', [\$this, 'showPubreadyComments']);", $plugin);

        $hook = self::method($plugin, 'showPubreadyComments', 2600);
        $this->assertStringContainsString("['authorDashboard', 'workflow']", $hook);
        $auth = strpos($hook, '->authorise(');
        $list = strpos($hook, '->listComments(');
        $this->assertNotFalse($auth);
        $this->assertNotFalse($list);
        $this->assertLessThan($list, $auth);
        $this->assertStringContainsString('PubreadyCommentsService::ENTRY_TIMEOUT_SECONDS', $hook);
        $this->assertStringContainsString('catch (\Throwable $e)', $hook);
        $this->assertStringContainsString('return false;', $hook);
    }

    public function testTheSecretIsNeverRenderedBack(): void
    {
        $form = self::read('classes/SettingsForm.inc.php');
        $tpl = self::read('templates/settingsForm.tpl');

        $init = self::method($form, 'initData', 1500);
        $this->assertStringNotContainsString("'pubreadyCommentsSecret' => \$this->plugin->getSetting", $init);
        $this->assertStringContainsString('type="password"', $tpl);
        $this->assertStringContainsString('id="pubreadyCommentsSecret"', $tpl);
        $this->assertStringNotContainsString('$pubreadyCommentsSecret', $tpl);
        $this->assertStringContainsString('autocomplete="new-password"', $tpl);
    }

    public function testTheFormValidatesAndSavesThroughTheSettingsRules(): void
    {
        $form = self::read('classes/SettingsForm.inc.php');
        $this->assertStringContainsString('PubreadyCommentsSettings::resolveSave(', $form);
        $this->assertMatchesRegularExpression("/readUserVars\\(\\[[^\\]]*'pubreadyCommentsSecret'/s", $form);
        foreach (['pubreadyBaseUrl', 'pubreadyJournalId', 'pubreadyCommentsSecret'] as $field) {
            $this->assertStringContainsString("'$field'", $form);
        }
    }

    public function testEveryNewLocaleKeyExists(): void
    {
        foreach (['locale/en_US/locale.po', 'locale/de_DE/locale.po'] as $file) {
            $this->assertLocaleKeys($file);
        }
    }

    private function assertLocaleKeys(string $file): void
    {
        $po = self::read($file);
        foreach ([
            'plugins.generic.xmlEditor.comments.title',
            'plugins.generic.xmlEditor.comments.entryWithCount',
            'plugins.generic.xmlEditor.comments.entry',
            'plugins.generic.xmlEditor.comments.open',
            'plugins.generic.xmlEditor.comments.unavailable',
            'plugins.generic.xmlEditor.comments.none',
            'plugins.generic.xmlEditor.comments.back',
            'plugins.generic.xmlEditor.comments.section',
            'plugins.generic.xmlEditor.comments.status.open',
            'plugins.generic.xmlEditor.comments.status.resolved',
            'plugins.generic.xmlEditor.comments.status.wont_fix',
            'plugins.generic.xmlEditor.comments.resolvedBy',
            'plugins.generic.xmlEditor.comments.resolvedNote',
            'plugins.generic.xmlEditor.comments.viaOjs',
            'plugins.generic.xmlEditor.comments.replies',
            'plugins.generic.xmlEditor.comments.reply',
            'plugins.generic.xmlEditor.comments.replyLabel',
            'plugins.generic.xmlEditor.comments.resolve',
            'plugins.generic.xmlEditor.comments.noteLabel',
            'plugins.generic.xmlEditor.comments.reopen',
            'plugins.generic.xmlEditor.comments.error.unavailable',
            'plugins.generic.xmlEditor.comments.error.content',
            'plugins.generic.xmlEditor.comments.error.note',
            'plugins.generic.xmlEditor.comments.error.changed',
            'plugins.generic.xmlEditor.settings.pubready',
            'plugins.generic.xmlEditor.settings.pubready.description',
            'plugins.generic.xmlEditor.settings.pubready.baseUrl',
            'plugins.generic.xmlEditor.settings.pubready.journalId',
            'plugins.generic.xmlEditor.settings.pubready.secret',
            'plugins.generic.xmlEditor.settings.pubready.secretStored',
            'plugins.generic.xmlEditor.settings.pubready.baseUrlInvalid',
            'plugins.generic.xmlEditor.settings.pubready.journalIdInvalid',
            'plugins.generic.xmlEditor.settings.pubready.secretInvalid',
        ] as $key) {
            $this->assertStringContainsString('msgid "' . $key . '"', $po, $file . ': ' . $key);
        }
    }

    public function testTheUnavailableTextIsTheContractText(): void
    {
        $this->assertStringContainsString(
            'msgstr "Comments are not available right now. Please try again later."',
            self::read('locale/en_US/locale.po')
        );
    }

    public function testTheActionHandsTheEditorsMailToPerform(): void
    {
        $handler = self::read('controllers/PubreadyCommentsHandler.inc.php');
        $action = self::method($handler, 'commentAction');
        $this->assertStringContainsString("import('plugins.generic.xmlEditor.classes.CommentMailer');", $action);
        $this->assertMatchesRegularExpression(
            '/new CommentMailer\(\$request\)\)->notifyEditorsAuthorAction\(\$submission, \(string\) \$actor\[\'name\'\], \$action\)/',
            $action
        );
        $this->assertMatchesRegularExpression('/\$access\[\'actor\'\],\s*\$notifyEditors\s*\);/', $action);
    }

    public function testTheMailLinkIsTheRegisteredCommentsPage(): void
    {
        $plugin = self::read('XmlEditorPlugin.inc.php');
        $this->assertStringContainsString("case 'xmlEditor/comments':", $plugin);
        $handler = self::read('controllers/PubreadyCommentsHandler.inc.php');
        $this->assertStringContainsString("\$request->url(null, 'xmlEditor', 'comments', [(int) \$submissionId], \$params, \$anchor)", $handler);
        $mailer = self::method(self::read('classes/CommentMailer.inc.php'), 'commentsUrl', 800);
        $this->assertMatchesRegularExpression("/ROUTE_PAGE,.*?'xmlEditor',\\s*'comments',\\s*\\[\\(int\\) \\\$submission->getId\\(\\)\\]/s", $mailer);
    }

    /**
     * Contract §3.3: reply and note texts reach pubReady unchanged. OJS's
     * getUserVar() trims every string, so an author's leading indent or
     * trailing newline would be lost; the handler reads them from $_POST.
     */
    public function testReplyAndNoteTextsAreReadUntrimmedFromPost(): void
    {
        $action = self::method(self::read('controllers/PubreadyCommentsHandler.inc.php'), 'commentAction');
        $this->assertStringContainsString("'content' => \$_POST['content'] ?? null,", $action);
        $this->assertStringContainsString("'note' => \$_POST['note'] ?? null,", $action);
        $this->assertStringNotContainsString("getUserVar('content')", $action);
        $this->assertStringNotContainsString("getUserVar('note')", $action);
    }
}
