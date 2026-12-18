<?php

use PHPUnit\Framework\TestCase;

/**
 * Source-level contract of the signing hooks and the setting that guards
 * the author notice. The hooks need a running OJS, so these tests pin the wiring.
 */
class PluginSigningHooksTest extends TestCase
{
    /** @var string */
    private $plugin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plugin = file_get_contents(dirname(__FILE__) . '/../XmlEditorPlugin.inc.php');
    }

    public function testHooksAreRegisteredWhenEnabled(): void
    {
        $this->assertStringContainsString("HookRegistry::register('Mail::send', [\$this, 'addSigningNotice']);", $this->plugin);
        $this->assertStringContainsString("HookRegistry::register('libraryfiledao::getAdditionalFieldNames', [\$this, 'addLibraryFileFields']);", $this->plugin);
        $this->assertStringContainsString("HookRegistry::register('Template::Workflow', [\$this, 'showAgreementStatus']);", $this->plugin);
    }

    public function testTheNoticeIsGuardedBySettingAndEmailKey(): void
    {
        $start = strpos($this->plugin, 'public function addSigningNotice(');
        $this->assertNotFalse($start);
        $method = substr($this->plugin, $start, 1600);

        $this->assertStringContainsString("'signingNoticeEnabled'", $method);
        $this->assertStringContainsString('SigningNotice::appliesTo(', $method);
        $this->assertStringContainsString('SigningNotice::appendTo(', $method);
    }

    public function testTheSettingIsOffByDefaultAndSavedByTheForm(): void
    {
        $form = file_get_contents(dirname(__FILE__) . '/../classes/SettingsForm.inc.php');
        $tpl = file_get_contents(dirname(__FILE__) . '/../templates/settingsForm.tpl');

        // initData (cast to bool: absent = off), readInputData, execute.
        $this->assertStringContainsString("'signingNoticeEnabled' => (bool) \$this->plugin->getSetting(\$this->contextId, 'signingNoticeEnabled')", $form);
        $this->assertMatchesRegularExpression("/readUserVars\\(\\[[^\\]]*'signingNoticeEnabled'/s", $form);
        $this->assertStringContainsString("(bool) \$this->getData('signingNoticeEnabled')", $form);
        $this->assertStringContainsString('id="signingNoticeEnabled"', $tpl);
    }

    public function testEveryNewLocaleKeyExists(): void
    {
        $po = file_get_contents(dirname(__FILE__) . '/../locale/en_US/locale.po');
        foreach ([
            'plugins.generic.xmlEditor.settings.signing',
            'plugins.generic.xmlEditor.settings.signingNoticeEnabled',
            'plugins.generic.xmlEditor.signing.authorNotice',
            'plugins.generic.xmlEditor.contract.libraryName',
            'plugins.generic.xmlEditor.log.contractFiled',
            'plugins.generic.xmlEditor.agreement.signedOn',
            'plugins.generic.xmlEditor.agreement.signed',
        ] as $key) {
            $this->assertStringContainsString('msgid "' . $key . '"', $po, $key);
        }
        $this->assertStringContainsString(
            'msgstr "The publisher will send you the publishing agreement for electronic signature by e-mail."',
            $po
        );
    }
}
