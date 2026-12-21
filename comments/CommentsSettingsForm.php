<?php

/**
 * @file plugins/generic/xmlEditor/comments/CommentsSettingsForm.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CommentsSettingsForm
 *
 * @brief The three pubReady comments settings of one journal. The secret is
 *  write-only: it is never put back into the form, and a blank field on save
 *  keeps the stored secret.
 */

namespace APP\plugins\generic\xmlEditor\comments;

use APP\template\TemplateManager;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCSRF;
use PKP\form\validation\FormValidatorPost;
use PKP\plugins\Plugin;

class CommentsSettingsForm extends Form
{
    /** The typed secret, kept out of the form data so it is never rendered back. */
    private string $secretInput = '';

    public function __construct(private Plugin $plugin, private int $contextId)
    {
        parent::__construct($plugin->getTemplateResource('commentsSettingsForm.tpl'));
        $this->addCheck(new FormValidatorPost($this));
        $this->addCheck(new FormValidatorCSRF($this));
    }

    public function initData()
    {
        $this->setData(CommentsSettings::BASE_URL, (string) $this->plugin->getSetting($this->contextId, CommentsSettings::BASE_URL));
        $this->setData(CommentsSettings::JOURNAL_ID, (string) $this->plugin->getSetting($this->contextId, CommentsSettings::JOURNAL_ID));
        $this->setData('hasSecret', $this->hasStoredSecret());
    }

    public function readInputData()
    {
        $this->readUserVars([CommentsSettings::BASE_URL, CommentsSettings::JOURNAL_ID, CommentsSettings::SECRET]);
        $this->secretInput = trim((string) $this->getData(CommentsSettings::SECRET));
        $this->setData(CommentsSettings::SECRET, '');
    }

    public function validate($callHooks = true)
    {
        $invalid = CommentsSettings::validate(
            (string) $this->getData(CommentsSettings::BASE_URL),
            (string) $this->getData(CommentsSettings::JOURNAL_ID),
            $this->secretInput,
            $this->hasStoredSecret()
        );
        foreach ($invalid as $field) {
            $this->addError($field, __('plugins.generic.xmlEditor.comments.settings.invalid.' . $field));
        }
        return parent::validate($callHooks) && !$invalid;
    }

    public function fetch($request, $template = null, $display = false)
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'pluginName' => $this->plugin->getName(),
            'hasSecret' => $this->hasStoredSecret(),
        ]);
        return parent::fetch($request, $template, $display);
    }

    public function execute(...$functionArgs)
    {
        $baseUrl = trim((string) $this->getData(CommentsSettings::BASE_URL));
        $journalId = trim((string) $this->getData(CommentsSettings::JOURNAL_ID));
        $secret = $this->secretInput;

        if ($baseUrl === '' && $journalId === '' && $secret === '') {
            // All empty: the feature is off; drop the stored secret too.
            foreach ([CommentsSettings::BASE_URL, CommentsSettings::JOURNAL_ID, CommentsSettings::SECRET] as $name) {
                $this->plugin->updateSetting($this->contextId, $name, '', 'string');
            }
        } else {
            $this->plugin->updateSetting($this->contextId, CommentsSettings::BASE_URL, (string) CommentsSettings::normaliseBaseUrl($baseUrl), 'string');
            $this->plugin->updateSetting($this->contextId, CommentsSettings::JOURNAL_ID, $journalId, 'string');
            if ($secret !== '') {
                $this->plugin->updateSetting($this->contextId, CommentsSettings::SECRET, $secret, 'string');
            }
        }
        parent::execute(...$functionArgs);
    }

    private function hasStoredSecret(): bool
    {
        return PubreadyCommentsClient::decodeSecret((string) $this->plugin->getSetting($this->contextId, CommentsSettings::SECRET)) !== null;
    }
}
