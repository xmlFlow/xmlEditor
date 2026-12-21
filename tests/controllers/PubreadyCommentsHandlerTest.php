<?php

namespace APP\plugins\generic\xmlEditor\tests\controllers;

use PHPUnit\Framework\TestCase;

/**
 * Source-level checks for the pubReady comments page handler, which needs an
 * OJS bootstrap to run: routing, the access check before every pubReady call,
 * CSRF on the POST, and escaping in the template.
 */
class PubreadyCommentsHandlerTest extends TestCase
{
    private string $handler;
    private string $plugin;
    private string $template;

    protected function setUp(): void
    {
        $root = dirname(__FILE__) . '/../..';
        $this->handler = file_get_contents($root . '/controllers/PubreadyCommentsHandler.php');
        $this->plugin = file_get_contents($root . '/XmlEditorPlugin.php');
        $this->template = file_get_contents($root . '/templates/pubreadyComments.tpl');
    }

    private function methodBody(string $name): string
    {
        preg_match('/function ' . $name . '\(.*?(?=\n    (?:public|private|protected) function |\n}\s*$)/s', $this->handler, $m);
        $this->assertNotEmpty($m, "$name should be defined");
        return $m[0];
    }

    public function testPluginRoutesBothOpsToTheHandlerInstance(): void
    {
        $this->assertStringContainsString("case 'xmlEditor/pubreadyComments':", $this->plugin);
        $this->assertStringContainsString("case 'xmlEditor/pubreadyCommentsCount':", $this->plugin);
        $this->assertStringContainsString('new PubreadyCommentsHandler($this)', $this->plugin);
    }

    public function testHandlerNeedsALoggedInUserWithARoleInTheJournal(): void
    {
        $this->assertStringContainsString('new ContextAccessPolicy($request, $roleAssignments)', $this->methodBody('authorize'));
        foreach (['ROLE_ID_SITE_ADMIN', 'ROLE_ID_MANAGER', 'ROLE_ID_SUB_EDITOR', 'ROLE_ID_ASSISTANT', 'ROLE_ID_AUTHOR'] as $role) {
            $this->assertStringContainsString("Role::{$role}", $this->handler);
        }
        $this->assertStringNotContainsString('ROLE_ID_REVIEWER', $this->handler);
        $this->assertStringNotContainsString('ROLE_ID_READER', $this->handler);
    }

    /** No pubReady call may happen before the per-submission check. */
    public function testEveryOpChecksTheSubmissionBeforeCallingPubready(): void
    {
        foreach (['pubreadyComments', 'pubreadyCommentsCount'] as $op) {
            $body = $this->methodBody($op);
            $check = strpos($body, '$this->authorise(');
            $this->assertNotFalse($check, "$op must call authorise()");
            foreach (['->listComments(', '->reply(', '->resolve(', '->reopen(', '$this->client('] as $call) {
                $pos = strpos($body, $call);
                if ($pos !== false) {
                    $this->assertGreaterThan($check, $pos, "$op calls $call before authorise()");
                }
            }
        }
    }

    public function testAuthoriseUsesTheAccessRulesAndTheSubmissionsJournal(): void
    {
        $body = $this->methodBody('authorise');
        $this->assertStringContainsString("getData('contextId')", $body);
        $this->assertStringContainsString('StageAssignment::withSubmissionIds(', $body);
        $this->assertStringContainsString('->withUserId(', $body);
        $this->assertStringContainsString('PubreadyCommentsAccess::roleFor(', $body);
        $this->assertStringContainsString('PubreadyCommentsAccess::actor(', $body);
        $this->assertStringContainsString('AccessDeniedHttpException', $body);
        $this->assertStringContainsString('NotFoundHttpException', $body);
    }

    public function testPostActionsNeedTheCsrfToken(): void
    {
        $body = $this->methodBody('pubreadyComments');
        $csrf = strpos($body, '$request->checkCSRF()');
        $this->assertNotFalse($csrf);
        $this->assertLessThan(strpos($body, '$this->runAction('), $csrf);
        $this->assertStringContainsString('isPost()', $body);
    }

    /**
     * OJS 3.5's PKPApplication catches only the 404 and 410 exceptions: an
     * AccessDeniedHttpException thrown out of the page op ended as an empty
     * HTTP 500. The page refuses through the router's own "not allowed" page.
     */
    public function testThePageRefusesThroughTheRouterNotAnUncaughtException(): void
    {
        $body = $this->methodBody('pubreadyComments');
        $this->assertStringNotContainsString('throw new AccessDeniedHttpException', $body);
        $this->assertMatchesRegularExpression('/catch \(AccessDeniedHttpException\)/', $body);
        $this->assertStringContainsString('$this->refuse($request)', $body);
        $this->assertStringContainsString('->handleAuthorizationFailure($request, ', $this->methodBody('refuse'));
    }

    /**
     * pubReady answers not_found for a comment the user may not see (private,
     * unshared, other submission): "changed in the meantime" was misleading.
     */
    public function testANotFoundCommentGetsItsOwnMessage(): void
    {
        $body = $this->methodBody('runAction');
        $this->assertMatchesRegularExpression("/'not_found' => 'plugins\\.generic\\.xmlEditor\\.pubreadyComments\\.error\\.notFound'/", $body);
        $this->assertDoesNotMatchRegularExpression("/'not_found'[^\\n]*error\\.changed/", $body);
    }

    public function testCountUsesAShortTimeoutAndNeverFailsThePage(): void
    {
        $body = $this->methodBody('pubreadyCommentsCount');
        $this->assertMatchesRegularExpression('/->listComments\(\$submissionId, \$actor, self::COUNT_TIMEOUT\)/', $body);
        $this->assertMatchesRegularExpression('/COUNT_TIMEOUT = [0-3](\.\d+)?;/', $this->handler);
        $this->assertStringContainsString('new JSONMessage(true', $body);
    }

    public function testFailuresAreLoggedWithoutText(): void
    {
        $this->assertStringContainsString('error_log(PubreadyCommentsClient::logLine(', $this->handler);
        $this->assertStringNotContainsString('getSetting($contextId, PubreadyCommentsSettings::SECRET)) . ', $this->handler);
    }

    public function testRealClientUsesOjsGuzzle(): void
    {
        $this->assertStringContainsString('new GuzzlePubreadyTransport(Application::get()->getHttpClient())', $this->handler);
    }

    /** backend.tpl mounts the page as a Vue template: user text must not be compiled. */
    public function testTemplateEscapesEveryValueAndIsNotCompiledByVue(): void
    {
        $this->assertStringContainsString('v-pre', $this->template);
        preg_match_all('/\{\$[^}]+\}/', $this->template, $m);
        $this->assertNotEmpty($m[0]);
        foreach ($m[0] as $output) {
            $this->assertMatchesRegularExpression('/\|escape(:"?(html|htmlall|url)"?(:"UTF-8")?)?\}$/', $output, "$output must be escaped");
        }
        $this->assertStringNotContainsString('nofilter', $this->template);
        $this->assertStringContainsString('{csrf}', $this->template);
    }

    /**
     * On backend pages core's |escape wraps "{{" in <span v-pre>; inside a
     * textarea that span would become part of the user's text. "htmlall"
     * needs the charset: core's |escape defaults to ISO-8859-1, and Smarty's
     * htmlall then converts the UTF-8 text again ("Größe" → "GrÃ¶Ãe").
     */
    public function testTextareaContentUsesHtmlallEscaping(): void
    {
        preg_match_all('/<textarea[^>]*>(.*?)<\/textarea>/s', $this->template, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $content) {
            if (str_contains($content, '{$')) {
                $this->assertStringContainsString('|escape:"htmlall":"UTF-8"}', $content);
                $this->assertStringNotContainsString('|escape}', $content);
            }
        }
    }
}
