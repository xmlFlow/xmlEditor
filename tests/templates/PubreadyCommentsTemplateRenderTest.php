<?php

namespace APP\plugins\generic\xmlEditor\tests\templates;

use PHPUnit\Framework\TestCase;

/**
 * Renders templates/pubreadyComments.tpl with the real Smarty of the OJS
 * tree and an |escape that copies OJS 3.5's backend one
 * (PKPTemplateManager::display(): smartyEscape with its ISO-8859-1 default,
 * "{{" wrapped in v-pre spans for "html"). {translate} and {csrf} are stubs.
 * Smarty only exists inside an OJS tree; the plugin's own CI skips this.
 */
class PubreadyCommentsTemplateRenderTest extends TestCase
{
    private const EVIL = '<script>alert(1)</script><img src=x onerror=alert(2)> {{ 7*7 }} "q" \'s\' <a href="javascript:alert(3)">x</a> https://evil.example/';

    private static string $dir;

    public static function setUpBeforeClass(): void
    {
        self::$dir = sys_get_temp_dir() . '/xpc-tpl-' . getmypid() . '-' . bin2hex(random_bytes(4));
        mkdir(self::$dir . '/layouts', 0700, true);
        mkdir(self::$dir . '/compiled', 0700, true);
        file_put_contents(self::$dir . '/layouts/backend.tpl', '<main id="app">{block name="page"}{/block}</main>');
        copy(dirname(__FILE__) . '/../../templates/pubreadyComments.tpl', self::$dir . '/pubreadyComments.tpl');
    }

    public static function tearDownAfterClass(): void
    {
        if (isset(self::$dir) && is_dir(self::$dir)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::$dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir(self::$dir);
        }
    }

    protected function setUp(): void
    {
        $autoload = dirname(__FILE__) . '/../../../../../lib/pkp/lib/vendor/autoload.php';
        if (!class_exists(\Smarty::class) && is_file($autoload)) {
            require_once $autoload;
        }
        if (!class_exists(\Smarty::class)) {
            $this->markTestSkipped('Smarty is only available inside an OJS installation.');
        }
        require_once SMARTY_PLUGINS_DIR . 'modifier.escape.php';
    }

    private function render(array $vars): string
    {
        $smarty = new \Smarty();
        $smarty->setTemplateDir(self::$dir)->setCompileDir(self::$dir . '/compiled');
        $smarty->registerPlugin('function', 'translate', function (array $params): string {
            $key = $params['key'];
            unset($params['key']);
            return '[' . $key . ($params ? ' ' . json_encode($params) : '') . ']';
        });
        $smarty->registerPlugin('function', 'csrf', fn () => '<input type="hidden" name="csrfToken" value="TOKEN">');
        // PKPTemplateManager::display() on a backend page, verbatim in effect.
        $smarty->registerPlugin('modifier', 'escape', function ($string, $esc_type = 'html', $char_set = 'ISO-8859-1') {
            $result = smarty_modifier_escape($string, $esc_type, $char_set);
            if ($esc_type === 'html') {
                $result = str_replace(['{{', '}}'], ['<span v-pre>{{</span>', '<span v-pre>}}</span>'], $result);
            }
            return $result;
        });
        $smarty->assign(array_merge([
            'pageTitle' => 'pubReady comments',
            'submissionId' => 42,
            'submissionTitle' => 'A title',
            'configured' => true,
            'unavailable' => false,
            'openCount' => 1,
            'comments' => [self::comment('c1', 'open')],
            'actionUrl' => 'https://ojs.example/index.php/j/xmlEditor/pubreadyComments/42?a=1&b=2',
            'doneKey' => null,
            'errorKey' => null,
            'keptCommentId' => null,
            'keptAction' => null,
            'keptText' => null,
            'maxContent' => 5000,
            'maxNote' => 2000,
        ], $vars));
        return $smarty->fetch('pubreadyComments.tpl');
    }

    private static function comment(string $id, string $status, array $over = []): array
    {
        return array_merge([
            'id' => $id,
            'status' => $status,
            'isOpen' => $status === 'open',
            'quotedText' => 'the passage',
            'sectionId' => 'sec-2',
            'content' => 'Please give the unit.',
            'authorName' => 'Dr. Petra Weber',
            'createdAt' => '2026-12-21 09:30 UTC',
            'resolved' => $status === 'open' ? null : ['byName' => 'Jana', 'at' => '2026-12-21 11:00 UTC', 'viaOjs' => true, 'note' => 'Done'],
            'replies' => [],
        ], $over);
    }

    /** Every pubReady string is text: no element or attribute from it reaches the page. */
    public function testHtmlInEveryPubreadyStringStaysText(): void
    {
        $evil = self::EVIL;
        $html = $this->render([
            'submissionTitle' => $evil,
            'comments' => [
                self::comment('c1', 'open', [
                    'quotedText' => $evil, 'sectionId' => $evil, 'content' => $evil, 'authorName' => $evil, 'createdAt' => $evil,
                    'replies' => [['authorName' => $evil, 'content' => $evil, 'createdAt' => $evil, 'viaOjs' => false]],
                ]),
                self::comment('c2', 'wont_fix', ['resolved' => ['byName' => $evil, 'at' => $evil, 'viaOjs' => false, 'note' => $evil]]),
            ],
        ]);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<a ', $html, 'the page has no links, so none can come from a comment');
        $this->assertStringNotContainsString('href="', $html);
        $this->assertStringNotContainsString('onerror=alert', str_replace('onerror=alert(2)&gt;', '', $html));
        $this->assertSame(12, substr_count($html, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'title; author, date, section, quote, content; reply author, date, text; closer, date, note');
        $this->assertStringContainsString('&quot;q&quot; &#039;s&#039;', $html);
        // A URL in a comment is plain text, never turned into a link.
        $this->assertStringContainsString('https://evil.example/', $html);
    }

    /** backend.tpl mounts the page as a Vue template: "{{ }}" from a comment is never compiled. */
    public function testTheContentIsNotCompiledByVue(): void
    {
        $html = $this->render(['comments' => [self::comment('c1', 'open', ['content' => '{{ constructor.constructor("alert(1)")() }}'])]]);
        $this->assertMatchesRegularExpression('/<div class="xmlEditor__pubreadyComments" v-pre>/', $html);
        $this->assertStringContainsString('<span v-pre>{{</span> constructor.constructor(&quot;alert(1)&quot;)() <span v-pre>}}</span>', $html);
    }

    public function testAnOpenCommentOffersReplyAndResolveAClosedOneReplyAndReopen(): void
    {
        $html = $this->render(['openCount' => 1, 'comments' => [self::comment('c1', 'open'), self::comment('c2', 'resolved'), self::comment('c3', 'wont_fix')]]);
        preg_match_all('/<form method="post" action="([^"]*)">\s*<input type="hidden" name="csrfToken" value="TOKEN">\s*<input type="hidden" name="action" value="(\w+)">\s*<input type="hidden" name="commentId" value="([^"]*)">/', $html, $m, PREG_SET_ORDER);
        $this->assertSame(
            [['reply', 'c1'], ['resolve', 'c1'], ['reply', 'c2'], ['reopen', 'c2'], ['reply', 'c3'], ['reopen', 'c3']],
            array_map(fn ($f) => [$f[2], $f[3]], $m)
        );
        foreach ($m as $form) {
            $this->assertSame('https://ojs.example/index.php/j/xmlEditor/pubreadyComments/42?a=1&amp;b=2', $form[1]);
        }
        $this->assertSame(6, substr_count($html, '<form '), 'every form carries the CSRF token');
        $this->assertSame(6, substr_count($html, 'name="csrfToken"'));
        $this->assertStringContainsString('maxlength="5000" required', $html);
        $this->assertStringContainsString('maxlength="2000"', $html);
        $this->assertStringContainsString('[plugins.generic.xmlEditor.pubreadyComments.status.wontFix]', $html);
        $this->assertStringContainsString('[plugins.generic.xmlEditor.pubreadyComments.status.resolved]', $html);
        $this->assertStringContainsString('[plugins.generic.xmlEditor.pubreadyComments.openCount {"openCount":1}]', $html);
    }

    /** After a failed action the typed text is back in its own form, unchanged and inert. */
    public function testTheKeptTextGoesBackIntoTheRightTextareaUnchanged(): void
    {
        $typed = "Größe 5 µm – {{ x }} </textarea><b>bold</b> \"q\"\r\nZeile 2";
        $html = $this->render([
            'comments' => [self::comment('c1', 'open'), self::comment('c2', 'open')],
            'errorKey' => 'plugins.generic.xmlEditor.pubreadyComments.error.changed',
            'keptCommentId' => 'c2',
            'keptAction' => 'reply',
            'keptText' => $typed,
        ]);
        $this->assertStringContainsString('<div class="xpc__notice xpc__notice--error" role="alert">[plugins.generic.xmlEditor.pubreadyComments.error.changed]</div>', $html);
        preg_match_all('#<textarea id="xpc-reply-(c\d)" name="content"[^>]*>(.*?)</textarea>#s', $html, $m, PREG_SET_ORDER);
        $this->assertCount(2, $m);
        $this->assertSame('', $m[0][2], 'the other comment keeps an empty box');
        $this->assertSame('c2', $m[1][1]);
        $this->assertStringNotContainsString('<b>', $m[1][2]);
        $this->assertStringNotContainsString('<span', $m[1][2], 'no v-pre span may become part of the text');
        $this->assertSame($typed, html_entity_decode($m[1][2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'non-ASCII text must survive the round trip');
    }

    public function testAKeptNoteGoesBackIntoTheResolveBox(): void
    {
        $html = $this->render(['keptCommentId' => 'c1', 'keptAction' => 'resolve', 'keptText' => 'Erledigt – ß']);
        preg_match('#<textarea id="xpc-note-c1" name="note"[^>]*>(.*?)</textarea>#s', $html, $m);
        $this->assertSame('Erledigt – ß', html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        preg_match('#<textarea id="xpc-reply-c1" name="content"[^>]*>(.*?)</textarea>#s', $html, $m);
        $this->assertSame('', $m[1]);
    }

    /** contract §5: pubReady down → the agreed message, the page renders, the typed text stays. */
    public function testPubreadyUnavailableShowsTheMessageAndKeepsTheText(): void
    {
        $html = $this->render(['unavailable' => true, 'comments' => [], 'keptText' => 'Mein Text <b>', 'errorKey' => 'plugins.generic.xmlEditor.pubreadyComments.unavailable']);
        $this->assertStringContainsString('<div class="xpc__notice xpc__notice--error" role="alert">[plugins.generic.xmlEditor.pubreadyComments.unavailable]</div>', $html);
        $this->assertStringContainsString('<textarea id="xpcKeptText" readonly>Mein Text &lt;b&gt;</textarea>', $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringContainsString('<main id="app">', $html);
        $this->assertStringContainsString('[plugins.generic.xmlEditor.pubreadyComments.title]', $html);
    }

    public function testNotConfiguredAndEmptyStates(): void
    {
        $html = $this->render(['configured' => false, 'comments' => []]);
        $this->assertStringContainsString('[plugins.generic.xmlEditor.pubreadyComments.notConfigured]', $html);
        $this->assertStringNotContainsString('<form', $html);

        $html = $this->render(['comments' => []]);
        $this->assertStringContainsString('[plugins.generic.xmlEditor.pubreadyComments.none]', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    public function testTheSuccessNoticeIsAStatus(): void
    {
        $html = $this->render(['doneKey' => 'plugins.generic.xmlEditor.pubreadyComments.done.reply']);
        $this->assertStringContainsString('<div class="xpc__notice xpc__notice--ok" role="status">[plugins.generic.xmlEditor.pubreadyComments.done.reply]</div>', $html);
        $this->assertStringNotContainsString('role="alert"', $html);
    }

    /** Labels point at their boxes and every comment section is named by its heading. */
    public function testFormControlsAreLabelled(): void
    {
        $html = $this->render(['comments' => [self::comment('c1', 'open')]]);
        $this->assertStringContainsString('<label for="xpc-reply-c1">', $html);
        $this->assertStringContainsString('<textarea id="xpc-reply-c1"', $html);
        $this->assertStringContainsString('<label for="xpc-note-c1">', $html);
        $this->assertStringContainsString('<textarea id="xpc-note-c1"', $html);
        $this->assertStringContainsString('<section class="xpc__comment" aria-labelledby="xpc-c1">', $html);
        $this->assertStringContainsString('<h2 id="xpc-c1" class="xpc__meta">', $html);
    }
}
