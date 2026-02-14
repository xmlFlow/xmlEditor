<?php

namespace APP\plugins\generic\xmlEditor;

use APP\template\TemplateManager;
use PKP\form\Form;
use PKP\form\validation\FormValidatorPost;
use PKP\form\validation\FormValidatorCSRF;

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

    public function initData(): void
    {
        $this->_data = [
            'reorderReferences' => (bool) $this->plugin->getSetting($this->contextId, 'reorderReferences'),
            'splitReferences' => (bool) $this->plugin->getSetting($this->contextId, 'splitReferences'),
            'processBrackets' => (bool) $this->plugin->getSetting($this->contextId, 'processBrackets'),
        ];
    }

    public function readInputData(): void
    {
        $this->readUserVars([
            'reorderReferences',
            'splitReferences',
            'processBrackets',
        ]);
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

        parent::execute(...$functionArgs);
    }
}

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\xmlEditor\SettingsForm', '\SettingsForm');
}
