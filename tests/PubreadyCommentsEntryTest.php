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
}
