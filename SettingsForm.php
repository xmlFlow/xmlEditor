<?php

namespace APP\plugins\generic\xmlEditor;

use APP\template\TemplateManager;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCSRF;
use PKP\form\validation\FormValidatorPost;

class SettingsForm extends Form
{
    private int $contextId;
    private XmlEditorPlugin $plugin;

    /** pubReady settings checked in validate(), written in execute(). */
    private array $pubreadyValues = [];

    public function __construct(XmlEditorPlugin $plugin, int $contextId)
    {
        parent::__construct($plugin->getTemplateResource('settingsForm.tpl'));

        $this->plugin = $plugin;
        $this->contextId = $contextId;

        $this->addCheck(new FormValidatorPost($this));
        $this->addCheck(new FormValidatorCSRF($this));
    }

    public function initData(): void
    {
        $this->_data = [
            'reorderReferences' => (bool) $this->plugin->getSetting($this->contextId, 'reorderReferences'),
            'splitReferences' => (bool) $this->plugin->getSetting($this->contextId, 'splitReferences'),
            'processBrackets' => (bool) $this->plugin->getSetting($this->contextId, 'processBrackets'),
            'signingNoticeEnabled' => (bool) $this->plugin->getSetting($this->contextId, 'signingNoticeEnabled'),
            PubreadySettings::BASE_URL => (string) $this->plugin->getSetting($this->contextId, PubreadySettings::BASE_URL),
            PubreadySettings::JOURNAL_ID => (string) $this->plugin->getSetting($this->contextId, PubreadySettings::JOURNAL_ID),
            // The secret is never sent back to the browser; a blank field keeps it.
            PubreadySettings::SECRET => '',
        ];
    }

    public function readInputData(): void
    {
        $this->readUserVars([
            'reorderReferences',
            'splitReferences',
            'processBrackets',
            'signingNoticeEnabled',
            PubreadySettings::BASE_URL,
            PubreadySettings::JOURNAL_ID,
            PubreadySettings::SECRET,
        ]);
    }

    public function validate($callHooks = true)
    {
        $check = PubreadySettings::validate(
            (string) $this->getData(PubreadySettings::BASE_URL),
            (string) $this->getData(PubreadySettings::JOURNAL_ID),
            (string) $this->getData(PubreadySettings::SECRET),
            $this->hasStoredSecret()
        );
        foreach ($check['errors'] as $field => $messageKey) {
            $this->addError($field, __($messageKey));
            $this->addErrorField($field);
        }
        $this->pubreadyValues = $check['values'];
        // Never echo a typed secret back into the form, valid or not.
        $this->setData(PubreadySettings::SECRET, '');
        return parent::validate($callHooks) && $check['errors'] === [];
    }

    private function hasStoredSecret(): bool
    {
        return (string) $this->plugin->getSetting($this->contextId, PubreadySettings::SECRET) !== '';
    }

    public function fetch($request, $template = null, $display = false)
    {
        $templateMgr = TemplateManager::getManager($request);

        $metadataService = new JournalMetadataService($this->plugin);
        $syncStatus = $metadataService->getSyncStatus($this->contextId);
        $metadata = $metadataService->getStoredMetadata($this->contextId);

        $templateMgr->assign([
            'pluginName' => $this->plugin->getName(),
            'syncStatus' => $syncStatus,
            'journalMetadata' => $metadata,
            'baseUrl' => $request->getBaseUrl(),
            'pubreadyHasSecret' => $this->hasStoredSecret(),
        ]);

        return parent::fetch($request, $template, $display);
    }

    public function execute(...$functionArgs)
    {
        $this->plugin->updateSetting(
            $this->contextId,
            'reorderReferences',
            (bool) $this->getData('reorderReferences')
        );
        $this->plugin->updateSetting(
            $this->contextId,
            'splitReferences',
            (bool) $this->getData('splitReferences')
        );
        $this->plugin->updateSetting(
            $this->contextId,
            'processBrackets',
            (bool) $this->getData('processBrackets')
        );
        $this->plugin->updateSetting(
            $this->contextId,
            'signingNoticeEnabled',
            (bool) $this->getData('signingNoticeEnabled')
        );
        foreach ($this->pubreadyValues as $key => $value) {
            $this->plugin->updateSetting($this->contextId, $key, $value);
        }

        parent::execute(...$functionArgs);
    }
}

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\xmlEditor\SettingsForm', '\SettingsForm');
}
