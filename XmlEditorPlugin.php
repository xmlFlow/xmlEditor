<?php

namespace APP\plugins\generic\xmlEditor;

use APP\core\Application;
use APP\plugins\generic\xmlEditor\controllers\PubreadyCommentsHandler;
use APP\plugins\generic\xmlEditor\mailables\CommentsAuthorActionMail;
use APP\plugins\generic\xmlEditor\mailables\CommentsSharedMail;
use Illuminate\Support\Facades\DB;
use PKP\context\LibraryFile;
use PKP\core\JSONMessage;
use PKP\db\DAORegistry;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\AjaxModal;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\security\Role;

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
                Hook::add('Template::SubmissionWizard::Section::Review', [$this, 'addSigningNotice']);
                Hook::add('Template::Workflow', [$this, 'addAgreementStatus']);
                Hook::add('Template::Workflow', [$this, 'addPubreadyCommentsEntry']);
                Hook::add('Mailer::Mailables', [$this, 'addMailables']);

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

    /**
     * Fresh installs and OJS upgrades install the comment e-mail templates
     * from this file (core Installer::postInstall hook).
     */
    public function getInstallEmailTemplatesFile()
    {
        return $this->getPluginPath() . '/emailTemplates.xml';
    }

    /**
     * Lists the comment e-mails under Workflow > Emails. An install that
     * already ran gets the default templates here, the first time the list
     * is built, since the installer hook does not run again for it.
     */
    public function addMailables(string $hookName, array $args): bool
    {
        CommentMailer::ensureEmailTemplates();
        foreach ([CommentsSharedMail::class, CommentsAuthorActionMail::class] as $mailable) {
            $args[0]->push($mailable);
        }
        return Hook::CONTINUE;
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
            case PubreadyCommentsPage::PAGE . '/' . PubreadyCommentsPage::OP_COMMENTS:
            case PubreadyCommentsPage::PAGE . '/' . PubreadyCommentsPage::OP_ACTION:
                $args[3] = new PubreadyCommentsHandler($this);
                // OJS 3.4 uses a hook's handler only when the hook returns true.
                return Hook::ABORT;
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

    /** How long the dashboard waits for the open count before showing the tab without it. */
    private const COMMENTS_COUNT_TIMEOUT = 2.0;

    /**
     * Adds a "pubReady comments (N open)" tab to the author dashboard and the
     * editor workflow, linking to the comments page. Only when the journal is
     * set up for pubReady comments and the user is an author or editor of the
     * submission; the count is left out when pubReady does not answer fast.
     */
    public function addPubreadyCommentsEntry(string $hookName, array $args): bool
    {
        // Contract §5: the OJS workflow page always renders, whatever fails here.
        try {
            $smarty = $args[1];
            $output = &$args[2];

            $request = $this->getRequest();
            if (!in_array($request->getRequestedPage(), ['workflow', 'authorDashboard'], true)) {
                return Hook::CONTINUE;
            }
            $context = $request->getContext();
            $submission = $smarty->getTemplateVars('submission');
            if (!$context || !is_object($submission) || !method_exists($submission, 'getId')
                || (int) $submission->getData('contextId') !== (int) $context->getId()
                || $this->pubreadyCommentsClient((int) $context->getId()) === null) {
                return Hook::CONTINUE;
            }
            $controller = $this->pubreadyCommentsController($request, $submission);
            if (!$controller->mayAccess()) {
                return Hook::CONTINUE;
            }

            $count = $controller->openCount((int) $submission->getId(), self::COMMENTS_COUNT_TIMEOUT);
            $label = $count === null
                ? __('plugins.generic.xmlEditor.comments.tab')
                : __('plugins.generic.xmlEditor.comments.tabWithCount', ['count' => $count]);
            $output .= PubreadyCommentsEntry::tab(
                $label,
                __('plugins.generic.xmlEditor.comments.tabText'),
                __('plugins.generic.xmlEditor.comments.open'),
                PubreadyCommentsPage::url($request, null, (int) $submission->getId())
            );
        } catch (\Throwable $e) {
            error_log('XML Editor pubReady comments entry error: ' . get_class($e));
        }
        return Hook::CONTINUE;
    }

    /** A client for the journal's pubReady settings; null when they are incomplete (feature off). */
    public function pubreadyCommentsClient(int $contextId): ?PubreadyCommentsClient
    {
        $baseUrl = (string) $this->getSetting($contextId, PubreadySettings::BASE_URL);
        $journalId = (string) $this->getSetting($contextId, PubreadySettings::JOURNAL_ID);
        $secret = (string) $this->getSetting($contextId, PubreadySettings::SECRET);
        if (!PubreadySettings::isConfigured($baseUrl, $journalId, $secret)) {
            return null;
        }
        return new PubreadyCommentsClient((string) PubreadySettings::normaliseBaseUrl($baseUrl), $journalId, $secret, new GuzzlePubreadyTransport());
    }

    /** The comments flow for the current user on $submission; the role is looked up once, on first use. */
    public function pubreadyCommentsController($request, $submission): PubreadyCommentsController
    {
        $user = $request->getUser();
        $contextId = (int) $submission->getData('contextId');
        $role = false;
        $roleOf = function () use (&$role, $user, $submission, $contextId): ?string {
            if ($role === false) {
                $role = $user ? PubreadyCommentsAccess::roleFor(
                    DB::table('stage_assignments as sa')
                        ->join('user_groups as ug', 'ug.user_group_id', '=', 'sa.user_group_id')
                        ->where('sa.submission_id', '=', (int) $submission->getId())
                        ->where('sa.user_id', '=', (int) $user->getId())
                        ->pluck('ug.role_id')
                        ->all(),
                    $user->hasRole([Role::ROLE_ID_MANAGER], $contextId) ? [Role::ROLE_ID_MANAGER] : [],
                    $user->hasRole([Role::ROLE_ID_SITE_ADMIN], Application::CONTEXT_SITE)
                ) : null;
            }
            return $role;
        };
        $userName = $user ? (string) $user->getFullName() : '';
        return new PubreadyCommentsController(
            $this->pubreadyCommentsClient($contextId),
            $roleOf,
            $user ? (int) $user->getId() : 0,
            $userName,
            null,
            // The controller calls this only for an author's action that pubReady answered notifyEditors=true.
            function (string $activity) use ($submission, $userName): void {
                (new CommentMailer())->notifyEditorsAuthorAction($submission, $userName, $activity);
            }
        );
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
