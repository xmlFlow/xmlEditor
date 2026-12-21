<?php

use PHPUnit\Framework\TestCase;

/**
 * The OJS-facing classes need a booted OJS to run, so this pins what can be
 * checked without one: they compile against OJS main's real parent classes,
 * every page op exists, every op checks the user before pubReady is called,
 * and the plugin class wires the feature in.
 */
class CommentsWiringTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const NS = 'APP\\plugins\\generic\\xmlEditor\\comments\\';

    private static function source(string $file): string
    {
        return file_get_contents(self::ROOT . '/' . $file);
    }

    private static function methodBody(string $source, string $name): string
    {
        preg_match('/function ' . $name . '\(.*?(?=\n[ \t]+(?:(?:public|private|protected|static) )*function |\n}\s*$)/s', $source, $m);
        return $m[0] ?? '';
    }

    private function requireOjs(): void
    {
        $autoload = self::ROOT . '/../../../lib/pkp/lib/vendor/autoload.php';
        if (!is_file($autoload) || !is_file(self::ROOT . '/../../../lib/pkp/classes/handler/PKPHandler.php')) {
            $this->markTestSkipped('OJS is not around the plugin');
        }
        require_once $autoload;
    }

    public function testTheOjsFacingClassesCompileAgainstOjsMain(): void
    {
        $this->requireOjs();
        foreach (['CommentsHandler' => 'PKP\\handler\\PKPHandler', 'CommentsSettingsForm' => 'PKP\\form\\Form', 'AuthorComments' => null] as $class => $parent) {
            $this->assertTrue(class_exists(self::NS . $class), "$class loads");
            if ($parent) {
                $this->assertTrue(is_subclass_of(self::NS . $class, $parent), "$class extends $parent");
            }
        }
        $handler = new ReflectionClass(self::NS . 'CommentsHandler');
        foreach ((self::NS . 'CommentsHandler')::OPS as $op) {
            $this->assertTrue($handler->hasMethod($op) && $handler->getMethod($op)->isPublic(), "op $op");
        }
    }

    public function testTheOjsApisTheFeatureCallsExist(): void
    {
        $this->requireOjs();
        foreach ([
            ['PKP\\core\\PKPRequest', 'checkCSRF'],
            ['PKP\\core\\PKPRequest', 'isPost'],
            ['PKP\\core\\PKPApplication', 'getHttpClient'],
            ['PKP\\user\\User', 'hasRole'],
            ['PKP\\publication\\PKPPublication', 'getLocalizedFullTitle'],
        ] as [$class, $method]) {
            $this->assertTrue(method_exists($class, $method), "$class::$method");
        }
        // PKPTemplateManager includes Smarty plugins relative to the OJS root on load.
        $templateManager = file_get_contents(self::ROOT . '/../../../lib/pkp/classes/template/PKPTemplateManager.php');
        foreach (['addJavaScript(string $name', 'setLocaleKeys(', "const STYLE_SEQUENCE_LAST"] as $needle) {
            $this->assertStringContainsString($needle, $templateManager);
        }
        $this->assertSame(1, \PKP\security\Role::ROLE_ID_SITE_ADMIN);
        $this->assertTrue(\PKP\plugins\Hook::ABORT);
    }

    public function testEveryOpDecidesTheActorBeforeAnyPubreadyCall(): void
    {
        $handler = self::source('comments/CommentsHandler.php');
        foreach (['comments', 'commentAction', 'commentsSummary'] as $op) {
            $body = self::methodBody($handler, $op);
            $actorAt = strpos($body, '$this->actorFor(');
            $this->assertNotFalse($actorAt, "$op resolves the actor");
            foreach (['->page(', '->act(', '->summary(', 'renderPage('] as $call) {
                $at = strpos($body, $call);
                if ($at !== false) {
                    $this->assertGreaterThan($actorAt, $at, "$op: $call after the access check");
                }
            }
        }
        $this->assertStringContainsString('throw new AccessDeniedHttpException()', self::methodBody($handler, 'comments'));
        $this->assertStringContainsString('$request->checkCSRF()', self::methodBody($handler, 'commentAction'));
    }

    public function testTheActorComesFromTheSubmissionsOwnJournalAndStageAssignments(): void
    {
        $body = self::methodBody(self::source('comments/CommentsHandler.php'), 'actorFor');
        $this->assertStringContainsString("(int) \$submission->getData('contextId') === \$contextId", $body);
        $this->assertStringContainsString('CommentsAccess::roleFor(', $body);
        $stage = self::methodBody(self::source('comments/CommentsHandler.php'), 'stageRoleIds');
        $this->assertStringContainsString("->where('sa.user_id', '=', \$userId)", $stage);
        $this->assertStringContainsString("->where('sa.submission_id', '=', \$submissionId)", $stage);
    }

    public function testThePluginClassWiresTheFeature(): void
    {
        $plugin = self::source('XmlEditorPlugin.inc.php');
        $this->assertStringContainsString('AuthorComments::register($this)', self::methodBody($plugin, 'register'));
        $this->assertStringContainsString('AuthorComments::actions($this, $request)', self::methodBody($plugin, 'getActions'));
        $this->assertStringContainsString('AuthorComments::manage($this, $request)', self::methodBody($plugin, 'manage'));
    }

    public function testTheMailLinkAndTheEntryUseTheOnePageUrlHelper(): void
    {
        require_once self::ROOT . '/comments/CommentsPage.php';
        $page = self::NS . 'CommentsPage';
        $this->assertSame('xmlEditor', $page::PAGE);
        $this->assertSame('comments', $page::OP);
        $this->assertMatchesRegularExpression("/const OPS = \\[CommentsPage::OP, /", self::source('comments/CommentsHandler.php'), 'the handler serves the op the link points at');
        $this->assertStringContainsString('CommentsPage::PAGE', self::methodBody(self::source('comments/AuthorComments.php'), 'loadHandler'));
        $this->assertStringContainsString('CommentsPage::url(', self::methodBody(self::source('comments/CommentMailer.php'), 'commentsUrl'));
        $this->assertStringContainsString('CommentsPage::url(', self::methodBody(self::source('comments/CommentsHandler.php'), 'commentsSummary'));
    }

    public function testTheActionProxyMailsTheEditorsThroughTheCommentMailer(): void
    {
        $body = self::methodBody(self::source('comments/CommentsHandler.php'), 'editorNotifier');
        $this->assertStringContainsString('new CommentMailer(', $body);
        $this->assertStringContainsString('->notifyEditorsAuthorAction(', $body);
        $this->assertStringContainsString('$this->editorNotifier()', self::methodBody(self::source('comments/CommentsHandler.php'), 'commentAction'));
    }

    /**
     * Contract §3.3: reply and note texts reach pubReady unchanged. OJS's
     * getUserVar() trims every string, so an author's leading indent or
     * trailing newline would be lost; the handler reads them from $_POST.
     */
    public function testReplyAndNoteTextsAreReadUntrimmedFromPost(): void
    {
        $handler = self::source('comments/CommentsHandler.php');
        $this->assertStringContainsString("['content' => \$_POST['content'] ?? null, 'note' => \$_POST['note'] ?? null]", $handler);
        $this->assertStringNotContainsString("getUserVar('content')", $handler);
        $this->assertStringNotContainsString("getUserVar('note')", $handler);
    }

    /**
     * The page had no styles at all; a <style> inside backend.tpl's #app would
     * be dropped by the Vue compiler, so the rules travel as a stylesheet, as
     * on 3.3, 3.4 and 3.5.
     */
    public function testThePageLoadsItsStylesheet(): void
    {
        $css = (string) @file_get_contents(self::ROOT . '/css/comments.css');
        foreach (['.xmlEditorComments__comment ', '.xmlEditorComments__status ', '.xmlEditorComments__quote ', '.xmlEditorComments__message--error '] as $rule) {
            $this->assertStringContainsString($rule, $css);
        }
        foreach (['comments.tpl', 'commentsList.tpl'] as $file) {
            $this->assertStringNotContainsString('<style', self::source('templates/' . $file), $file);
        }
        $render = self::methodBody(self::source('comments/CommentsHandler.php'), 'renderPage');
        $add = strpos($render, '$templateMgr->addStyleSheet(');
        $this->assertNotFalse($add);
        $this->assertStringContainsString("'/css/comments.css'", $render);
        $this->assertStringContainsString("['contexts' => 'backend']", $render);
        $this->assertLessThan(strpos($render, '->display('), $add);
    }
}
