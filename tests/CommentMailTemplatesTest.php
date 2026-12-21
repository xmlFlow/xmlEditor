<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/CommentMailer.inc.php';

/**
 * The two OJS 3.3 e-mail templates: emailTemplates.xml plus the 3.3 locale
 * data (locale/<code>/emails.po), read here as plain files.
 */
class CommentMailTemplatesTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';

    /** Variables CommentMailer or SubmissionMailTemplate/MailTemplate fill in. */
    private const ALLOWED = [
        'XMLEDITOR_COMMENTS_SHARED' => ['commentCount', 'commentsUrl', 'recipientName', 'submissionTitle', 'contextName'],
        'XMLEDITOR_COMMENTS_AUTHOR_ACTION' => ['actorName', 'commentAction', 'commentsUrl', 'recipientName', 'submissionTitle', 'contextName'],
    ];

    private const REQUIRED = [
        'XMLEDITOR_COMMENTS_SHARED' => ['commentCount', 'commentsUrl', 'submissionTitle'],
        'XMLEDITOR_COMMENTS_AUTHOR_ACTION' => ['actorName', 'commentAction', 'commentsUrl', 'submissionTitle'],
    ];

    /** @return array<string, string> msgid => msgstr */
    private function po(string $locale): array
    {
        $file = self::ROOT . '/locale/' . $locale . '/emails.po';
        $this->assertFileExists($file);
        $text = (string) file_get_contents($file);
        preg_match_all('/^msgid "(.*)"\nmsgstr ((?:".*"\n?)+)/m', $text, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [, $id, $str]) {
            preg_match_all('/"(.*)"/', $str, $parts);
            $out[$id] = stripcslashes(implode('', $parts[1]));
        }
        return $out;
    }

    /** @return array<string, array<string, string>> key => attributes */
    private function templates(): array
    {
        $xml = simplexml_load_file(self::ROOT . '/emailTemplates.xml');
        $this->assertNotFalse($xml);
        $out = [];
        foreach ($xml->email as $email) {
            $attrs = [];
            foreach ($email->attributes() as $k => $v) {
                $attrs[$k] = (string) $v;
            }
            $out[$attrs['key']] = $attrs;
        }
        return $out;
    }

    public function testBothTemplatesAreDeclaredEditableAndNotDisableable(): void
    {
        $t = $this->templates();
        $this->assertSame([CommentMailer::TEMPLATE_SHARED, CommentMailer::TEMPLATE_AUTHOR_ACTION], array_keys($t));
        foreach ($t as $attrs) {
            $this->assertSame('1', $attrs['can_edit']);
            $this->assertSame('0', $attrs['can_disable']);
            foreach (['subject', 'body', 'description'] as $field) {
                $this->assertMatchesRegularExpression('/\Aemails\.xmlEditorComments[A-Za-z]+\.' . $field . '\z/', $attrs[$field]);
            }
        }
    }

    public function testEnglishAndGermanTextsExistForEveryTemplateAndUseOnlyFilledVariables(): void
    {
        foreach (CommentMailer::TEMPLATE_LOCALES as $locale) {
            $po = $this->po($locale);
            foreach ($this->templates() as $key => $attrs) {
                foreach (['subject', 'body', 'description'] as $field) {
                    $this->assertNotEmpty($po[$attrs[$field]] ?? '', "$locale $key $field");
                }
                $text = $po[$attrs['subject']] . $po[$attrs['body']];
                preg_match_all('/\{\$([A-Za-z]+)\}/', $text, $vars);
                $this->assertSame([], array_diff($vars[1], self::ALLOWED[$key]), "$locale $key: unknown variable");
                $this->assertSame([], array_diff(self::REQUIRED[$key], $vars[1]), "$locale $key: missing variable");
                $this->assertStringContainsString('href="{$commentsUrl}"', $po[$attrs['body']]);
            }
        }
    }

    public function testThePluginInstallsTheTemplatesFile(): void
    {
        $plugin = (string) file_get_contents(self::ROOT . '/XmlEditorPlugin.inc.php');
        $this->assertMatchesRegularExpression(
            "/function getInstallEmailTemplatesFile\(\)[^{]*\{\s*return \\\$this->getPluginPath\(\) \. '\/emailTemplates\.xml';/",
            $plugin
        );
    }

    /** A rendered body: OJS replaces {$name} with the (already escaped) value. */
    public function testRenderedSharedBodyCarriesEscapedValuesOnly(): void
    {
        $body = $this->po('en_US')['emails.xmlEditorCommentsShared.body'];
        $params = [
            'commentCount' => '3',
            'commentsUrl' => CommentMailer::escape('https://ojs.example/j/xmlEditor/comments/4?x="><script>'),
            'recipientName' => CommentMailer::escape('<img src=x>'),
            'submissionTitle' => CommentMailer::escape('A & B'),
            'contextName' => 'J',
        ];
        foreach ($params as $k => $v) {
            $body = str_replace('{$' . $k . '}', $v, $body);
        }
        $this->assertStringNotContainsString('<script>', $body);
        $this->assertStringNotContainsString('<img', $body);
        $this->assertStringContainsString('A &amp; B', $body);
    }
}
