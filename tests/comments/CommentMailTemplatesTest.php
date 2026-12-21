<?php

/**
 * @file plugins/generic/xmlEditor/tests/comments/CommentMailTemplatesTest.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * The two default e-mail templates (emailTemplates.xml + en/de emails.po):
 * keys, translations, the variables they use, and how they render with
 * hostile values filled in the way OJS fills them (preg_replace).
 */

use APP\plugins\generic\xmlEditor\comments\CommentMailRules;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../comments/CommentMailRules.php';

final class CommentMailTemplatesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const LOCALES = ['en', 'de'];

    /** Core OJS variables these mailables provide (Context, Submission, Recipient). */
    private const CORE_VARIABLES = ['recipientName', 'submissionTitle', 'contextName', 'contextSignature', 'submissionId'];

    private const SHARED_VARIABLES = ['commentCount', 'commentsUrl'];
    private const ACTION_VARIABLES = ['commentActorName', 'commentAction', 'commentsUrl'];

    /** @return array<string, array{name: string, subject: string, body: string}> */
    private static function templates(): array
    {
        $xml = simplexml_load_file(self::ROOT . '/emailTemplates.xml');
        self::assertNotFalse($xml);
        $out = [];
        foreach ($xml->email as $email) {
            $out[(string) $email['key']] = [
                'name' => (string) $email['name'],
                'subject' => (string) $email['subject'],
                'body' => (string) $email['body'],
            ];
        }
        return $out;
    }

    /** Minimal .po reader: msgid/msgstr pairs with continuation lines. */
    private static function po(string $locale): array
    {
        $path = self::ROOT . "/locale/{$locale}/emails.po";
        self::assertFileExists($path);
        $entries = [];
        $id = null;
        $str = null;
        $field = null;
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        $lines[] = '';
        foreach ($lines as $line) {
            if (preg_match('/^(msgid|msgstr) "(.*)"$/', $line, $m)) {
                $field = $m[1];
                if ($field === 'msgid') {
                    $id = stripcslashes($m[2]);
                } else {
                    $str = stripcslashes($m[2]);
                }
            } elseif ($field !== null && preg_match('/^"(.*)"$/', $line, $m)) {
                if ($field === 'msgid') {
                    $id .= stripcslashes($m[1]);
                } else {
                    $str .= stripcslashes($m[1]);
                }
            } elseif (trim($line) === '') {
                if ($id !== null && $id !== '' && $str !== null) {
                    $entries[$id] = $str;
                }
                $id = $str = $field = null;
            }
        }
        return $entries;
    }

    public function testTheTwoTemplatesAreDeclared(): void
    {
        $templates = self::templates();
        $this->assertSame(['XMLEDITOR_COMMENTS_SHARED', 'XMLEDITOR_COMMENTS_AUTHOR_ACTION'], array_keys($templates));
        foreach ($templates as $key => $t) {
            foreach (['name', 'subject', 'body'] as $attr) {
                $this->assertNotSame('', $t[$attr], "{$key} {$attr}");
            }
        }
    }

    public function testEveryStringIsTranslatedInEnglishAndGerman(): void
    {
        $needed = ['plugins.generic.xmlEditor.commentMail.shared.description', 'plugins.generic.xmlEditor.commentMail.authorAction.description'];
        foreach (self::templates() as $t) {
            array_push($needed, $t['name'], $t['subject'], $t['body']);
        }
        foreach (CommentMailRules::ACTIONS as $action) {
            $needed[] = 'plugins.generic.xmlEditor.commentMail.action.' . $action;
        }
        foreach (['commentCount', 'commentsUrl', 'commentActorName', 'commentAction'] as $variable) {
            $needed[] = 'emailTemplate.variable.xmlEditor.' . $variable;
        }
        foreach (self::LOCALES as $locale) {
            $po = self::po($locale);
            foreach ($needed as $msgid) {
                $this->assertArrayHasKey($msgid, $po, "{$locale}: {$msgid}");
                $this->assertNotSame('', trim($po[$msgid]), "{$locale}: {$msgid}");
            }
        }
    }

    public function testGermanIsReallyGerman(): void
    {
        $en = self::po('en');
        $de = self::po('de');
        foreach (self::templates() as $t) {
            $this->assertNotSame($en[$t['body']], $de[$t['body']]);
            $this->assertNotSame($en[$t['subject']], $de[$t['subject']]);
        }
    }

    /** @return array<string, array{string, string[]}> */
    public static function bodies(): array
    {
        return [
            'shared' => ['XMLEDITOR_COMMENTS_SHARED', self::SHARED_VARIABLES],
            'author action' => ['XMLEDITOR_COMMENTS_AUTHOR_ACTION', self::ACTION_VARIABLES],
        ];
    }

    /** @dataProvider bodies */
    #[\PHPUnit\Framework\Attributes\DataProvider('bodies')]
    public function testTemplatesUseOnlyKnownVariablesAndLinkTheCommentsPage(string $key, array $own): void
    {
        $t = self::templates()[$key];
        foreach (self::LOCALES as $locale) {
            $po = self::po($locale);
            $text = $po[$t['subject']] . "\n" . $po[$t['body']];
            preg_match_all('/\{\$(\w+)\}/', $text, $m);
            $used = array_unique($m[1]);
            $this->assertSame([], array_values(array_diff($used, array_merge($own, self::CORE_VARIABLES))), "{$locale} {$key}: unknown variable");
            foreach ($own as $variable) {
                $this->assertContains($variable, $used, "{$locale} {$key}: {$variable} unused");
            }
            $this->assertContains('submissionTitle', $used, "{$locale} {$key}");
            $this->assertStringContainsString('<a href="{$commentsUrl}">', $po[$t['body']], "{$locale} {$key}: link");
        }
    }

    public function testSharedMailRendersWithCountTitleAndLink(): void
    {
        $po = self::po('en');
        $t = self::templates()['XMLEDITOR_COMMENTS_SHARED'];
        $data = CommentMailRules::sharedMailVariables(3, 'https://j.example/index.php/j/xmlEditor/comments/42')
            + ['recipientName' => 'Jana Novák', 'submissionTitle' => 'Heat in µm-scale wires', 'contextName' => 'J', 'contextSignature' => ''];
        $subject = self::compile($po[$t['subject']], $data);
        $body = self::compile($po[$t['body']], $data);
        $this->assertStringContainsString('3', $subject);
        $this->assertStringContainsString('Heat in µm-scale wires', $body);
        $this->assertStringContainsString('<a href="https://j.example/index.php/j/xmlEditor/comments/42">', $body);
        $this->assertDoesNotMatchRegularExpression('/\{\$\w+\}/', $body . $subject);
    }

    public function testAuthorActionMailEscapesAHostileName(): void
    {
        $t = self::templates()['XMLEDITOR_COMMENTS_AUTHOR_ACTION'];
        foreach (self::LOCALES as $locale) {
            $po = self::po($locale);
            $label = $po['plugins.generic.xmlEditor.commentMail.action.replied'];
            $data = CommentMailRules::authorActionMailVariables('<script>x</script> $1 {$recipientName}', $label, 'https://j.example/c/42')
                + ['recipientName' => 'Ed', 'submissionTitle' => 'T', 'contextName' => 'J', 'contextSignature' => ''];
            $body = self::compile($po[$t['body']], $data);
            $this->assertStringNotContainsString('<script>', $body);
            $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt; &#36;1 &#123;&#36;recipientName&#125;', $body);
            $this->assertStringContainsString($label, $body);
        }
    }

    /** As PKP\mail\Mailer::compileParams(). */
    private static function compile(string $view, array $data): string
    {
        $patterns = [];
        $replacements = [];
        foreach ($data as $key => $value) {
            $patterns[] = '/\{\$' . $key . '\}/';
            $replacements[] = $value;
        }
        return preg_replace($patterns, $replacements, $view);
    }
}
