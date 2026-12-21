<?php

use PHPUnit\Framework\TestCase;

/**
 * Any user with a role in the journal reaches the handler, so the user's role
 * on THIS submission must be checked before anything is rendered: the page
 * prints the submission title, and an unpublished title of another author's
 * submission must not leak (also not on the failed-CSRF path).
 * The handler needs a running OJS, so the order is pinned in its source.
 */
class PubreadyCommentsHandlerAccessTest extends TestCase
{
    private static function method(string $name): string
    {
        $source = (string) file_get_contents(dirname(__FILE__) . '/../controllers/PubreadyCommentsHandler.php');
        if (!preg_match("/\n    (?:public|private) function $name\(/", $source, $m, PREG_OFFSET_CAPTURE)) {
            self::fail("no method $name");
        }
        $start = $m[0][1] + 1;
        $next = strpos($source, "\n    p", $start + 1);
        return substr($source, $start, $next === false ? null : $next - $start);
    }

    public static function ops(): array
    {
        return [['comments'], ['commentAction']];
    }

    /** @dataProvider ops */
    #[\PHPUnit\Framework\Attributes\DataProvider('ops')]
    public function testRefusesBeforeRendering(string $op): void
    {
        $body = self::method($op);
        $check = strpos($body, '$this->refuseWithoutAccess(');
        $this->assertNotFalse($check, "$op does not check the role on the submission");
        $this->assertLessThan(strpos($body, '$this->render('), $check, "$op renders before the role check");
        if ($op === 'commentAction') {
            $this->assertLessThan(strpos($body, 'checkCSRF()'), $check, 'the failed-CSRF page renders before the role check');
        }
    }

    /** OJS 3.4's own refusal: the "authorization denied" page, which redirects and exits. */
    public function testTheRefusalIsOjsAuthorizationDeniedWithoutThePage(): void
    {
        $body = self::method('refuseWithoutAccess');
        $this->assertStringContainsString('->mayAccess()', $body);
        $this->assertStringContainsString('->handleAuthorizationFailure($request, ', $body);
        $this->assertStringContainsString('exit;', $body);
        $this->assertStringNotContainsString('render(', $body);
    }

    public function testAForbiddenPageNeverCarriesTheTitle(): void
    {
        $render = self::method('render');
        $this->assertMatchesRegularExpression("/'pubreadySubmissionTitle' => \\\$page\\['state'\\] === 'forbidden'\\s*\\?\\s*''/", $render);
    }

    /**
     * Contract §3.3: reply and note texts reach pubReady unchanged. OJS's
     * getUserVar() trims every string, so an author's leading indent or
     * trailing newline would be lost; the handler reads them from $_POST.
     */
    public function testTheTextIsReadUntrimmedFromPost(): void
    {
        $body = self::method('commentAction');
        $this->assertStringContainsString("\$text = \$_POST['text'] ?? null;", $body);
        $this->assertStringNotContainsString("getUserVar('text')", $body);
    }

    /**
     * backend.tpl's #app is compiled by Vue 2, which drops a <style> in the
     * page; the rules travel as a stylesheet, as on 3.3 and 3.5.
     */
    public function testTheStylesAreAStylesheetNotAStyleTagInThePage(): void
    {
        $root = dirname(__FILE__) . '/../';
        $this->assertStringNotContainsString('<style', (string) file_get_contents($root . 'templates/pubreadyComments.tpl'));
        $css = (string) @file_get_contents($root . 'css/pubreadyComments.css');
        foreach (['.xmlEditorComments__comment ', '.xmlEditorComments__status ', '.xmlEditorComments__quote ', '.xmlEditorComments__error '] as $rule) {
            $this->assertStringContainsString($rule, $css);
        }
        $render = self::method('render');
        $add = strpos($render, "\$templateMgr->addStyleSheet(");
        $this->assertNotFalse($add);
        $this->assertStringContainsString("'/css/pubreadyComments.css'", $render);
        $this->assertStringContainsString("['contexts' => 'backend']", $render);
        $this->assertLessThan(strpos($render, '->display('), $add);
    }

    /**
     * Without it PKPHandler::setupTemplate() never calls setupBackendPage():
     * the page came without the backend scripts and styles and rendered as a
     * blank "Loading" page (found once the 404 was fixed).
     */
    public function testTheCommentsPageIsABackendPage(): void
    {
        $source = (string) file_get_contents(dirname(__FILE__) . '/../controllers/PubreadyCommentsHandler.php');
        $this->assertMatchesRegularExpression('/\n    public \$_isBackendPage = true;/', $source);
    }
}
