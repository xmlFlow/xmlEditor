<?php

use PHPUnit\Framework\TestCase;

/**
 * Source-level checks for the pubReady comments settings and texts, which
 * need an OJS bootstrap to run.
 */
class PubreadyCommentsWiringTest extends TestCase
{
    private const LOCALES = ['locale/en/locale.po', 'locale/en_US/locale.po', 'locale/de/locale.po'];

    private function source(string $file): string
    {
        return file_get_contents(dirname(__FILE__) . '/../' . $file);
    }

    private function methodBody(string $source, string $name): string
    {
        preg_match('/function ' . $name . '\(.*?(?=\n    (?:public|private|protected) function |\n}\s*$)/s', $source, $m);
        $this->assertNotEmpty($m, "$name should be defined");
        return $m[0];
    }

    public function testSettingsFormReadsValidatesAndStoresTheThreeSettings(): void
    {
        $form = $this->source('SettingsForm.php');
        $read = $this->methodBody($form, 'readInputData');
        foreach (['pubreadyBaseUrl', 'pubreadyJournalId', 'pubreadyCommentsSecret'] as $field) {
            $this->assertStringContainsString("'{$field}'", $read);
        }
        $this->assertStringContainsString('PubreadyCommentsSettings::saveErrors(', $this->methodBody($form, 'validate'));

        $execute = $this->methodBody($form, 'execute');
        $this->assertStringContainsString('PubreadyCommentsSettings::BASE_URL', $execute);
        $this->assertStringContainsString('PubreadyCommentsSettings::JOURNAL_ID', $execute);
        $this->assertStringContainsString('PubreadyCommentsSettings::SECRET', $execute);
        // A blank secret keeps the stored one.
        $this->assertMatchesRegularExpression('/if \(\$secret !== \'\'\)/', $execute);
    }

    public function testTheSecretIsNeverSentBackToTheForm(): void
    {
        $form = $this->source('SettingsForm.php');
        $init = $this->methodBody($form, 'initData');
        $this->assertStringNotContainsString('PubreadyCommentsSettings::SECRET', $init);
        $this->assertStringContainsString("'pubreadyHasSecret'", $init);
        $fetch = $this->methodBody($form, 'fetch');
        $clear = strpos($fetch, "\$this->setData(PubreadyCommentsSettings::SECRET, '')");
        $this->assertNotFalse($clear, 'fetch() must clear the secret from the form data');
        $this->assertLessThan(strpos($fetch, 'parent::fetch('), $clear);

        $template = $this->source('templates/settingsForm.tpl');
        $this->assertMatchesRegularExpression('/fbvElement type="text" password="true" id="pubreadyCommentsSecret"[^}]*value=""/', $template);
        $this->assertStringContainsString('id="pubreadyBaseUrl"', $template);
        $this->assertStringContainsString('id="pubreadyJournalId"', $template);
        $this->assertStringContainsString('autocomplete="new-password"', $template);
    }

    /** Every locale key the feature uses exists in English (both folders) and German. */
    public function testEveryFeatureKeyIsTranslated(): void
    {
        $used = '';
        foreach (['XmlEditorPlugin.php', 'SettingsForm.php', 'PubreadyCommentsInput.php', 'controllers/PubreadyCommentsHandler.php', 'templates/pubreadyComments.tpl', 'templates/settingsForm.tpl'] as $file) {
            $used .= $this->source($file);
        }
        preg_match_all('/plugins\.generic\.xmlEditor\.(?:pubreadyComments|settings\.pubready)[A-Za-z.]*/', $used, $m);
        $keys = array_unique($m[0]);
        // Built from the field name in SettingsForm::validate().
        foreach (['pubreadyBaseUrl', 'pubreadyJournalId', 'pubreadyCommentsSecret'] as $field) {
            $keys[] = "plugins.generic.xmlEditor.settings.{$field}.invalid";
        }
        $this->assertGreaterThan(20, count($keys));

        foreach (self::LOCALES as $file) {
            $po = $this->source($file);
            foreach ($keys as $key) {
                $this->assertStringContainsString('msgid "' . $key . '"', $po, "$key in $file");
            }
        }
    }

    public function testCountLabelKeepsThePlaceholder(): void
    {
        foreach (self::LOCALES as $file) {
            $this->assertMatchesRegularExpression(
                '/msgid "plugins\.generic\.xmlEditor\.pubreadyComments\.entryCount"\nmsgstr "[^"\n]*\{\$count\}[^"\n]*"/',
                $this->source($file),
                $file
            );
        }
    }

    public function testUnavailableTextIsTheAgreedOne(): void
    {
        $this->assertStringContainsString('msgstr "Comments are not available right now. Please try again later."', $this->source('locale/en/locale.po'));
    }
}
