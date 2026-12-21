<?php

use PHPUnit\Framework\TestCase;

/**
 * The secret is shown to the journal admin once, in pubReady. OJS must never
 * send it back to a browser: the form leaves the field empty, and an empty
 * field on save keeps the stored secret. PKP\form\Form needs a booted OJS,
 * so these rules are pinned at source level; the value rules themselves are
 * CommentsSettingsTest.
 */
class CommentsSettingsFormTest extends TestCase
{
    private string $form;
    private string $template;

    protected function setUp(): void
    {
        $this->form = file_get_contents(__DIR__ . '/../../comments/CommentsSettingsForm.php');
        $this->template = file_get_contents(__DIR__ . '/../../templates/commentsSettingsForm.tpl');
    }

    private function methodBody(string $name): string
    {
        $this->assertMatchesRegularExpression('/function ' . $name . '\(/', $this->form, "$name should be defined");
        preg_match('/function ' . $name . '\(.*?(?=\n    (?:public|private|protected) function |\n}\s*$)/s', $this->form, $m);
        return $m[0];
    }

    public function testTheStoredSecretIsNeverPutIntoTheForm(): void
    {
        $init = $this->methodBody('initData');
        $this->assertStringNotContainsString("setData(CommentsSettings::SECRET", $init);
        $this->assertStringNotContainsString("setData('pubreadyCommentsSecret'", $init);
        $this->assertStringContainsString("'hasSecret'", $init, 'the form only says whether one is stored');
    }

    public function testTheSecretFieldIsAnEmptyPasswordField(): void
    {
        $this->assertMatchesRegularExpression('/type="password"[^>]*name="pubreadyCommentsSecret"|name="pubreadyCommentsSecret"[^>]*type="password"/', $this->template);
        preg_match('/<input[^>]*name="pubreadyCommentsSecret"[^>]*>/', $this->template, $m);
        $this->assertStringNotContainsString('value=', $m[0]);
        $this->assertStringContainsString('autocomplete="new-password"', $m[0]);
    }

    public function testABlankSecretOnSaveKeepsTheStoredOne(): void
    {
        $execute = $this->methodBody('execute');
        $this->assertMatchesRegularExpression("/if \(\\\$secret !== ''\) \{\s*\\\$this->plugin->updateSetting\(\\\$this->contextId, CommentsSettings::SECRET/", $execute);
    }

    public function testSaveValidatesWithTheSharedRules(): void
    {
        $this->assertStringContainsString('CommentsSettings::validate(', $this->methodBody('validate'));
        $this->assertStringContainsString('new FormValidatorCSRF($this)', $this->form);
        $this->assertStringContainsString('new FormValidatorPost($this)', $this->form);
    }

    public function testTheSecretIsNeverLoggedOrEchoed(): void
    {
        foreach (['error_log', 'var_dump', 'print_r', 'echo '] as $leak) {
            $this->assertStringNotContainsString($leak, $this->form);
        }
    }
}
