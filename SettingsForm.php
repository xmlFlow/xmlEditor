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

    public function __construct(XmlEditorPlugin $plugin, int $contextId)
    {
        parent::__construct($plugin->getTemplateResource('settingsForm.tpl'));

        $this->plugin = $plugin;
        $this->contextId = $contextId;

        $this->addCheck(new FormValidatorPost($this));
        $this->addCheck(new FormValidatorCSRF($this));
    }

    public function initData()
    {
        $this->setData('signingNoticeEnabled', (bool) $this->plugin->getSetting($this->contextId, SigningNotice::SETTING));
        parent::initData();
    }

    public function readInputData()
    {
        $this->readUserVars(['signingNoticeEnabled']);
        parent::readInputData();
    }

    public function execute(...$functionArgs)
    {
        $this->plugin->updateSetting($this->contextId, SigningNotice::SETTING, (bool) $this->getData('signingNoticeEnabled'), 'bool');
        return parent::execute(...$functionArgs);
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
            'signingNoticeEnabled' => (bool) $this->getData('signingNoticeEnabled'),
        ]);

        return parent::fetch($request, $template, $display);
    }
}

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\xmlEditor\SettingsForm', '\SettingsForm');
}
