<?php

use PHPUnit\Framework\TestCase;

/**
 * Comment text comes from pubReady and is written by other people: every
 * value must be escaped on output (contract §5). Renders the real template
 * with OJS's Smarty and stand-ins for OJS's {translate}, {url} and {csrf}.
 */
class CommentsTemplateTest extends TestCase
{
    private const TEMPLATES = __DIR__ . '/../../templates/';
    private const HOSTILE = '<script>alert(1)</script>"\'&';

    public function testNoTemplateOfTheFeatureDisablesEscaping(): void
    {
        foreach (['comments.tpl', 'commentsList.tpl', 'commentsSettingsForm.tpl'] as $file) {
            $source = file_get_contents(self::TEMPLATES . $file);
            $this->assertStringNotContainsString('nofilter', $source, $file);
        }
    }

    public function testEveryVariableOutputInTheListIsEscaped(): void
    {
        $source = file_get_contents(self::TEMPLATES . 'commentsList.tpl');
        preg_match_all('/\{\$[A-Za-z_.]+(\|[a-z0-9_|]+)?\}/', $source, $m);
        $this->assertNotEmpty($m[0]);
        foreach ($m[0] as $output) {
            $this->assertStringContainsString('|escape', $output, "$output is written without |escape");
        }
    }

    private function smarty(): \Smarty
    {
        $autoload = __DIR__ . '/../../../../../lib/pkp/lib/vendor/autoload.php';
        if (!is_file($autoload)) {
            $this->markTestSkipped('OJS (lib/pkp/lib/vendor) is not beside the plugin');
        }
        require_once $autoload;
        $smarty = new \Smarty();
        $smarty->setTemplateDir(self::TEMPLATES);
        $smarty->setCompileDir(sys_get_temp_dir() . '/xmleditor-comments-smarty-' . getmypid());
        $smarty->registerPlugin('function', 'translate', function (array $params): string {
            $key = $params['key'];
            unset($params['key']);
            return '[' . $key . ($params ? ' ' . json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '') . ']';
        });
        $smarty->registerPlugin('function', 'url', fn (array $params): string => '/index.php/jnl/xmlEditor/' . $params['op'] . '/' . $params['path']);
        $smarty->registerPlugin('function', 'csrf', fn (): string => '<input type="hidden" name="csrfToken" value="TOKEN">');
        return $smarty;
    }

    private function render(array $vars): string
    {
        $smarty = $this->smarty();
        $smarty->assign(array_merge([
            'submissionId' => 42,
            'submissionTitle' => '',
            'commentsState' => 'ok',
            'comments' => [],
            'openCount' => 0,
            'commentsMessage' => null,
            'keep' => null,
            'maxContent' => 5000,
            'maxNote' => 2000,
        ], $vars));
        return $smarty->fetch('commentsList.tpl');
    }

    private static function comment(array $override = []): array
    {
        $h = self::HOSTILE;
        return array_merge([
            'id' => 'c-1',
            'status' => 'resolved',
            'isOpen' => false,
            'quotedText' => "quote $h",
            'sectionId' => "sec $h",
            'content' => "content $h",
            'authorName' => "author $h",
            'createdAt' => "2026-12-21T09:30:00.000Z$h",
            'resolved' => ['byName' => "resolver $h", 'at' => "at $h", 'viaOjs' => true, 'note' => "note $h"],
            'replies' => [['authorName' => "replier $h", 'content' => "reply $h", 'createdAt' => "when $h", 'viaOjs' => true]],
        ], $override);
    }

    public function testHostileTextFromPubreadyIsEscapedEverywhere(): void
    {
        $html = $this->render([
            'submissionTitle' => "title " . self::HOSTILE,
            'comments' => [self::comment()],
            'openCount' => 0,
        ]);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('"\'&', $html);
        foreach (['quote', 'sec', 'content', 'author', 'resolver', 'note', 'replier', 'reply', 'title'] as $what) {
            $this->assertStringContainsString("$what &lt;script&gt;alert(1)&lt;/script&gt;&quot;&#039;&amp;", $html, "$what is escaped");
        }
    }

    public function testKeptTextIsEscapedAndOnlyInItsOwnComment(): void
    {
        $html = $this->render([
            'comments' => [self::comment(['id' => 'c-1', 'isOpen' => true, 'status' => 'open', 'resolved' => null]), self::comment(['id' => 'c-2', 'isOpen' => true, 'status' => 'open', 'resolved' => null])],
            'openCount' => 2,
            'keep' => ['commentId' => 'c-2', 'content' => '</textarea><script>x</script>', 'note' => '"><b>'],
            'commentsMessage' => ['key' => 'plugins.generic.xmlEditor.comments.unavailable', 'type' => 'error'],
        ]);
        $this->assertSame(1, substr_count($html, '&lt;/textarea&gt;&lt;script&gt;x&lt;/script&gt;'));
        $this->assertSame(1, substr_count($html, 'value="&quot;&gt;&lt;b&gt;"'));
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertMatchesRegularExpression('/role="alert"[^>]*>\s*\[plugins.generic.xmlEditor.comments.unavailable\]/', $html);
        $c1 = substr($html, strpos($html, 'id="comment-c-1"'), strpos($html, 'id="comment-c-2"') - strpos($html, 'id="comment-c-1"'));
        $this->assertStringNotContainsString('textarea&gt;', $c1, 'the other comment keeps an empty form');
    }

    public function testEveryFormCarriesTheCsrfToken(): void
    {
        $html = $this->render([
            'comments' => [self::comment(['id' => 'c-1', 'isOpen' => true, 'status' => 'open', 'resolved' => null]), self::comment(['id' => 'c-2'])],
        ]);
        $forms = substr_count($html, '<form');
        $this->assertSame(4, $forms, 'reply + resolve for the open comment, reply + reopen for the closed one');
        $this->assertSame($forms, substr_count($html, 'name="csrfToken"'));
        $this->assertSame(4, substr_count($html, 'action="/index.php/jnl/xmlEditor/commentAction/42"'));
        $this->assertStringContainsString('name="commentAction" value="resolve"', $html);
        $this->assertStringContainsString('name="commentAction" value="reopen"', $html);
    }

    /**
     * The page sits inside backend.tpl's #app, which OJS mounts as a Vue 3
     * template: |escape leaves "{{ }}" alone, so a comment holding
     * "{{ constructor.constructor('...')() }}" would run as JavaScript. v-pre
     * on the wrapper keeps every pubReady value out of Vue's compiler.
     */
    public function testPubreadyTextSitsInsideAVPreWrapper(): void
    {
        $html = $this->render([
            'submissionTitle' => 'title {{ 1+1 }}',
            'comments' => [self::comment(['content' => 'content {{ 7*7 }}'])],
            'openCount' => 0,
        ]);
        $this->assertMatchesRegularExpression('/^\s*<div class="xmlEditorComments" v-pre>/', $html);
        $wrapperStart = strpos($html, 'v-pre>');
        $this->assertGreaterThan($wrapperStart, strpos($html, '{{ 1+1 }}'));
        $this->assertGreaterThan($wrapperStart, strpos($html, '{{ 7*7 }}'));
    }

    public function testStatesWithoutCommentsShowTheirMessage(): void
    {
        $this->assertStringContainsString('[plugins.generic.xmlEditor.comments.notConfigured]', $this->render(['commentsState' => 'unconfigured']));
        $this->assertStringContainsString('[plugins.generic.xmlEditor.comments.unavailable]', $this->render(['commentsState' => 'unavailable']));
        $this->assertStringContainsString('[plugins.generic.xmlEditor.comments.none]', $this->render(['commentsState' => 'ok']));
    }
}
