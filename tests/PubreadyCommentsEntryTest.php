<?php

use APP\plugins\generic\xmlEditor\PubreadyCommentsEntry;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyCommentsEntry.php';

/** The "pubReady comments" tab on the author dashboard and editor workflow. */
class PubreadyCommentsEntryTest extends TestCase
{
    public function testIsATabWithALinkToTheCommentsPage(): void
    {
        $html = PubreadyCommentsEntry::tab('pubReady comments (2 open)', 'Read and answer', 'Open comments', 'https://ojs.example/index.php/j/xmlEditor/comments/42');

        $this->assertStringStartsWith('<tab id="xmlEditorPubreadyComments" label="pubReady comments (2 open)">', $html);
        $this->assertStringContainsString('<a href="https://ojs.example/index.php/j/xmlEditor/comments/42"', $html);
        $this->assertStringContainsString('>Open comments</a>', $html);
        $this->assertStringEndsWith('</tab>', $html);
    }

    public function testEscapesEverythingAndIsInertForVue(): void
    {
        $html = PubreadyCommentsEntry::tab('a"<b>', '{{ x }} <i>', 'l<', 'https://ojs.example/?a=1&b="2"');

        $this->assertStringContainsString('label="a&quot;&lt;b&gt;"', $html);
        $this->assertStringContainsString('{{ x }} &lt;i&gt;', $html);
        $this->assertStringContainsString('href="https://ojs.example/?a=1&amp;b=&quot;2&quot;"', $html);
        $this->assertStringContainsString(' v-pre', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }

    public function testRefusesALinkThatIsNotHttp(): void
    {
        $this->assertSame('', PubreadyCommentsEntry::tab('L', 'T', 'O', 'javascript:alert(1)'));
    }

    /**
     * Contract §5: the OJS page always renders. The hook queries the database,
     * builds the client and the controller and asks the dispatcher for a URL;
     * any of that may throw, and an exception from a Template::Workflow hook
     * would break the whole workflow page. The hook needs a running OJS, so
     * the guard is pinned in its source (3.3 does the same).
     */
    public function testTheWorkflowHookNeverThrows(): void
    {
        $source = (string) file_get_contents(dirname(__FILE__) . '/../XmlEditorPlugin.php');
        $start = strpos($source, 'public function addPubreadyCommentsEntry(');
        $this->assertNotFalse($start);
        $body = substr($source, $start, strpos($source, "\n    }\n", $start) - $start);
        $try = strpos($body, 'try {');
        $this->assertNotFalse($try, 'the hook body is not wrapped in try');
        $this->assertLessThan(strpos($body, '$this->getRequest()'), $try);
        $this->assertStringContainsString('} catch (\\Throwable $e) {', $body);
        $this->assertStringContainsString("error_log('XML Editor pubReady comments entry error: ' . get_class(\$e));", $body);
        $this->assertStringEndsWith('return Hook::CONTINUE;', rtrim($body));
    }
}
