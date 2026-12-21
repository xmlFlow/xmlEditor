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
                $this->assertStringContainsString('{$commentsUrl}', $po[$attrs['body']]);
            }
        }
    }

    public function testEnglishAndGermanUseTheSameVariablesInSubjectAndBody(): void
    {
        $en = $this->po('en_US');
        $de = $this->po('de_DE');
        foreach ($this->templates() as $key => $attrs) {
            foreach (['subject', 'body'] as $field) {
                $this->assertSame(
                    self::variables($en[$attrs[$field]]),
                    self::variables($de[$attrs[$field]]),
                    "$key $field: en_US and de_DE differ"
                );
            }
        }
    }

    /** @return string[] the {$name} variables of a text, sorted, each once */
    private static function variables(string $text): array
    {
        preg_match_all('/\{\$([A-Za-z]+)\}/', $text, $m);
        $names = array_values(array_unique($m[1]));
        sort($names);
        return $names;
    }

    public function testThePluginInstallsTheTemplatesFile(): void
    {
        $plugin = (string) file_get_contents(self::ROOT . '/XmlEditorPlugin.inc.php');
        $this->assertMatchesRegularExpression(
            "/function getInstallEmailTemplatesFile\(\)[^{]*\{\s*return \\\$this->getPluginPath\(\) \. '\/emailTemplates\.xml';/",
            $plugin
        );
    }

    /**
     * OJS 3.3 turns every {$key} whose value is a URL into its own <a>
     * (lib/pkp/classes/mail/MailTemplate.inc.php manageURLValues), except
     * inside ="{$key}": an <a href="{$commentsUrl}">{$commentsUrl}</a> body
     * became a link inside a link. Same algorithm as core, on the real bodies.
     */
    public function testOjs33RendersOneLinkPerCommentsUrl(): void
    {
        $url = CommentMailer::escape('https://ojs.example/index.php/j/xmlEditor/comments/4');
        foreach (CommentMailer::TEMPLATE_LOCALES as $locale) {
            $po = $this->po($locale);
            foreach ($this->templates() as $key => $attrs) {
                $body = self::ojs33ManageUrlValues($po[$attrs['body']], 'commentsUrl', $url);
                $this->assertSame(1, substr_count($body, '<a '), "$locale $key: " . $body);
                $this->assertStringContainsString("href='$url'", $body);
                $this->assertDoesNotMatchRegularExpression('/<a [^>]*>[^<]*<a /', $body);
            }
        }
    }

    /** Copy of OJS 3.3 MailTemplate::manageURLValues (core, not loadable without a booted OJS). */
    private static function ojs33ManageUrlValues(string $target, string $key, string $value): string
    {
        preg_match_all('/=[\\\'"]{\\$' . preg_quote($key) . '}/', $target, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        for ($i = count($matches) - 1; $i >= 0; $i--) {
            $match = $matches[$i][0];
            $target = substr_replace($target, str_replace('{$' . $key . '}', $value, $match[0]), $match[1], strlen($match[0]));
        }
        return str_replace('{$' . $key . '}', "<a href='$value' class='$key-style-class'>$value</a>", $target);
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
