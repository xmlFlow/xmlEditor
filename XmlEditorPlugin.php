<?php

namespace APP\plugins\generic\xmlEditor;

use APP\core\Application;
use APP\template\TemplateManager;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\AjaxModal;
use PKP\linkAction\request\PostAndRedirectAction;
use PKP\core\JSONMessage;
use PKP\core\PKPRequest;
use APP\facades\Repo;
use PKP\context\LibraryFile;
use PKP\db\DAORegistry;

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
                Hook::add('TemplateManager::fetch', [$this, 'templateFetchCallback']);
                Hook::add('Template::SubmissionWizard::Section::Review', [$this, 'addSigningNotice']);
                Hook::add('Template::Workflow', [$this, 'addAgreementStatus']);

                $this->ensureApiSymlink();

                $this->_registerTemplateResource();

                $this->autoSyncMetadataIfNeeded($mainContextId);
            }
            return true;
        }
        return false;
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
        return $this->isApiSymlinkPossible();
    }

    public function getCanDisable(): bool
    {
        return true;
    }

    private function isApiSymlinkPossible(): bool
    {
        $apiDir = BASE_SYS_DIR . '/api/v1';
        return is_writable($apiDir) || is_writable(BASE_SYS_DIR . '/api');
    }

    private function ensureApiSymlink(): void
    {
        $symlinkPath = BASE_SYS_DIR . '/api/v1/xmlEditor';
        $targetPath = $this->getPluginPath() . '/api/v1/xmlEditor';

        if (is_link($symlinkPath)) {
            if (readlink($symlinkPath) === realpath($targetPath)) {
                return;
            }
            @unlink($symlinkPath);
        }

        if (is_dir($symlinkPath) && !is_link($symlinkPath)) {
            error_log('XML Editor: Cannot create API symlink - directory already exists at ' . $symlinkPath);
            return;
        }

        if (@symlink(realpath($targetPath), $symlinkPath)) {
            error_log('XML Editor: Created API symlink at ' . $symlinkPath);
        } else {
            error_log('XML Editor: Failed to create API symlink. Please manually create: ln -s ' . realpath($targetPath) . ' ' . $symlinkPath);
        }
    }

    private function removeApiSymlink(): void
    {
        $symlinkPath = BASE_SYS_DIR . '/api/v1/xmlEditor';

        if (is_link($symlinkPath)) {
            @unlink($symlinkPath);
            error_log('XML Editor: Removed API symlink at ' . $symlinkPath);
        }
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

        switch ("$page/$op") {
            case 'xmlEditor/convertWordToXml':
            case 'xmlEditor/diagnostic':
            case 'xmlEditor/createGalley':
            // Issue galley endpoints
            case 'xmlEditor/createIssueGalley':
            case 'xmlEditor/getIssueGalley':
            case 'xmlEditor/deleteIssueGalley':
            case 'xmlEditor/listIssueGalleys':
                define('HANDLER_CLASS', 'XmlEditorHandler');
                define('XMLEDITOR_PLUGIN_NAME', $this->getName());
                $args[2] = $this->getPluginPath() . DIRECTORY_SEPARATOR . 'controllers' . DIRECTORY_SEPARATOR . 'XmlEditorHandler.php';
                break;
        }

        return Hook::CONTINUE;
    }

    public function templateFetchCallback(string $hookName, array $params): bool
    {
        $request = $this->getRequest();
        $router = $request->getRouter();
        $dispatcher = $router->getDispatcher();

        $templateMgr = $params[0];
        $resourceName = $params[1];

        if ($resourceName == 'controllers/grid/gridRow.tpl') {
            $row = $templateMgr->getTemplateVars('row');
            $data = $row->getData();

            if (is_array($data) && isset($data['submissionFile'])) {
                $submissionFile = $data['submissionFile'];
                $fileExtension = strtolower($submissionFile->getData('mimetype'));

                $stageId = (int) $request->getUserVar('stageId');

                if ($fileExtension == 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
                    $this->addConvertWordToXmlAction($row, $dispatcher, $request, $submissionFile, $stageId);
                }
            }
        }

        return Hook::CONTINUE;
    }

    /**
     * Tells the author, on the review step of the submission wizard, that the
     * publishing agreement follows by e-mail. Off unless the journal turned
     * on signingNoticeEnabled. Informs only: it never blocks the submit.
     */
    public function addSigningNotice(string $hookName, array $args): bool
    {
        $params = $args[0];
        $output = &$args[2];

        // The hook fires once per review section; show the notice once.
        if (($params['step'] ?? null) !== 'details') {
            return Hook::CONTINUE;
        }
        $context = $this->getRequest()->getContext();
        if (!$context || !$this->getSetting((int) $context->getId(), 'signingNoticeEnabled')) {
            return Hook::CONTINUE;
        }

        $output .= SigningNotices::wizardNotice(__('plugins.generic.xmlEditor.signing.wizardNotice'));
        return Hook::CONTINUE;
    }

    /**
     * Adds a read-only "Publishing agreement" tab to the editor workflow when a
     * signed agreement was filed through the contracts route. Nothing otherwise.
     */
    public function addAgreementStatus(string $hookName, array $args): bool
    {
        $smarty = $args[1];
        $output = &$args[2];

        $request = $this->getRequest();
        // The same hook fires on the author dashboard; the status is for editors.
        if ($request->getRequestedPage() !== 'workflow') {
            return Hook::CONTINUE;
        }
        $context = $request->getContext();
        $submission = $smarty->getTemplateVars('submission');
        if (!$context || !is_object($submission) || !method_exists($submission, 'getId')) {
            return Hook::CONTINUE;
        }
        $contextId = (int) $context->getId();
        if ((int) $submission->getData('contextId') !== $contextId) {
            return Hook::CONTINUE;
        }

        $libraryFileDao = DAORegistry::getDAO('LibraryFileDAO'); /** @var \PKP\context\LibraryFileDAO $libraryFileDao */
        $files = $libraryFileDao->getBySubmissionId((int) $submission->getId());
        $days = [];
        while ($file = $files->next()) {
            if (
                (int) $file->getContextId() === $contextId
                && (int) $file->getType() === LibraryFile::LIBRARY_FILE_TYPE_CONTRACT
                && (string) $file->getData(ContractFilingRequest::SETTING_SHA256) !== ''
            ) {
                $days[] = $file->getData(ContractFilingRequest::SETTING_SIGNED_DATE);
            }
        }
        $day = SigningNotices::latestSignedDay($days);
        if ($day === null) {
            return Hook::CONTINUE;
        }

        $date = SigningNotices::formatDay($day, (string) $context->getLocalizedDateFormatShort());
        $output .= SigningNotices::agreementTab(
            __('plugins.generic.xmlEditor.signing.agreementTab'),
            __('plugins.generic.xmlEditor.signing.agreementStatus', ['date' => $date])
        );
        return Hook::CONTINUE;
    }

    private function addConvertWordToXmlAction(
        $row,
        $dispatcher,
        PKPRequest $request,
        $submissionFile,
        int $stageId
    ): void {
        $submissionId = $submissionFile->getData('submissionId');

        $conversionUrl = $dispatcher->url($request, ROUTE_PAGE, null, 'xmlEditor', 'convertWordToXml', null, [
            'submissionId' => $submissionId,
            'submissionFileId' => $submissionFile->getData('id'),
            'stageId' => $stageId
        ]);

        $redirectUrl = $dispatcher->url($request, ROUTE_PAGE, null, 'workflow', 'access', $submissionId);

        $row->addAction(new LinkAction(
            'xmleditor_convert',
            new PostAndRedirectAction($conversionUrl, $redirectUrl),
            __('plugins.generic.xmlEditor.links.convertWordToXml'),
            null
        ));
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
