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
        $this->setData(PubreadyCommentsSettings::BASE_URL, (string) $this->plugin->getSetting($this->contextId, PubreadyCommentsSettings::BASE_URL));
        $this->setData(PubreadyCommentsSettings::JOURNAL_ID, (string) $this->plugin->getSetting($this->contextId, PubreadyCommentsSettings::JOURNAL_ID));
        // Only whether a secret is stored; the secret itself never goes back to the browser.
        $this->setData('pubreadyHasSecret', $this->hasStoredSecret());
        parent::initData();
    }

    public function readInputData()
    {
        $this->readUserVars(['signingNoticeEnabled', 'pubreadyBaseUrl', 'pubreadyJournalId', 'pubreadyCommentsSecret']);
        $this->setData('pubreadyHasSecret', $this->hasStoredSecret());
        parent::readInputData();
    }

    public function validate($callHooks = true)
    {
        $valid = parent::validate($callHooks);
        $errors = PubreadyCommentsSettings::saveErrors(
            (string) $this->getData(PubreadyCommentsSettings::BASE_URL),
            (string) $this->getData(PubreadyCommentsSettings::JOURNAL_ID),
            (string) $this->getData(PubreadyCommentsSettings::SECRET),
            $this->hasStoredSecret()
        );
        foreach ($errors as $field) {
            $this->addError($field, __('plugins.generic.xmlEditor.settings.' . $field . '.invalid'));
        }
        return $valid && $errors === [];
    }

    public function execute(...$functionArgs)
    {
        $this->plugin->updateSetting($this->contextId, SigningNotice::SETTING, (bool) $this->getData('signingNoticeEnabled'), 'bool');

        $baseUrl = trim((string) $this->getData(PubreadyCommentsSettings::BASE_URL));
        $journalId = trim((string) $this->getData(PubreadyCommentsSettings::JOURNAL_ID));
        $secret = trim((string) $this->getData(PubreadyCommentsSettings::SECRET));
        $this->plugin->updateSetting($this->contextId, PubreadyCommentsSettings::BASE_URL, $baseUrl === '' ? '' : (string) PubreadyCommentsSettings::normalizeBaseUrl($baseUrl), 'string');
        $this->plugin->updateSetting($this->contextId, PubreadyCommentsSettings::JOURNAL_ID, $journalId, 'string');
        // A blank field keeps the stored secret.
        if ($secret !== '') {
            $this->plugin->updateSetting($this->contextId, PubreadyCommentsSettings::SECRET, $secret, 'string');
        }
        return parent::execute(...$functionArgs);
    }

    private function hasStoredSecret(): bool
    {
        return (string) $this->plugin->getSetting($this->contextId, PubreadyCommentsSettings::SECRET) !== '';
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
            'pubreadyBaseUrl' => (string) $this->getData(PubreadyCommentsSettings::BASE_URL),
            'pubreadyJournalId' => (string) $this->getData(PubreadyCommentsSettings::JOURNAL_ID),
            'pubreadyHasSecret' => (bool) $this->getData('pubreadyHasSecret'),
        ]);
        // Form::fetch() assigns the form data last; clear the secret there so it
        // is never echoed back, also not after a failed save.
        $this->setData(PubreadyCommentsSettings::SECRET, '');

        return parent::fetch($request, $template, $display);
    }
}

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\xmlEditor\SettingsForm', '\SettingsForm');
}
