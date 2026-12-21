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
            'show' => 'open',
            'openTotal' => 1,
            'resolvedTotal' => 0,
            'total' => 1,
            'progressPct' => 0,
            'backUrl' => 'https://ojs.example/index.php/j/dashboard/mySubmissions?workflowSubmissionId=42',
            'openTabUrl' => 'https://ojs.example/index.php/j/xmlEditor/pubreadyComments/42',
            'resolvedTabUrl' => 'https://ojs.example/index.php/j/xmlEditor/pubreadyComments/42?show=resolved',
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
            'number' => 1,
            'initials' => 'PW',
            'createdAtLabel' => '2026-12-21 10:30',
            'resolved' => $status === 'open' ? null : ['byName' => 'Jana', 'at' => '2026-12-21 11:00 UTC', 'atLabel' => '2026-12-21 12:00', 'viaOjs' => true, 'note' => 'Done'],
            'replies' => [],
        ], $over);
    }

    /** Every pubReady string is text: no element or attribute from it reaches the page. */
    public function testHtmlInEveryPubreadyStringStaysText(): void
    {
        $evil = self::EVIL;
        $vars = [
            'submissionTitle' => $evil,
            'openTotal' => 1,
            'resolvedTotal' => 1,
            'total' => 2,
            'comments' => [
                self::comment('c1', 'open', [
                    'quotedText' => $evil, 'sectionId' => $evil, 'content' => $evil, 'authorName' => $evil, 'createdAt' => $evil,
                    'initials' => $evil, 'createdAtLabel' => $evil,
                    'replies' => [['authorName' => $evil, 'content' => $evil, 'createdAt' => $evil, 'viaOjs' => false, 'initials' => $evil, 'createdAtLabel' => $evil]],
                ]),
                self::comment('c2', 'wont_fix', ['resolved' => ['byName' => $evil, 'at' => $evil, 'atLabel' => $evil, 'viaOjs' => false, 'note' => $evil]]),
            ],
        ];
        $counts = ['open' => 10, 'resolved' => 4];
        foreach ($counts as $show => $count) {
            $html = $this->render(['show' => $show] + $vars);
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('<img', $html);
            // The only links are the three OJS-built addresses; none can come from a comment.
            $this->assertSame(3, substr_count($html, '<a '));
            preg_match_all('/href="([^"]*)"/', $html, $hrefs);
            $this->assertSame([
                'https://ojs.example/index.php/j/dashboard/mySubmissions?workflowSubmissionId=42',
                'https://ojs.example/index.php/j/xmlEditor/pubreadyComments/42',
                'https://ojs.example/index.php/j/xmlEditor/pubreadyComments/42?show=resolved',
            ], $hrefs[1]);
            $this->assertStringNotContainsString('onerror=alert', str_replace('onerror=alert(2)&gt;', '', $html));
            $this->assertSame($count, substr_count($html, '&lt;script&gt;alert(1)&lt;/script&gt;'), $show === 'open'
                ? 'title; initials, author, date, quote, content; reply initials, author, date, text'
                : 'title; closer, date, note');
            $this->assertStringContainsString('&quot;q&quot; &#039;s&#039;', $html);
            // A URL in a comment is plain text, never turned into a link.
            $this->assertStringContainsString('https://evil.example/', $html);
        }
    }

    /** backend.tpl mounts the page as a Vue template: "{{ }}" from a comment is never compiled. */
    public function testTheContentIsNotCompiledByVue(): void
    {
        $html = $this->render(['comments' => [self::comment('c1', 'open', ['content' => '{{ constructor.constructor("alert(1)")() }}'])]]);
        $this->assertMatchesRegularExpression('/<div class="xmlEditor__pubreadyComments" v-pre>/', $html);
        $this->assertStringContainsString('<span v-pre>{{</span> constructor.constructor(&quot;alert(1)&quot;)() <span v-pre>}}</span>', $html);
    }

    public function testAnOpenCommentOffersReplyAndResolveAClosedOneReopen(): void
    {
        $vars = ['openTotal' => 1, 'resolvedTotal' => 2, 'total' => 3, 'comments' => [self::comment('c1', 'open'), self::comment('c2', 'resolved'), self::comment('c3', 'wont_fix')]];
        $html = $this->render(['show' => 'open'] + $vars) . $this->render(['show' => 'resolved'] + $vars);
        preg_match_all('/<form method="post" action="([^"]*)">\s*<input type="hidden" name="csrfToken" value="TOKEN">\s*<input type="hidden" name="action" value="(\w+)">\s*<input type="hidden" name="commentId" value="([^"]*)">/', $html, $m, PREG_SET_ORDER);
        $this->assertSame(
            [['reply', 'c1'], ['resolve', 'c1'], ['reopen', 'c2'], ['reopen', 'c3']],
            array_map(fn ($f) => [$f[2], $f[3]], $m)
        );
        foreach ($m as $form) {
            $this->assertSame('https://ojs.example/index.php/j/xmlEditor/pubreadyComments/42?a=1&amp;b=2', $form[1]);
        }
        $this->assertSame(4, substr_count($html, '<form '), 'every form carries the CSRF token');
        $this->assertSame(4, substr_count($html, 'name="csrfToken"'));
        $this->assertStringContainsString('maxlength="5000" required', $html);
        $this->assertStringContainsString('maxlength="2000"', $html);
        $this->assertStringContainsString('[plugins.generic.xmlEditor.pubreadyComments.status.wontFix]', $html);
        $this->assertStringContainsString('[plugins.generic.xmlEditor.pubreadyComments.status.resolved]', $html);
        $this->assertStringContainsString('[plugins.generic.xmlEditor.pubreadyComments.status.open] <span class="xpc__tabCount">1</span>', $html);
        $this->assertStringContainsString('[plugins.generic.xmlEditor.pubreadyComments.status.resolved] <span class="xpc__tabCount">2</span>', $html);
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
        $this->assertStringContainsString('[plugins.generic.xmlEditor.pubreadyComments.heading]', $html);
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
        $this->assertStringContainsString('<div class="xpc__notice xpc__notice--ok" role="status"><span class="xpc__tick" aria-hidden="true">&#10003;</span> [plugins.generic.xmlEditor.pubreadyComments.done.reply]</div>', $html);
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
        $this->assertStringContainsString('<article id="xpc-comment-c1" class="xpc__comment" aria-labelledby="xpc-c1">', $html);
        $this->assertStringContainsString('<h2 id="xpc-c1" class="xpc__head">', $html);
    }
}
