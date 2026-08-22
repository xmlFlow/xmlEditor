<?php

import('lib.pkp.classes.plugins.GenericPlugin');

class PubReadyPlugin extends GenericPlugin
{
    private $metadataService;

	public function getDisplayName(): string
	{
		return __('plugins.generic.pubReady.displayName');
	}

	public function getDescription(): string
	{
		return __('plugins.generic.pubReady.description');
	}

	/**
	 * @copydoc Plugin::getInstallMigration()
	 */
	public function getInstallMigration()
	{
		$this->import('classes.PubReadySchemaMigration');
		return new PubReadySchemaMigration();
	}

	public function register($category, $path, $mainContextId = null): bool
	{
		if (parent::register($category, $path, $mainContextId)) {
			if ($this->getEnabled()) {
				HookRegistry::register('LoadHandler', [$this, 'callbackLoadHandler']);
				HookRegistry::register('TemplateManager::fetch', [$this, 'templateFetchCallback']);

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
		import('plugins.generic.pubReady.classes.JournalMetadataService');
		$metadataService = new JournalMetadataService($this);
		return $metadataService->syncMetadata($contextId);
	}

	public function getMetadataService(): JournalMetadataService
	{
		if ($this->metadataService === null) {
			import('plugins.generic.pubReady.classes.JournalMetadataService');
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
		$symlinkPath = BASE_SYS_DIR . '/api/v1/pubReady';
		$targetPath = $this->getPluginPath() . '/api/v1/pubReady';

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
		$symlinkPath = BASE_SYS_DIR . '/api/v1/pubReady';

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
		return $request->getBaseUrl() . '/' . $contextPath . '/api/v1/pubReady';
	}

	public function callbackLoadHandler(string $hookName, array $args): bool
	{
		$page = $args[0];
		$op = $args[1];

		error_log("PubReady Plugin LoadHandler: page=$page, op=$op");

		switch ("$page/$op") {
			case 'pubReady/convertWordToXml':
			case 'pubReady/diagnostic':
			case 'pubReady/createGalley':
			// Issue galley endpoints
			case 'pubReady/createIssueGalley':
			case 'pubReady/getIssueGalley':
			case 'pubReady/deleteIssueGalley':
			case 'pubReady/listIssueGalleys':
				error_log("PubReady Plugin: Matched route $page/$op, loading handler");
				define('HANDLER_CLASS', 'PubReadyHandler');
				define('PUBREADY_PLUGIN_NAME', $this->getName());
				$args[2] = $this->getPluginPath() . DIRECTORY_SEPARATOR . 'controllers' . DIRECTORY_SEPARATOR . 'PubReadyHandler.inc.php';
				break;
		}

		return false;
	}

	public function templateFetchCallback(string $hookName, array $params): void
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
					import('lib.pkp.classes.linkAction.request.PostAndRedirectAction');
					$this->addConvertWordToXmlAction($row, $dispatcher, $request, $submissionFile, $stageId);
				}
			}
		}
	}

	private function addConvertWordToXmlAction(
		$row,
		Dispatcher $dispatcher,
		PKPRequest $request,
		$submissionFile,
		int $stageId
	): void {
		$submissionId = $submissionFile->getData('submissionId');

		$conversionUrl = $dispatcher->url($request, ROUTE_PAGE, null, 'pubReady', 'convertWordToXml', null, [
			'submissionId' => $submissionId,
			'submissionFileId' => $submissionFile->getData('id'),
			'stageId' => $stageId
		]);

		$redirectUrl = $dispatcher->url($request, ROUTE_PAGE, null, 'workflow', 'access', $submissionId);

		$row->addAction(new LinkAction(
			'pubready_convert',
			new PostAndRedirectAction($conversionUrl, $redirectUrl),
			__('plugins.generic.pubReady.links.convertWordToXml'),
			null
		));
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

				import('plugins.generic.pubReady.classes.SettingsForm');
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
