<?php

namespace APP\plugins\generic\xmlEditor;

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\xmlEditor\controllers\PubreadyCommentsHandler;
use APP\plugins\generic\xmlEditor\controllers\XmlEditorHandler;
use APP\plugins\generic\xmlEditor\mailables\CommentAuthorActionNotifyEditors;
use APP\plugins\generic\xmlEditor\mailables\CommentsSharedNotifyAuthors;
use APP\template\TemplateManager;
use PKP\core\JSONMessage;
use PKP\handler\APIHandler;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\AjaxModal;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;

class XmlEditorPlugin extends GenericPlugin
{
    private ?JournalMetadataService $metadataService = null;

    public function getDisplayName(): string
    {
        return __('plugins.generic.xmlEditor.displayName');
    }

    public function getDescription(): string
    {
        return __('plugins.generic.xmlEditor.description');
    }

    public function register($category, $path, $mainContextId = null): bool
    {
        if (parent::register($category, $path, $mainContextId)) {
            if ($this->getEnabled()) {
                Hook::add('LoadHandler', [$this, 'callbackLoadHandler']);
                Hook::add('APIHandler::endpoints::plugin', [$this, 'addApiRoutes']);
                Hook::add('Template::SubmissionWizard::Section::Review', [$this, 'addSigningNotice']);
                Hook::add('TemplateManager::setupBackendPage', [$this, 'addPubreadyCommentsEntry']);
                Hook::add('Mailer::Mailables', [$this, 'addCommentMailables']);

                // OJS lists no CONTRACT library category; the submission
                // library grid builds its categories from these maps, so a
                // filed agreement would be stored but never shown without them.
                Hook::add('PublisherLibrary::types::suffixes', [$this, 'addContractLibraryType']);
                Hook::add('PublisherLibrary::types::titles', [$this, 'addContractLibraryType']);
                Hook::add('PublisherLibrary::types::names', [$this, 'addContractLibraryType']);

                $this->_registerTemplateResource();

                $this->autoSyncMetadataIfNeeded($mainContextId);
            }
            return true;
        }
        return false;
    }

    /**
     * Register the plugin's API controller
     *
     * @hook APIHandler::endpoints::plugin
     */
    public function addApiRoutes(string $hookName, \PKP\core\APIRouter $apiRouter): bool
    {
        $controller = new api\v1\xmlEditor\XmlEditorController();
        $apiRouter->registerPluginApiControllers([$controller]);

        return Hook::CONTINUE;
    }

    /**
     * The author-comment e-mails, listed under Workflow → Emails.
     *
     * @hook Mailer::Mailables [[$mailables, $context]]
     */
    public function addCommentMailables(string $hookName, array $args): bool
    {
        $this->ensureCommentMailTemplates();
        $args[0]->push(CommentsSharedNotifyAuthors::class);
        $args[0]->push(CommentAuthorActionNotifyEditors::class);
        return Hook::CONTINUE;
    }

    /**
     * Install the default comment-mail templates if they are missing. Fresh
     * installs get them from Installer::postInstall; an install that only
     * updated the plugin files never runs it, and the Emails page fails on a
     * mailable without its default template. Edited templates are kept.
     */
    public function ensureCommentMailTemplates(): void
    {
        $dao = Repo::emailTemplate()->dao;
        if ($dao->defaultTemplateIsInstalled(CommentMailer::TEMPLATE_SHARED)
            && $dao->defaultTemplateIsInstalled(CommentMailer::TEMPLATE_AUTHOR_ACTION)) {
            return;
        }
        $locales = [];
        foreach (Application::get()->getRequest()->getSite()->getInstalledLocales() as $locale) {
            if (file_exists($this->getPluginPath() . "/locale/{$locale}/emails.po")) {
                $locales[] = $locale;
            }
        }
        $dao->installEmailTemplates($this->getInstallEmailTemplatesFile(), $locales ?: ['en'], null, true);
    }

    /**
     * @copydoc Plugin::getInstallEmailTemplatesFile()
     */
    public function getInstallEmailTemplatesFile()
    {
        return $this->getPluginPath() . '/emailTemplates.xml';
    }

    /**
     * Tell the author, on the last review step, that the publishing agreement
     * follows by e-mail. Off unless the journal turns signingNoticeEnabled on.
     *
     * @hook Template::SubmissionWizard::Section::Review
     */
    public function addSigningNotice(string $hookName, array $params): bool
    {
        $step = (string) ($params[0]['step'] ?? '');
        if ($step !== SigningNotice::REVIEW_STEP) {
            return Hook::CONTINUE;
        }
        $context = Application::get()->getRequest()->getContext();
        if (!$context) {
            return Hook::CONTINUE;
        }
        $output = &$params[2];
        $output .= SigningNotice::reviewSectionHtml(
            (bool) $this->getSetting($context->getId(), SigningNotice::SETTING),
            $step,
            SigningNotice::text(__(SigningNotice::LOCALE_KEY))
        );
        return Hook::CONTINUE;
    }

    /**
     * The "pubReady comments (N open)" entry in the header of the 3.5 workflow
     * (Vue; the workflow store's getHeaderItems). Only when the journal has
     * the pubReady comments settings; the count endpoint checks the user.
     *
     * @hook TemplateManager::setupBackendPage
     */
    public function addPubreadyCommentsEntry(string $hookName): bool
    {
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        if (!$context || !$request->getUser()) {
            return Hook::CONTINUE;
        }
        $contextId = (int) $context->getId();
        $config = PubreadyCommentsSettings::config(
            $this->getSetting($contextId, PubreadyCommentsSettings::BASE_URL),
            $this->getSetting($contextId, PubreadyCommentsSettings::JOURNAL_ID),
            $this->getSetting($contextId, PubreadyCommentsSettings::SECRET)
        );
        if ($config === null) {
            return Hook::CONTINUE;
        }

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->addJavaScript(
            'xmlEditorPubreadyCommentsConfig',
            PubreadyCommentsEntry::inlineConfig(
                $request->url(null, 'xmlEditor', 'pubreadyCommentsCount', ['__SUBMISSION_ID__']),
                $request->url(null, 'xmlEditor', 'pubreadyComments', ['__SUBMISSION_ID__']),
                __('plugins.generic.xmlEditor.pubreadyComments.entry'),
                __('plugins.generic.xmlEditor.pubreadyComments.entryCount', ['count' => '__COUNT__'])
            ),
            ['inline' => true, 'contexts' => 'backend']
        );
        $templateMgr->addJavaScript(
            'xmlEditorPubreadyCommentsEntry',
            $request->getBaseUrl() . '/' . $this->getPluginPath() . '/js/pubreadyCommentsEntry.js',
            ['contexts' => 'backend', 'priority' => TemplateManager::STYLE_SEQUENCE_LAST]
        );
        return Hook::CONTINUE;
    }

    /**
     * @hook PublisherLibrary::types::suffixes
     * @hook PublisherLibrary::types::titles
     * @hook PublisherLibrary::types::names
     */
    public function addContractLibraryType(string $hookName, array $args): bool
    {
        $map = &$args[0];
        $map[\PKP\context\LibraryFile::LIBRARY_FILE_TYPE_CONTRACT] = match ($hookName) {
            'PublisherLibrary::types::suffixes' => 'CON',
            'PublisherLibrary::types::titles' => 'settings.libraryFiles.category.contracts',
            default => 'contracts',
        };
        return Hook::CONTINUE;
    }

    private function autoSyncMetadataIfNeeded(?int $contextId): void
    {
        if ($contextId === null) {
            $request = Application::get()->getRequest();
            $context = $request->getContext();
            if ($context) {
                $contextId = $context->getId();
            }
        }

        if ($contextId === null) {
            return;
        }

        $lastSynced = $this->getSetting($contextId, 'lastSyncedTimestamp');
        if ($lastSynced === null) {
            $this->syncJournalMetadata($contextId);
        }
    }

    public function syncJournalMetadata(int $contextId): array
    {
        $metadataService = new JournalMetadataService($this);
        return $metadataService->syncMetadata($contextId);
    }

    public function getMetadataService(): JournalMetadataService
    {
        if ($this->metadataService === null) {
            $this->metadataService = new JournalMetadataService($this);
        }
        return $this->metadataService;
    }

    public function getCanEnable(): bool
    {
        return true;
    }

    public function getCanDisable(): bool
    {
        return true;
    }

    public function getPluginUrl($request): string
    {
        return $request->getBaseUrl() . '/' . $this->getPluginPath();
    }

    public function getApiUrl($request): string
    {
        $context = $request->getContext();
        $contextPath = $context ? $context->getPath() : 'index';
        return $request->getBaseUrl() . '/' . $contextPath . '/api/v1/xmlEditor';
    }

    public function callbackLoadHandler(string $hookName, array $args): bool
    {
        $page = $args[0];
        $op = $args[1];
        $handler = &$args[3];

        switch ("$page/$op") {
            case 'xmlEditor/diagnostic':
            case 'xmlEditor/createGalley':
                // Issue galley endpoints
            case 'xmlEditor/createIssueGalley':
            case 'xmlEditor/getIssueGalley':
            case 'xmlEditor/deleteIssueGalley':
            case 'xmlEditor/listIssueGalleys':
                $handler = new XmlEditorHandler($this);
                return true;
            case 'xmlEditor/pubreadyComments':
            case 'xmlEditor/pubreadyCommentsCount':
                $handler = new PubreadyCommentsHandler($this);
                return true;
        }

        return Hook::CONTINUE;
    }

    public function getActions($request, $actionArgs): array
    {
        $router = $request->getRouter();
        return array_merge(
            $this->getEnabled() ? [
                new LinkAction(
                    'settings',
                    new AjaxModal(
                        $router->url($request, null, null, 'manage', null, [
                            'verb' => 'settings',
                            'plugin' => $this->getName(),
                            'category' => 'generic'
                        ]),
                        $this->getDisplayName()
                    ),
                    __('manager.plugins.settings'),
                    null
                ),
            ] : [],
            parent::getActions($request, $actionArgs)
        );
    }

    public function manage($args, $request)
    {
        switch ($request->getUserVar('verb')) {
            case 'settings':
                $context = $request->getContext();
                $contextId = $context ? $context->getId() : CONTEXT_SITE;

                $form = new SettingsForm($this, $contextId);

                if ($request->getUserVar('save')) {
                    $form->readInputData();
                    if ($form->validate()) {
                        $form->execute();
                        return new JSONMessage(true);
                    }
                } else {
                    $form->initData();
                }
                return new JSONMessage(true, $form->fetch($request));
        }
        return parent::manage($args, $request);
    }
}

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\xmlEditor\XmlEditorPlugin', '\XmlEditorPlugin');
}
