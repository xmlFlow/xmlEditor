<?php

use PHPUnit\Framework\TestCase;

/**
 * The two comment e-mails ship as OJS 3.5 Mailables with default templates in
 * en and de. These checks read the shipped files, so they run without OJS.
 */
class CommentMailTemplatesTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';

    private const KEYS = ['XMLEDITOR_COMMENTS_SHARED', 'XMLEDITOR_COMMENTS_AUTHOR_ACTION'];

    /** Variables each template may use: core ones the Mailable provides plus ours. */
    private const ALLOWED = [
        'XMLEDITOR_COMMENTS_SHARED' => ['recipientName', 'submissionTitle', 'contextName', 'commentCount', 'commentsUrl'],
        'XMLEDITOR_COMMENTS_AUTHOR_ACTION' => ['recipientName', 'submissionTitle', 'contextName', 'commentActorName', 'commentAction', 'commentsUrl'],
    ];

    public function testEmailTemplatesXmlDeclaresBothKeys(): void
    {
        $xml = simplexml_load_file(self::ROOT . '/emailTemplates.xml');
        $this->assertNotFalse($xml);
        $found = [];
        foreach ($xml->email as $email) {
            $key = (string) $email['key'];
            $found[] = $key;
            $prefix = 'emails.xmlEditor.' . ($key === 'XMLEDITOR_COMMENTS_SHARED' ? 'commentsShared' : 'commentsAuthorAction');
            $this->assertSame($prefix . '.name', (string) $email['name']);
            $this->assertSame($prefix . '.subject', (string) $email['subject']);
            $this->assertSame($prefix . '.body', (string) $email['body']);
        }
        $this->assertSame(self::KEYS, $found);
    }

    /** @return array<string, string> msgid => msgstr */
    private function po(string $locale): array
    {
        $path = self::ROOT . "/locale/$locale/emails.po";
        $this->assertFileExists($path);
        preg_match_all('/^msgid "((?:[^"\\\\]|\\\\.)*)"\nmsgstr ((?:"(?:[^"\\\\]|\\\\.)*"\n?)+)/m', file_get_contents($path), $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $entry) {
            preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $entry[2], $parts);
            $out[$entry[1]] = stripcslashes(implode('', $parts[1]));
        }
        return $out;
    }

    public function testEnglishAndGermanHaveEveryStringAndOnlyKnownVariables(): void
    {
        foreach (['en', 'de'] as $locale) {
            $po = $this->po($locale);
            foreach (['commentsShared' => self::KEYS[0], 'commentsAuthorAction' => self::KEYS[1]] as $id => $key) {
                foreach (['name', 'subject', 'body', 'description'] as $part) {
                    $msgid = "emails.xmlEditor.$id.$part";
                    $this->assertNotEmpty($po[$msgid] ?? '', "$locale $msgid");
                }
                foreach (['subject', 'body'] as $part) {
                    preg_match_all('/\{\$([A-Za-z]+)\}/', $po["emails.xmlEditor.$id.$part"], $vars);
                    foreach ($vars[1] as $var) {
                        $this->assertContains($var, self::ALLOWED[$key], "$locale $id.$part uses {\$$var}");
                    }
                }
                $body = $po["emails.xmlEditor.$id.body"];
                $this->assertStringContainsString('<a href="{$commentsUrl}">', $body, "$locale $id links the comments page");
                $this->assertStringContainsString('{$submissionTitle}', $body . $po["emails.xmlEditor.$id.subject"]);
            }
            $this->assertStringContainsString('{$commentCount}', $po['emails.xmlEditor.commentsShared.body']);
            $this->assertStringContainsString('{$commentActorName}', $po['emails.xmlEditor.commentsAuthorAction.subject']);
            $this->assertStringContainsString('{$commentAction}', $po['emails.xmlEditor.commentsAuthorAction.subject']);
            foreach (['replied', 'resolved', 'reopened'] as $action) {
                $this->assertNotEmpty($po["plugins.generic.xmlEditor.commentMail.action.$action"] ?? '', "$locale action $action");
            }
            $this->assertNotEmpty($po['plugins.generic.xmlEditor.commentMail.anAuthor'] ?? '');
        }
    }

    /** A translation that drops or adds a placeholder sends a different mail per locale. */
    public function testEnglishAndGermanUseTheSamePlaceholders(): void
    {
        $en = $this->po('en');
        $de = $this->po('de');
        $vars = function (string $text): array {
            preg_match_all('/\{\$([A-Za-z0-9_]+)\}/', $text, $m);
            $names = array_unique($m[1]);
            sort($names);
            return $names;
        };
        foreach (['commentsShared', 'commentsAuthorAction'] as $id) {
            foreach (['subject', 'body'] as $part) {
                $msgid = "emails.xmlEditor.$id.$part";
                $this->assertSame($vars($en[$msgid]), $vars($de[$msgid]), $msgid);
                $this->assertSame(substr_count($en[$msgid], '<a href="{$commentsUrl}">'), substr_count($de[$msgid], '<a href="{$commentsUrl}">'), $msgid);
            }
        }
        $this->assertSame(array_keys($en), array_keys($de), 'en and de emails.po hold the same msgids');
    }

    /** Every link in the shipped bodies is the plugin's own comments page; no other href. */
    public function testTheOnlyLinkInTheBodiesIsTheCommentsPage(): void
    {
        foreach (['en', 'de'] as $locale) {
            $po = $this->po($locale);
            foreach (['commentsShared', 'commentsAuthorAction'] as $id) {
                preg_match_all('/href="([^"]*)"/', $po["emails.xmlEditor.$id.body"], $m);
                $this->assertNotEmpty($m[1]);
                $this->assertSame(['{$commentsUrl}'], array_values(array_unique($m[1])), "$locale $id");
            }
        }
    }

    /** OJS pastes the values into the HTML as they are; hostile ones must stay inert in both languages. */
    public function testRenderedAuthorActionMailsKeepHostileValuesInert(): void
    {
        require_once self::ROOT . '/CommentMailRules.php';
        $vars = \APP\plugins\generic\xmlEditor\CommentMailRules::authorActionVariables(
            "<img src=x onerror=alert(1)>\r\nBcc: x@evil.example",
            '<b>replied</b>',
            'https://ojs.example/j/xmlEditor/pubreadyComments/42?a=1&b="2"',
            'an author'
        );
        foreach (['en', 'de'] as $locale) {
            $po = $this->po($locale);
            foreach (['subject', 'body'] as $part) {
                $html = \APP\plugins\generic\xmlEditor\CommentMailRules::render($po["emails.xmlEditor.commentsAuthorAction.$part"], $vars);
                $this->assertStringNotContainsString('<img', $html, "$locale $part");
                $this->assertStringNotContainsString('<b>', $html, "$locale $part");
                $this->assertStringNotContainsString("\n" . 'Bcc:', $html, "$locale $part");
                $this->assertStringNotContainsString('{$commentActorName}', $html);
            }
            $body = \APP\plugins\generic\xmlEditor\CommentMailRules::render($po['emails.xmlEditor.commentsAuthorAction.body'], $vars);
            $this->assertStringContainsString('href="https://ojs.example/j/xmlEditor/pubreadyComments/42?a=1&amp;b=&quot;2&quot;"', $body);
        }
    }

    public function testMailablesCarryTheTemplateKeysAndAreConfigurable(): void
    {
        $files = [
            'XMLEDITOR_COMMENTS_SHARED' => 'mailables/CommentsSharedNotifyAuthors.php',
            'XMLEDITOR_COMMENTS_AUTHOR_ACTION' => 'mailables/CommentAuthorActionNotifyEditors.php',
        ];
        foreach ($files as $key => $file) {
            $source = file_get_contents(self::ROOT . '/' . $file);
            $this->assertStringContainsString("protected static ?string \$emailTemplateKey = '$key';", $source);
            // Configurable puts it under Workflow → Emails; Recipient fills recipientName.
            $this->assertStringContainsString('use Configurable;', $source);
            $this->assertStringContainsString('use Recipient;', $source);
            $this->assertStringContainsString('public function __construct(Context $context, Submission $submission)', $source);
        }
    }

    public function testPluginRegistersTheMailablesAndTheTemplateFile(): void
    {
        $source = file_get_contents(self::ROOT . '/XmlEditorPlugin.php');
        $this->assertStringContainsString("Hook::add('Mailer::Mailables', [\$this, 'addCommentMailables']);", $source);
        $this->assertStringContainsString('CommentsSharedNotifyAuthors::class', $source);
        $this->assertStringContainsString('CommentAuthorActionNotifyEditors::class', $source);
        $this->assertMatchesRegularExpression("/function getInstallEmailTemplatesFile\(\)[^{]*\{\s*return \\\$this->getPluginPath\(\) \. '\/emailTemplates.xml';/", $source);
    }

    /**
     * version.xml is not bumped for this, so an existing install never runs
     * Installer::postInstall: the templates are installed on first use.
     */
    public function testMissingTemplatesAreInstalledOnDemand(): void
    {
        $source = file_get_contents(self::ROOT . '/XmlEditorPlugin.php');
        preg_match('/function ensureCommentMailTemplates\(.*?\n    \}/s', $source, $m);
        $this->assertNotEmpty($m, 'ensureCommentMailTemplates must exist');
        $this->assertStringContainsString('defaultTemplateIsInstalled(', $m[0]);
        $this->assertStringContainsString('installEmailTemplates(', $m[0]);
        $this->assertStringContainsString('true', $m[0], 'existing (edited) templates must be skipped');
        preg_match('/function addCommentMailables\(.*?\n    \}/s', $source, $m);
        $this->assertStringContainsString('$this->ensureCommentMailTemplates()', $m[0], 'the Emails page must find the templates');
    }
}
