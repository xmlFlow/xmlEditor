<?php

use PHPUnit\Framework\TestCase;

/**
 * The pubReady fields of SettingsForm on the OJS 3.3 fakes: the stored
 * secret never goes back to the browser, a bad field is named, a blank
 * secret keeps the stored one, and nothing invalid is ever written.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class PubreadySettingsFormTest extends TestCase
{
    private const OTHER_SECRET = 'ekEa8YrO33F-mknIW9BlaHcxAkspLTsogieqOo7tfJ4';

    /** @var PubreadyCommentsWorld */
    private $w;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/support/PubreadyCommentsWorld.php';
        require_once __DIR__ . '/../classes/SettingsForm.inc.php';
        import('plugins.generic.xmlEditor.classes.PubreadyCommentsService');
        $this->w = PubreadyCommentsWorld::build();
        OjsStub::$translations = [
            'plugins.generic.xmlEditor.settings.pubready.baseUrlInvalid' => 'Enter the https address of pubReady.',
            'plugins.generic.xmlEditor.settings.pubready.journalIdInvalid' => 'Enter the pubReady journal id.',
            'plugins.generic.xmlEditor.settings.pubready.secretInvalid' => 'Paste the 43-character secret.',
        ];
    }

    /** A form after the manager submitted $fields. */
    private function submitted(array $fields): SettingsForm
    {
        OjsStub::$request->userVars = $fields;
        $form = new SettingsForm($this->w->plugin, 1);
        $form->readInputData();
        return $form;
    }

    private function written(): array
    {
        $out = [];
        foreach ($this->w->plugin->updated as [$contextId, $name, $value]) {
            if (strpos($name, 'pubready') === 0) {
                $out[$name] = $value;
            }
        }
        return $out;
    }

    public function testTheFormLoadsTheSettingsButOnlyWhetherASecretIsStored(): void
    {
        $form = new SettingsForm($this->w->plugin, 1);
        $form->initData();

        $this->assertSame('https://www.pubready.app', $form->getData('pubreadyBaseUrl'));
        $this->assertSame('jrnl-test-0001', $form->getData('pubreadyJournalId'));
        $this->assertTrue($form->getData('pubreadySecretStored'));
        $this->assertNull($form->getData('pubreadyCommentsSecret'));
        $this->assertStringNotContainsString(PubreadyCommentsWorld::SECRET, var_export($form->_data, true));
        $this->assertSame(['FormValidatorPost', 'FormValidatorCSRF'], $form->checks);

        $this->w->configure(null, null, null);
        $empty = new SettingsForm($this->w->plugin, 1);
        $empty->initData();
        $this->assertFalse($empty->getData('pubreadySecretStored'));
        $this->assertSame('', $empty->getData('pubreadyBaseUrl'));
    }

    public function testATypedSecretIsNeverRenderedBackEvenAfterAFailedSave(): void
    {
        $form = $this->submitted(['pubreadyBaseUrl' => 'http://bad', 'pubreadyJournalId' => 'j1', 'pubreadyCommentsSecret' => self::OTHER_SECRET]);
        $this->assertFalse($form->validate());

        $form->fetch(OjsStub::$request);

        $this->assertSame('', $form->getData('pubreadyCommentsSecret'));
        $this->assertTrue($form->getData('pubreadySecretStored'));
        $this->assertSame(1, $form->fetched);
        $this->assertStringNotContainsString(self::OTHER_SECRET, var_export($form->_data, true));
        $this->assertStringNotContainsString(self::OTHER_SECRET, var_export(TemplateManager::getManager()->assigned, true));
    }

    public function testEachBadFieldIsMarkedWithItsMessage(): void
    {
        $this->w->configure(null, null, null);
        $form = $this->submitted(['pubreadyBaseUrl' => 'javascript:alert(1)', 'pubreadyJournalId' => 'a b', 'pubreadyCommentsSecret' => 'short']);

        $this->assertFalse($form->validate());
        $this->assertSame([
            'pubreadyBaseUrl' => 'Enter the https address of pubReady.',
            'pubreadyJournalId' => 'Enter the pubReady journal id.',
            'pubreadyCommentsSecret' => 'Paste the 43-character secret.',
        ], $form->_errors);
        $this->assertSame(['pubreadyBaseUrl', 'pubreadyJournalId', 'pubreadyCommentsSecret'], $form->errorFields);
    }

    public function testAValidSaveWritesTheNormalisedOriginAndKeepsTheStoredSecretWhenBlank(): void
    {
        $form = $this->submitted(['pubreadyBaseUrl' => ' https://PUBREADY.example/ ', 'pubreadyJournalId' => 'j-2', 'pubreadyCommentsSecret' => '']);
        $this->assertTrue($form->validate());
        $form->execute();

        $this->assertSame([
            'pubreadyBaseUrl' => 'https://pubready.example',
            'pubreadyJournalId' => 'j-2',
            'pubreadyCommentsSecret' => PubreadyCommentsWorld::SECRET,
        ], $this->written());
        $this->assertSame(1, $form->executed);
    }

    public function testANewSecretReplacesTheStoredOne(): void
    {
        $form = $this->submitted(['pubreadyBaseUrl' => 'https://www.pubready.app', 'pubreadyJournalId' => 'j1', 'pubreadyCommentsSecret' => self::OTHER_SECRET]);
        $this->assertTrue($form->validate());
        $form->execute();
        $this->assertSame(self::OTHER_SECRET, $this->written()['pubreadyCommentsSecret']);
    }

    public function testClearingTheAddressAndJournalSwitchesTheFeatureOffAndDropsTheSecret(): void
    {
        $form = $this->submitted(['pubreadyBaseUrl' => '', 'pubreadyJournalId' => '', 'pubreadyCommentsSecret' => '']);
        $this->assertTrue($form->validate());
        $form->execute();

        $this->assertSame(['pubreadyBaseUrl' => '', 'pubreadyJournalId' => '', 'pubreadyCommentsSecret' => ''], $this->written());
        $this->assertNull((new PubreadyCommentsService($this->w->plugin))->config(1));
    }

    public function testAnInvalidSaveWritesNoPubreadySettingAtAll(): void
    {
        $form = $this->submitted(['pubreadyBaseUrl' => 'http://www.pubready.app', 'pubreadyJournalId' => 'j1', 'pubreadyCommentsSecret' => self::OTHER_SECRET]);
        $form->execute();

        $this->assertSame([], $this->written());
        $this->assertSame(PubreadyCommentsWorld::SECRET, $this->w->plugin->getSetting(1, 'pubreadyCommentsSecret'));
        // The other settings of the form are still saved.
        $this->assertContains([1, 'signingNoticeEnabled', false], $this->w->plugin->updated);
    }
}
