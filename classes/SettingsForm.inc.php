<?php

import('lib.pkp.classes.form.Form');

class SettingsForm extends Form
{
    private $contextId;

    private $plugin;

    public function __construct($plugin, int $contextId)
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
            // Off unless a manager switches it on.
            'signingNoticeEnabled' => (bool) $this->plugin->getSetting($this->contextId, 'signingNoticeEnabled'),
            'pubreadyBaseUrl' => (string) $this->plugin->getSetting($this->contextId, 'pubreadyBaseUrl'),
            'pubreadyJournalId' => (string) $this->plugin->getSetting($this->contextId, 'pubreadyJournalId'),
            // Only whether a secret is stored; the secret itself never goes back to the browser.
            'pubreadySecretStored' => (string) $this->plugin->getSetting($this->contextId, 'pubreadyCommentsSecret') !== '',
        ];
    }

    public function readInputData(): void
    {
        $this->readUserVars([
            'reorderReferences',
            'splitReferences',
            'processBrackets',
            'signingNoticeEnabled',
            'pubreadyBaseUrl',
            'pubreadyJournalId',
            'pubreadyCommentsSecret',
        ]);
    }

    /**
     * The pubReady comments fields are checked as a group: a blank secret
     * keeps the stored one, blank URL and journal id switch the feature off.
     */
    public function validate($callHooks = true)
    {
        foreach ($this->resolvePubready()['errors'] as $field => $key) {
            $this->addError($field, __($key));
            $this->addErrorField($field);
        }
        return parent::validate($callHooks);
    }

    private function resolvePubready(): array
    {
        import('plugins.generic.xmlEditor.classes.PubreadyRequestSigner');
        import('plugins.generic.xmlEditor.classes.PubreadyCommentsSettings');
        return PubreadyCommentsSettings::resolveSave(
            $this->getData('pubreadyBaseUrl'),
            $this->getData('pubreadyJournalId'),
            $this->getData('pubreadyCommentsSecret'),
            $this->plugin->getSetting($this->contextId, 'pubreadyCommentsSecret')
        );
    }

    public function fetch($request, $template = null, $display = false)
    {
        $templateMgr = TemplateManager::getManager($request);

        import('plugins.generic.xmlEditor.classes.JournalMetadataService');
        $metadataService = new JournalMetadataService($this->plugin);
        $syncStatus = $metadataService->getSyncStatus($this->contextId);
        $metadata = $metadataService->getStoredMetadata($this->contextId);

        // Never render a typed secret back into the form, not even after a failed save.
        $this->setData('pubreadyCommentsSecret', '');
        if ($this->getData('pubreadySecretStored') === null) {
            $this->setData('pubreadySecretStored', (string) $this->plugin->getSetting($this->contextId, 'pubreadyCommentsSecret') !== '');
        }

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
        $this->plugin->updateSetting(
            $this->contextId,
            'signingNoticeEnabled',
            (bool) $this->getData('signingNoticeEnabled')
        );

        $pubready = $this->resolvePubready();
        if ($pubready['values'] !== null) {
            foreach ($pubready['values'] as $field => $value) {
                $this->plugin->updateSetting($this->contextId, $field, $value);
            }
        }

        parent::execute(...$functionArgs);
    }
}
