<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/PubreadyCommentsView.inc.php';

/**
 * templates/pubreadyComments.tpl rendered by real Smarty with hostile values
 * from pubReady: markup in a comment, reply, author name or quoted passage
 * must come out as text, Vue must not evaluate it, and no link may be built
 * from pubReady's data.
 *
 * Needs Smarty, which the plugin does not ship: it is taken from the OJS
 * checkout the plugin sits in (lib/pkp/lib/vendor) or from SMARTY_CLASS_FILE.
 * Without it the tests are skipped (the source-level check in
 * PubreadyCommentsWiringTest still runs). {translate}, {url} and {csrf} are
 * stand-ins that, like OJS 3.3's, do not escape their parameters.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class PubreadyCommentsTemplateRenderTest extends TestCase
{
    /** @var string */
    private $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $smarty = getenv('SMARTY_CLASS_FILE') ?: __DIR__ . '/../../../../lib/pkp/lib/vendor/smarty/smarty/libs/Smarty.class.php';
        if (!is_file($smarty)) {
            $this->markTestSkipped('Smarty not found (set SMARTY_CLASS_FILE to run the template render tests)');
        }
        require_once $smarty;

        $this->dir = sys_get_temp_dir() . '/xmleditor-tpl-' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/layouts', 0700, true);
        mkdir($this->dir . '/compile', 0700);
        file_put_contents($this->dir . '/layouts/backend.tpl', '<main>{block name="page"}{/block}</main>');
    }

    protected function tearDown(): void
    {
        if ($this->dir && is_dir($this->dir)) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
                $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    private const EVIL = '<script>alert(1)</script><img src=x onerror=alert(2)>{{ constructor.constructor("alert(3)")() }}';

    private static function comment(array $over = []): array
    {
        return array_merge([
            'id' => 'c-1',
            'status' => 'open',
            'isOpen' => true,
            'quotedText' => '"><svg onload=alert(4)> quoted',
            'sectionId' => '<b>sec</b>',
            'content' => self::EVIL . ' see https://evil.example/x and javascript:alert(5)',
            'authorName' => '<i onmouseover=alert(6)>Petra</i>',
            'authorInitials' => '<I',
            'createdAt' => '2026-12-21 09:30 UTC',
            'createdAtTs' => null,
            'resolved' => null,
            'replies' => [[
                'authorName' => '</li><script>alert(7)</script>',
                'authorInitials' => '<&',
                'content' => '<a href="javascript:alert(8)">click</a>',
                'createdAt' => '2026-12-21 10:00 UTC',
                'createdAtTs' => null,
                'viaOjs' => true,
            ]],
            'number' => 1,
        ], $over);
    }

    private function render(array $vars): string
    {
        $smarty = new Smarty();
        $smarty->setTemplateDir([$this->dir, __DIR__ . '/../templates']);
        $smarty->setCompileDir($this->dir . '/compile');
        $smarty->registerPlugin('function', 'translate', function ($params) {
            $key = $params['key'];
            unset($params['key']);
            $out = '[' . $key;
            foreach ($params as $name => $value) {
                $out .= ' ' . $name . '=' . $value;
            }
            return $out . ']';
        });
        $smarty->registerPlugin('function', 'url', function ($params) {
            $query = array_diff_key($params, ['page' => 1, 'op' => 1, 'path' => 1]);
            return 'https://ojs.example/index.php/j/' . $params['page'] . '/' . $params['op'] . '/' . $params['path']
                . ($query ? '?' . http_build_query($query) : '');
        });
        $smarty->registerPlugin('function', 'csrf', function () {
            return '<input type="hidden" name="csrfToken" value="token" />';
        });
        $vars = array_merge([
            'submissionId' => 42,
            'submissionTitle' => 'Cells & <b>tissues</b>',
            'backUrl' => 'https://ojs.example/index.php/j/authorDashboard/submission/42',
            'unavailable' => false,
            'openCount' => 1,
            'comments' => [self::comment()],
            'show' => 'open',
            'done' => null,
            'errorKey' => null,
            'keep' => ['commentId' => '', 'content' => '', 'note' => ''],
            'keepAction' => null,
            'datetimeFormatShort' => '%Y-%m-%d %H:%M',
            'dateFormatShort' => '%Y-%m-%d',
        ], $vars);
        // What the handler derives from the list (PubreadyCommentsView::page()).
        $page = PubreadyCommentsView::page($vars['comments'], $vars['show']);
        $vars += [
            'shownComments' => $page['shown'],
            'openTotal' => $page['openTotal'],
            'closedTotal' => $page['closedTotal'],
            'total' => $page['total'],
            'percentResolved' => $page['percent'],
        ];
        $smarty->assign($vars);
        return $smarty->fetch('pubreadyComments.tpl');
    }

    /** The page without the tags the template itself writes. */
    private static function dataOnly(string $html): string
    {
        return preg_replace('/<(\/?)(main|header|nav|article|footer|aside|figure|figcaption|details|summary|h1|div|p|a|strong|section|h2|h3|blockquote|ol|li|span|form|input|label|textarea|button)\b[^>]*>/', '', $html);
    }

    public function testMarkupFromPubreadyIsPrintedAsText(): void
    {
        $html = $this->render([]);

        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;&lt;img src=x onerror=alert(2)&gt;', $html);
        $this->assertStringContainsString('&lt;i onmouseover=alert(6)&gt;Petra&lt;/i&gt;', $html);
        $this->assertStringContainsString('&quot;&gt;&lt;svg onload=alert(4)&gt; quoted', $html);
        $this->assertStringContainsString('&lt;/li&gt;&lt;script&gt;alert(7)&lt;/script&gt;', $html);
        $this->assertStringContainsString('&lt;a href=&quot;javascript:alert(8)&quot;&gt;click&lt;/a&gt;', $html);
        // The internal section id is never shown.
        $this->assertStringNotContainsString('sec&lt;', $html);
        $this->assertStringContainsString('&lt;I</span>', $html);
        $this->assertStringContainsString('&lt;&amp;</span>', $html);
        $this->assertStringContainsString('Cells &amp; &lt;b&gt;tissues&lt;/b&gt;', $html);
        // Whatever the template writes itself removed, no tag is left.
        $this->assertStringNotContainsString('<', self::dataOnly($html));
    }

    public function testNoLinkIsBuiltFromPubreadysData(): void
    {
        $html = $this->render([]);

        preg_match_all('/<a\s[^>]*href="([^"]*)"/', $html, $m);
        $this->assertSame([
            'https://ojs.example/index.php/j/authorDashboard/submission/42',
            'https://ojs.example/index.php/j/xmlEditor/comments/42?show=open',
            'https://ojs.example/index.php/j/xmlEditor/comments/42?show=resolved',
        ], $m[1]);
        $this->assertStringNotContainsString('href="https://evil', $html);
        $this->assertStringNotContainsString('href="javascript', $html);
        preg_match_all('/<form[^>]*action="([^"]*)"/', $html, $f);
        $this->assertSame(array_fill(0, 2, 'https://ojs.example/index.php/j/xmlEditor/commentAction/42'), $f[1]);
    }

    public function testVueNeverEvaluatesTheData(): void
    {
        $html = $this->render([]);
        $start = strpos($html, '<div class="xmlEditor-pubready-page" v-pre>');
        $this->assertNotFalse($start);
        $this->assertGreaterThan($start, strpos($html, '{{ constructor'));
    }

    public function testEveryFormCarriesTheCsrfTokenAndTheEscapedCommentId(): void
    {
        $comments = [self::comment(), self::comment([
            'id' => 'c-2', 'status' => 'resolved', 'isOpen' => false, 'number' => 2,
            'resolved' => ['byName' => '<b>Jana</b>', 'at' => '2026-12-21 11:00 UTC', 'atTs' => null, 'viaOjs' => true, 'note' => '<u>done</u>'],
        ])];
        $open = $this->render(['comments' => $comments]);
        $this->assertSame(2, substr_count($open, '<form '));
        $this->assertSame(2, substr_count($open, 'name="csrfToken"'));
        $this->assertSame(['reply', 'resolve'], preg_match_all('/name="commentAction" value="([a-z]+)"/', $open, $m) ? $m[1] : []);
        $this->assertStringNotContainsString('id="comment-c-2"', $open, 'a resolved comment is on the Resolved tab');

        $html = $this->render(['comments' => $comments, 'show' => 'resolved']);
        $this->assertSame(1, substr_count($html, '<form '));
        $this->assertSame(1, substr_count($html, 'name="csrfToken"'));
        $this->assertSame(['reopen'], preg_match_all('/name="commentAction" value="([a-z]+)"/', $html, $m) ? $m[1] : []);
        $this->assertStringContainsString('id="comment-c-2"', $html);
        $this->assertStringContainsString('name=&lt;b&gt;Jana&lt;/b&gt;', $html, 'translate params are escaped before use');
        $this->assertStringContainsString('&lt;u&gt;done&lt;/u&gt;', $html);
        $this->assertStringNotContainsString('<', self::dataOnly($html));
    }

    public function testTheTypedTextComesBackIntoItsOwnFormEscaped(): void
    {
        $html = $this->render([
            'errorKey' => 'plugins.generic.xmlEditor.comments.error.changed',
            'keep' => ['commentId' => 'c-1', 'content' => '</textarea><script>alert(9)</script>', 'note' => '</textarea><b>n</b>'],
        ]);

        $this->assertStringContainsString('role="alert">[plugins.generic.xmlEditor.comments.error.changed]</div>', $html);
        $this->assertStringContainsString('>&lt;/textarea&gt;&lt;script&gt;alert(9)&lt;/script&gt;</textarea>', $html);
        $this->assertStringContainsString('>&lt;/textarea&gt;&lt;b&gt;n&lt;/b&gt;</textarea>', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function testUnavailableShowsTheNoticeAndNoComments(): void
    {
        $html = $this->render(['unavailable' => true, 'comments' => []]);
        $this->assertStringContainsString('<p role="status">[plugins.generic.xmlEditor.comments.unavailable]</p>', $html);
        $this->assertStringNotContainsString('<form', $html);

        $none = $this->render(['comments' => []]);
        $this->assertStringContainsString('[plugins.generic.xmlEditor.comments.none]', $none);
    }
}
