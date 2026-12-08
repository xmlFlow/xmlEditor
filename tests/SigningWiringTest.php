<?php

use PHPUnit\Framework\TestCase;

/**
 * Source-level checks for the wiring that needs an OJS bootstrap to run:
 * the wizard notice hook, the CONTRACT library category and the setting.
 */
class SigningWiringTest extends TestCase
{
    private function source(string $file): string
    {
        return file_get_contents(dirname(__FILE__) . '/../' . $file);
    }

    public function testPluginRegistersTheReviewHookAndTheContractCategory(): void
    {
        $plugin = $this->source('XmlEditorPlugin.php');
        $this->assertStringContainsString("Hook::add('Template::SubmissionWizard::Section::Review'", $plugin);
        foreach (['suffixes', 'titles', 'names'] as $map) {
            $this->assertStringContainsString("Hook::add('PublisherLibrary::types::{$map}'", $plugin);
        }
        $this->assertStringContainsString('LibraryFile::LIBRARY_FILE_TYPE_CONTRACT', $plugin);
        $this->assertStringContainsString('SigningNotice::reviewSectionHtml(', $plugin);
        $this->assertStringContainsString('SigningNotice::SETTING', $plugin);
    }

    public function testSettingsFormReadsAndStoresTheNoticeSetting(): void
    {
        $form = $this->source('SettingsForm.php');
        $this->assertStringContainsString('function initData(', $form);
        $this->assertStringContainsString('function readInputData(', $form);
        $this->assertStringContainsString('function execute(', $form);
        $this->assertMatchesRegularExpression('/updateSetting\(\$this->contextId, SigningNotice::SETTING, .*\'bool\'\)/', $form);

        $template = $this->source('templates/settingsForm.tpl');
        $this->assertStringContainsString('id="signingNoticeEnabled"', $template);
        $this->assertStringContainsString('checked=$signingNoticeEnabled', $template);
    }

    public function testNewLocaleKeysExistInBothLocaleFolders(): void
    {
        foreach (['locale/en_US/locale.po', 'locale/en/locale.po'] as $file) {
            $po = $this->source($file);
            foreach ([
                'plugins.generic.xmlEditor.signingNotice.review',
                'plugins.generic.xmlEditor.settings.signing',
                'plugins.generic.xmlEditor.settings.signingNoticeEnabled',
            ] as $key) {
                $this->assertStringContainsString('msgid "' . $key . '"', $po, "$key in $file");
            }
        }
    }
}
