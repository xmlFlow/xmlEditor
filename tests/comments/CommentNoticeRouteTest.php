<?php

/**
 * @file plugins/generic/xmlEditor/tests/comments/CommentNoticeRouteTest.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * The comment-notice API route and its wiring. The decisions themselves are
 * pinned in CommentMailRulesTest; OJS classes cannot load here, so the glue
 * is pinned at source level: the route path, the role middleware, that the
 * decision runs before any mail, and that the plugin registers it all.
 */

use PHPUnit\Framework\TestCase;

final class CommentNoticeRouteTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private static function source(string $file): string
    {
        $path = self::ROOT . '/' . $file;
        self::assertFileExists($path);
        return (string) file_get_contents($path);
    }

    /** @return string[] every comment PHP file */
    public static function phpFiles(): array
    {
        return [
            ['comments/CommentMailRules.php'],
            ['comments/CommentMailer.php'],
            ['comments/CommentNoticeEndpoint.php'],
            ['comments/CommentNoticeController.php'],
            ['comments/mailables/CommentsSharedMail.php'],
            ['comments/mailables/CommentsAuthorActionMail.php'],
            ['XmlEditorPlugin.inc.php'],
        ];
    }

    /** @dataProvider phpFiles */
    #[\PHPUnit\Framework\Attributes\DataProvider('phpFiles')]
    public function testFileIsValidPhp(string $file): void
    {
        $this->assertFileExists(self::ROOT . '/' . $file);
        exec('php -l ' . escapeshellarg(self::ROOT . '/' . $file) . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
    }

    public function testRouteIsAPostOnSubmissionsCommentNotice(): void
    {
        $src = self::source('comments/CommentNoticeEndpoint.php');
        $this->assertMatchesRegularExpression(
            "#Route::post\\('submissions/\\{submissionId\\}/comment-notice',\\s*\\\$this->postCommentNotice\\(\\.\\.\\.\\)\\)#",
            $src
        );
        $this->assertStringContainsString("->whereNumber('submissionId')", $src);
    }

    public function testRouteIsLimitedToManagerSubEditorAndAssistantTokens(): void
    {
        $src = self::source('comments/CommentNoticeEndpoint.php');
        $this->assertMatchesRegularExpression('/roleAuthorizer\(\s*CommentMailRules::NOTICE_CALLER_ROLES\s*\)/', $src);
        // The role is re-checked in the request's context before anything else.
        $this->assertMatchesRegularExpression('/hasRole\(\s*CommentMailRules::NOTICE_CALLER_ROLES\s*,/', $src);
    }

    public function testDecisionRunsBeforeAnyMailAndAnswersSentCount(): void
    {
        $src = self::source('comments/CommentNoticeEndpoint.php');
        $decide = strpos($src, 'CommentMailRules::decideNotice(');
        $notify = strpos($src, '->notifyAuthorsShared(');
        $this->assertNotFalse($decide);
        $this->assertNotFalse($notify);
        $this->assertLessThan($notify, $decide);
        $this->assertStringContainsString("['sent' => \$sent]", $src);
        $this->assertStringContainsString("['error' => \$decision['error']]", $src);
    }

    public function testControllerUsesThePluginHandlerPathAndTheEndpoint(): void
    {
        $src = self::source('comments/CommentNoticeController.php');
        $this->assertStringContainsString('use CommentNoticeEndpoint;', $src);
        $this->assertMatchesRegularExpression("/function getHandlerPath\(\): string\s*\{\s*return 'xmlEditor';/", $src);
        $this->assertStringContainsString('$this->registerCommentNoticeRoute();', $src);
    }

    public function testMailablesCarryTheTemplateKeysAndAreConfigurable(): void
    {
        foreach ([
            'comments/mailables/CommentsSharedMail.php' => 'XMLEDITOR_COMMENTS_SHARED',
            'comments/mailables/CommentsAuthorActionMail.php' => 'XMLEDITOR_COMMENTS_AUTHOR_ACTION',
        ] as $file => $key) {
            $src = self::source($file);
            $this->assertStringContainsString("protected static ?string \$emailTemplateKey = '{$key}';", $src, $file);
            $this->assertStringContainsString('use Configurable;', $src, $file);
            $this->assertStringContainsString('use Recipient;', $src, $file);
        }
    }

    public function testPluginRegistersMailablesRouteAndTemplates(): void
    {
        $src = self::source('XmlEditorPlugin.inc.php');
        $this->assertStringContainsString("'Mailer::Mailables'", $src);
        $this->assertStringContainsString("'APIHandler::endpoints::plugin'", $src);
        $this->assertStringContainsString('CommentsSharedMail::class', $src);
        $this->assertStringContainsString('CommentsAuthorActionMail::class', $src);
        $this->assertStringContainsString('new CommentNoticeController()', $src);
        $this->assertMatchesRegularExpression("#function getInstallEmailTemplatesFile\(\)\s*\{[^}]*\}\s*return \\\$this->getPluginPath\(\) \. '/emailTemplates.xml';#", $src);
        // Hooks only where OJS has Mailables (3.4+); the old APIs stay untouched.
        $this->assertStringContainsString("class_exists('\\PKP\\mail\\Mailable')", $src);
    }
}
