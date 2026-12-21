<?php

use APP\plugins\generic\xmlEditor\PubreadyCommentsEntry;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyCommentsEntry.php';

/**
 * The workflow entry (js/pubreadyCommentsEntry.js) reads its URLs and labels
 * from one inline script; the plugin adds both only on backend pages.
 */
class PubreadyCommentsEntryTest extends TestCase
{
    public function testInlineConfigIsSafeJson(): void
    {
        $js = PubreadyCommentsEntry::inlineConfig(
            'https://ojs.example/index.php/j/xmlEditor/pubreadyCommentsCount/__SUBMISSION_ID__',
            'https://ojs.example/index.php/j/xmlEditor/pubreadyComments/__SUBMISSION_ID__',
            'pubReady </script><script>alert(1)</script>',
            "pubReady-Kommentare (__COUNT__ offen) 'x' & \"y\""
        );
        $this->assertStringStartsWith('window.xmlEditorPubreadyComments = ', $js);
        $this->assertStringNotContainsString('</script>', $js);
        $this->assertStringNotContainsString('<', $js);
        $json = substr($js, strlen('window.xmlEditorPubreadyComments = '), -1);
        $data = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        $this->assertSame('https://ojs.example/index.php/j/xmlEditor/pubreadyComments/__SUBMISSION_ID__', $data['pageUrl']);
        $this->assertSame('pubReady </script><script>alert(1)</script>', $data['labels']['plain']);
        $this->assertSame("pubReady-Kommentare (__COUNT__ offen) 'x' & \"y\"", $data['labels']['withCount']);
    }

    public function testPluginAddsTheScriptOnBackendPagesOnlyWhenConfigured(): void
    {
        $plugin = file_get_contents(dirname(__FILE__) . '/../XmlEditorPlugin.php');
        $this->assertStringContainsString("Hook::add('TemplateManager::setupBackendPage', [\$this, 'addPubreadyCommentsEntry'])", $plugin);
        preg_match('/function addPubreadyCommentsEntry\(.*?\n    }\n/s', $plugin, $m);
        $this->assertNotEmpty($m);
        $body = $m[0];
        $this->assertStringContainsString('PubreadyCommentsSettings::config(', $body);
        $this->assertStringContainsString('$request->getUser()', $body);
        $this->assertStringContainsString("/js/pubreadyCommentsEntry.js'", $body);
        $this->assertStringContainsString("'inline' => true", $body);
        $this->assertStringContainsString("'contexts' => 'backend'", $body);
        $this->assertStringContainsString("'__SUBMISSION_ID__'", $body);
    }

    public function testScriptExtendsTheWorkflowHeaderAndBindsTextOnly(): void
    {
        $js = file_get_contents(dirname(__FILE__) . '/../js/pubreadyCommentsEntry.js');
        $this->assertStringContainsString("pkp.registry.storeExtend('workflow'", $js);
        $this->assertStringContainsString("extendFn('getHeaderItems'", $js);
        $this->assertStringContainsString("registerComponent('XmlEditorPubreadyCommentsLink'", $js);
        $this->assertStringContainsString("credentials: 'same-origin'", $js);
        $this->assertStringNotContainsString('v-html', $js);
        $this->assertStringNotContainsString('innerHTML', $js);
    }
}
