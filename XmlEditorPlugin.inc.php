<?php

import('lib.pkp.classes.plugins.GenericPlugin');

class XmlEditorPlugin extends GenericPlugin
{
    private $metadataService;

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
				HookRegistry::register('LoadHandler', [$this, 'callbackLoadHandler']);
				HookRegistry::register('Mail::send', [$this, 'addSigningNotice']);
				HookRegistry::register('libraryfiledao::getAdditionalFieldNames', [$this, 'addLibraryFileFields']);
				HookRegistry::register('Template::Workflow', [$this, 'showAgreementStatus']);
				HookRegistry::register('Template::Workflow', [$this, 'showPubreadyComments']);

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
		import('plugins.generic.xmlEditor.classes.JournalMetadataService');
		$metadataService = new JournalMetadataService($this);
		return $metadataService->syncMetadata($contextId);
	}

	public function getMetadataService(): JournalMetadataService
	{
		if ($this->metadataService === null) {
			import('plugins.generic.xmlEditor.classes.JournalMetadataService');
			$this->metadataService = new JournalMetadataService($this);
		}
		return $this->metadataService;
	}

	/**
	 * @copydoc Plugin::getInstallEmailTemplatesFile()
	 * Author-comment e-mails (classes/CommentMailer.inc.php).
	 */
	public function getInstallEmailTemplatesFile()
	{
		return $this->getPluginPath() . '/emailTemplates.xml';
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

		error_log("XmlEditor Plugin LoadHandler: page=$page, op=$op");

		switch ("$page/$op") {
			case 'xmlEditor/diagnostic':
			case 'xmlEditor/createGalley':
			// Issue galley endpoints
			case 'xmlEditor/createIssueGalley':
			case 'xmlEditor/getIssueGalley':
			case 'xmlEditor/deleteIssueGalley':
			case 'xmlEditor/listIssueGalleys':
				error_log("XmlEditor Plugin: Matched route $page/$op, loading handler");
				define('HANDLER_CLASS', 'XmlEditorHandler');
				define('XMLEDITOR_PLUGIN_NAME', $this->getName());
				$args[2] = $this->getPluginPath() . DIRECTORY_SEPARATOR . 'controllers' . DIRECTORY_SEPARATOR . 'XmlEditorHandler.inc.php';
				break;
			// pubReady comments shared with the author (server-side proxy)
			case 'xmlEditor/comments':
			case 'xmlEditor/commentAction':
				define('HANDLER_CLASS', 'PubreadyCommentsHandler');
				define('XMLEDITOR_PLUGIN_NAME', $this->getName());
				$args[2] = $this->getPluginPath() . DIRECTORY_SEPARATOR . 'controllers' . DIRECTORY_SEPARATOR . 'PubreadyCommentsHandler.inc.php';
				break;
		}

		return false;
	}

	/**
	 * Mail::send: add one line to the submission acknowledgement e-mail when
	 * the journal has switched the signing notice on. Never stops the mail.
	 */
	public function addSigningNotice(string $hookName, array $args): bool
	{
		$mail = $args[0] ?? null;
		if (!($mail instanceof MailTemplate)) {
			return false;
		}

		import('plugins.generic.xmlEditor.classes.SigningNotice');
		if (!SigningNotice::appliesTo($mail->emailKey)) {
			return false;
		}

		$context = $mail->context ?: Application::get()->getRequest()->getContext();
		if (!$context || !$this->getSetting((int) $context->getId(), 'signingNoticeEnabled')) {
			return false;
		}

		$mail->setBody(SigningNotice::appendTo(
			(string) $mail->getBody(),
			__('plugins.generic.xmlEditor.signing.authorNotice')
		));
		return false;
	}

	/**
	 * libraryfiledao::getAdditionalFieldNames: persist the signing date of a
	 * filed agreement in library_file_settings.
	 */
	public function addLibraryFileFields(string $hookName, array $args): bool
	{
		$fields =& $args[1];
		if (is_array($fields) && !in_array('xmlEditorContractSignedAt', $fields, true)) {
			$fields[] = 'xmlEditorContractSignedAt';
		}
		return false;
	}

	/**
	 * Template::Workflow: a read-only line when a signed agreement filed
	 * through the contracts API sits in the submission library.
	 */
	public function showAgreementStatus(string $hookName, array $args): bool
	{
		$output =& $args[2];
		try {
			$request = Application::get()->getRequest();
			if ($request->getRequestedPage() !== 'workflow') {
				return false;
			}
			$context = $request->getContext();
			import('plugins.generic.xmlEditor.classes.AgreementStatus');
			$submissionId = AgreementStatus::submissionIdFromArgs($request->getRequestedArgs());
			if (!$context || $submissionId === null) {
				return false;
			}

			import('lib.pkp.classes.context.LibraryFile');
			import('plugins.generic.xmlEditor.classes.ContractFilingRequest');
			$libraryFileDao = DAORegistry::getDAO('LibraryFileDAO'); /* @var $libraryFileDao LibraryFileDAO */
			$files = $libraryFileDao->getBySubmissionId($submissionId, LIBRARY_FILE_TYPE_CONTRACT, (int) $context->getId());

			$filed = null;
			while ($file = $files->next()) {
				if (ContractFilingRequest::sha256FromServerFileName($file->getServerFileName(), $submissionId) !== null) {
					$filed = $file;
				}
			}
			if (!$filed) {
				return false;
			}

			$date = ContractFilingRequest::displayDate($filed->getData('xmlEditorContractSignedAt'));
			$output .= AgreementStatus::html(
				$date,
				__('plugins.generic.xmlEditor.agreement.signedOn'),
				__('plugins.generic.xmlEditor.agreement.signed')
			);
		} catch (\Throwable $e) {
			error_log('XML Editor agreement status error: ' . $e->getMessage());
		}
		return false;
	}

	/**
	 * Template::Workflow: a "pubReady comments (N open)" tab on the author
	 * dashboard and the workflow page, linking to the comments page.
	 *
	 * Shown only when the feature is configured and the user may see the
	 * comments. The count call has a short timeout; when it fails the tab
	 * says comments are unavailable. Never breaks the OJS page.
	 */
	public function showPubreadyComments(string $hookName, array $args): bool
	{
		$output =& $args[2];
		try {
			$request = Application::get()->getRequest();
			if (!in_array($request->getRequestedPage(), ['authorDashboard', 'workflow'], true)) {
				return false;
			}
			$context = $request->getContext();
			import('plugins.generic.xmlEditor.classes.AgreementStatus');
			$submissionId = AgreementStatus::submissionIdFromArgs($request->getRequestedArgs());
			if (!$context || $submissionId === null) {
				return false;
			}

			import('plugins.generic.xmlEditor.classes.PubreadyCommentsService');
			import('plugins.generic.xmlEditor.classes.PubreadyCommentsView');
			$service = new PubreadyCommentsService($this);
			$config = $service->config((int) $context->getId());
			if ($config === null) {
				return false;
			}
			$access = $service->authorise($request, $submissionId);
			if ($access['status'] !== 200) {
				return false;
			}

			$result = $service->client($config)->listComments(
				$submissionId,
				$access['actor'],
				PubreadyCommentsService::ENTRY_TIMEOUT_SECONDS
			);
			$openCount = $result['ok'] ? PubreadyCommentsView::openCount($result['data']) : null;

			$output .= PubreadyCommentsView::entryHtml(
				$request->url(null, 'xmlEditor', 'comments', [$submissionId]),
				__('plugins.generic.xmlEditor.comments.entryWithCount'),
				__('plugins.generic.xmlEditor.comments.entry'),
				__('plugins.generic.xmlEditor.comments.open'),
				__('plugins.generic.xmlEditor.comments.unavailable'),
				$openCount
			);
		} catch (\Throwable $e) {
			error_log('XML Editor pubReady comments entry error: ' . get_class($e));
		}
		return false;
	}

	public function getActions($request, $actionArgs): array
	{
		$router = $request->getRouter();
		import('lib.pkp.classes.linkAction.request.AjaxModal');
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

				import('plugins.generic.xmlEditor.classes.SettingsForm');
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
