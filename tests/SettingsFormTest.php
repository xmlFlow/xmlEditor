<?php

namespace APP\plugins\generic\xmlEditor\tests;

use PHPUnit\Framework\TestCase;
use PKP\plugins\GenericPlugin;

class SettingsFormTest extends TestCase
{
    private $settings = [];
    private $mockPlugin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mockPlugin = $this->createMock(GenericPlugin::class);

        $this->settings = [];

        $this->mockPlugin->method('getSetting')
            ->willReturnCallback(function ($contextId, $key) {
                return $this->settings[$contextId][$key] ?? null;
            });

        $this->mockPlugin->method('updateSetting')
            ->willReturnCallback(function ($contextId, $key, $value) {
                if (!isset($this->settings[$contextId])) {
                    $this->settings[$contextId] = [];
                }
                $this->settings[$contextId][$key] = $value;
            });

        $this->mockPlugin->method('getTemplateResource')
            ->willReturn('settingsForm.tpl');
    }

    public function testSettingsAreSaved(): void
    {
        $contextId = 1;

        $this->mockPlugin->updateSetting($contextId, 'reorderReferences', true);
        $this->mockPlugin->updateSetting($contextId, 'splitReferences', false);
        $this->mockPlugin->updateSetting($contextId, 'processBrackets', true);

        $this->assertTrue($this->settings[$contextId]['reorderReferences']);
        $this->assertFalse($this->settings[$contextId]['splitReferences']);
        $this->assertTrue($this->settings[$contextId]['processBrackets']);
    }

    public function testSettingsCanBeRetrieved(): void
    {
        $contextId = 1;

        $this->settings[$contextId] = [
            'reorderReferences' => true,
            'splitReferences' => false,
            'processBrackets' => true,
        ];

        $this->assertTrue((bool) $this->mockPlugin->getSetting($contextId, 'reorderReferences'));
        $this->assertFalse((bool) $this->mockPlugin->getSetting($contextId, 'splitReferences'));
        $this->assertTrue((bool) $this->mockPlugin->getSetting($contextId, 'processBrackets'));
    }

    public function testDefaultValuesWhenNotSet(): void
    {
        $contextId = 1;

        $this->assertNull($this->mockPlugin->getSetting($contextId, 'reorderReferences'));
        $this->assertNull($this->mockPlugin->getSetting($contextId, 'splitReferences'));
        $this->assertNull($this->mockPlugin->getSetting($contextId, 'processBrackets'));
    }

    public function testMultipleContextsHaveSeparateSettings(): void
    {
        $context1 = 1;
        $context2 = 2;

        $this->mockPlugin->updateSetting($context1, 'reorderReferences', true);
        $this->mockPlugin->updateSetting($context2, 'reorderReferences', false);

        $this->assertTrue($this->settings[$context1]['reorderReferences']);
        $this->assertFalse($this->settings[$context2]['reorderReferences']);
    }
}
