<?php

use PHPUnit\Framework\TestCase;

/**
 * The two comment e-mail templates: install file, en + de texts and the
 * Mailable classes that OJS lists under Workflow > Emails. Pinned at file
 * level, since the Mailables need a booted OJS.
 */
class CommentMailTemplatesTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';
    private const KEYS = ['XMLEDITOR_COMMENTS_SHARED', 'XMLEDITOR_COMMENTS_AUTHOR_ACTION'];

    /** Variables each template may use: core (context, submission, recipient) + the plugin's own. */
    private const ALLOWED = [
        'XMLEDITOR_COMMENTS_SHARED' => ['recipientName', 'submissionTitle', 'contextName', 'contextSignature', 'commentCount', 'commentsUrl'],
        'XMLEDITOR_COMMENTS_AUTHOR_ACTION' => ['recipientName', 'submissionTitle', 'contextName', 'contextSignature', 'commentActorName', 'commentActivity', 'commentsUrl'],
    ];

    /** @return array<string, string> msgid => msgstr of a .po file */
    private function po(string $locale): array
    {
        $path = self::ROOT . "/locale/$locale/emails.po";
        $this->assertFileExists($path);
        $text = (string) file_get_contents($path);
        preg_match_all('/^msgid "(.*)"\nmsgstr ((?:".*"\n?)+)/m', $text, $m, PREG_SET_ORDER);
        $entries = [];
        foreach ($m as $match) {
            preg_match_all('/"(.*)"/', $match[2], $parts);
            $entries[$match[1]] = stripcslashes(implode('', $parts[1]));
        }
        return $entries;
    }

    /** @return array<string, array<string, string>> key => attributes */
    private function templates(): array
    {
        $xml = simplexml_load_file(self::ROOT . '/emailTemplates.xml');
        $this->assertNotFalse($xml);
        $templates = [];
        foreach ($xml->email as $email) {
            $attrs = [];
            foreach ($email->attributes() as $name => $value) {
                $attrs[$name] = (string) $value;
            }
            $templates[$attrs['key']] = $attrs;
        }
        return $templates;
    }

    public function testInstallFileHasBothTemplates(): void
    {
        $templates = $this->templates();

        $this->assertSame(self::KEYS, array_keys($templates));
        foreach ($templates as $attrs) {
            $this->assertNotEmpty($attrs['name']);
            $this->assertNotEmpty($attrs['subject']);
            $this->assertNotEmpty($attrs['body']);
        }
    }

    public function testEveryTextExistsInEnglishAndGerman(): void
    {
        foreach (['en', 'de'] as $locale) {
            $po = $this->po($locale);
            foreach ($this->templates() as $attrs) {
                foreach (['name', 'subject', 'body'] as $field) {
                    $this->assertNotSame('', $po[$attrs[$field]] ?? '', "$locale: {$attrs[$field]}");
                }
            }
            foreach (['shared', 'authorAction'] as $mail) {
                $this->assertNotSame('', $po["plugins.generic.xmlEditor.commentMail.$mail.description"] ?? '', "$locale: $mail description");
            }
            foreach (['replied', 'resolved', 'reopened'] as $action) {
                $this->assertNotSame('', $po["plugins.generic.xmlEditor.commentMail.activity.$action"] ?? '', "$locale: $action");
            }
            foreach (['commentCount', 'commentsUrl', 'commentActorName', 'commentActivity'] as $variable) {
                $this->assertNotSame('', $po["plugins.generic.xmlEditor.commentMail.variable.$variable"] ?? '', "$locale: $variable");
            }
        }
    }

    public function testTemplatesUseOnlyVariablesTheMailProvides(): void
    {
        foreach (['en', 'de'] as $locale) {
            $po = $this->po($locale);
            foreach ($this->templates() as $key => $attrs) {
                $text = $po[$attrs['subject']] . $po[$attrs['body']];
                preg_match_all('/\{\$([A-Za-z]+)\}/', $text, $m);
                $this->assertSame([], array_values(array_diff($m[1], self::ALLOWED[$key])), "$locale $key");
                $this->assertStringContainsString('{$commentsUrl}', $po[$attrs['body']], "$locale $key links the comments page");
                $this->assertStringContainsString('{$submissionTitle}', $po[$attrs['subject']], "$locale $key names the submission");
            }
        }
    }

    public function testSharedMailNamesTheCountAndActionMailTheAuthor(): void
    {
        foreach (['en', 'de'] as $locale) {
            $po = $this->po($locale);
            $this->assertStringContainsString('{$commentCount}', $po['emails.xmlEditorCommentsShared.body']);
            $this->assertStringContainsString('{$commentActorName}', $po['emails.xmlEditorCommentsAuthorAction.subject']);
            $this->assertStringContainsString('{$commentActivity}', $po['emails.xmlEditorCommentsAuthorAction.body']);
        }
    }

    public function testMailablesAreBoundToTheirTemplates(): void
    {
        $shared = (string) file_get_contents(self::ROOT . '/mailables/CommentsSharedMail.php');
        $action = (string) file_get_contents(self::ROOT . '/mailables/CommentsAuthorActionMail.php');

        $this->assertStringContainsString("protected static ?string \$emailTemplateKey = 'XMLEDITOR_COMMENTS_SHARED';", $shared);
        $this->assertStringContainsString('protected static array $toRoleIds = [Role::ROLE_ID_AUTHOR];', $shared);
        $this->assertStringContainsString("protected static ?string \$emailTemplateKey = 'XMLEDITOR_COMMENTS_AUTHOR_ACTION';", $action);
        $this->assertStringContainsString('protected static array $toRoleIds = [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR];', $action);
        foreach ([$shared, $action] as $source) {
            $this->assertStringContainsString('use Configurable;', $source);
            $this->assertStringContainsString('use Recipient;', $source);
        }
    }

    public function testPluginRegistersTheMailablesAndTheInstallFile(): void
    {
        $plugin = (string) file_get_contents(self::ROOT . '/XmlEditorPlugin.php');

        $this->assertStringContainsString("Hook::add('Mailer::Mailables', [\$this, 'addMailables']);", $plugin);
        $this->assertStringContainsString("return \$this->getPluginPath() . '/emailTemplates.xml';", $plugin);
        $this->assertStringContainsString('CommentsSharedMail::class', $plugin);
        $this->assertStringContainsString('CommentsAuthorActionMail::class', $plugin);
        $this->assertStringContainsString('CommentMailer::ensureEmailTemplates()', $plugin);
    }
}
