<?php

/**
 * @file plugins/generic/xmlEditor/XmlEditorPlugin.inc.php
 *
 * Copyright (c) 2003-2019 Simon Fraser University
 * Copyright (c) 2003-2019 John Willinsky
 * Distributed under the GNU GPL v2. For full terms see the file docs/COPYING.
 *
 * @class XmlEditorPlugin
 * @ingroup plugins_generic_xmleditor
 *
 * @brief XML Editor plugin - Lightweight XML editor with media support
 *
 */

use APP\plugins\generic\xmlEditor\comments\CommentNoticeController;
use APP\plugins\generic\xmlEditor\comments\mailables\CommentsAuthorActionMail;
use APP\plugins\generic\xmlEditor\comments\mailables\CommentsSharedMail;

import('lib.pkp.classes.plugins.GenericPlugin');

if (!defined('DAR_MANIFEST_FILE')) {
	define('DAR_MANIFEST_FILE', 'manifest.xml');
}
if (!defined('DAR_MANUSCRIPT_FILE')) {
	define('DAR_MANUSCRIPT_FILE', 'manuscript.xml');
}

/**
 * Class XmlEditorPlugin
 */
class XmlEditorPlugin extends GenericPlugin {
	/**
	 * @copydoc Plugin::getDisplayName()
	 */
	function getDisplayName() {
		return __('plugins.generic.xmlEditor.displayName');
	}

	/**
	 * @copydoc Plugin::getDescription()
	 */
	function getDescription() {
		return __('plugins.generic.xmlEditor.description');
	}

	/**
	 * @copydoc Plugin::register()
	 */
	function register($category, $path, $mainContextId = null) {
		if (parent::register($category, $path, $mainContextId)) {
			if ($this->getEnabled()) {
				// Register callbacks to add editor action to file grids
				HookRegistry::register('editorsubmissiondetailsfilesgridhandler::initfeatures', [$this, 'addActionsToFileGrid']);
				HookRegistry::register('editorreviewfilesgridhandler::initfeatures', [$this, 'addActionsToFileGrid']);
				HookRegistry::register('copyeditfilesgridhandler::initfeatures', [$this, 'addActionsToFileGrid']);
				HookRegistry::register('productionreadyfilesgridhandler::initfeatures', [$this, 'addActionsToFileGrid']);
				HookRegistry::register('LoadHandler', array($this, 'callbackLoadHandler'));
				HookRegistry::register('TemplateManager::fetch', array($this, 'templateFetchCallback'));

				// pubReady author comments (OJS 3.6 classes; see comments/AuthorComments.php)
				\APP\plugins\generic\xmlEditor\comments\AuthorComments::register($this);

				$this->_registerTemplateResource();
				$this->registerCommentMails();
			}
			return true;
		}
		return false;
	}

	/**
	 * Comment e-mails (OJS 3.4+ Mailables; built for OJS main): the two
	 * mailables and the comment-notice API route. Without PKP\plugins\Hook
	 * (older OJS) there are no Mailables or plugin API routes: do nothing.
	 */
	private function registerCommentMails() {
		if (!class_exists('\PKP\plugins\Hook') || !class_exists('\PKP\mail\Mailable')) {
			return;
		}
		\PKP\plugins\Hook::add('Mailer::Mailables', [$this, 'addCommentMailables']);
		\PKP\plugins\Hook::add('APIHandler::endpoints::plugin', [$this, 'addCommentApiRoutes']);
	}

	/**
	 * @param $hookName string
	 * @param $args array [Collection of mailable class names, Context]
	 * @return bool
	 */
	public function addCommentMailables($hookName, $args) {
		$args[0]->push(CommentsSharedMail::class);
		$args[0]->push(CommentsAuthorActionMail::class);
		return false;
	}

	/**
	 * @param $hookName string
	 * @param $apiRouter \PKP\core\APIRouter
	 * @return bool
	 */
	public function addCommentApiRoutes($hookName, $apiRouter) {
		$apiRouter->registerPluginApiControllers([new CommentNoticeController()]);
		return false;
	}

	/**
	 * Default comment e-mail templates; OJS installs them on plugin install
	 * and CommentMailer installs them on first use on an older install.
	 * @copydoc Plugin::getInstallEmailTemplatesFile()
	 */
	function getInstallEmailTemplatesFile() {
		if (!class_exists('\PKP\mail\Mailable')) {
			return parent::getInstallEmailTemplatesFile();
		}
		return $this->getPluginPath() . '/emailTemplates.xml';
	}

	/**
	 * Get XML editor URL
	 * @param $request PKPRequest
	 * @return string
	 */
	function getEditorUrl($request) {
		return $this->getPluginUrl($request) . '/editor';
	}

	/**
	 * Get plugin URL
	 * @param $request PKPRequest
	 * @return string
	 */
	function getPluginUrl($request) {
		return $request->getBaseUrl() . '/' . $this->getPluginPath();
	}

	/**
	 * @param $hookName string The name of the invoked hook
	 * @param $args
	 * @return bool
	 * @see PKPPageRouter::route()
	 */
	public function callbackLoadHandler($hookName, $args) {
		$page = $args[0];
		$op = $args[1];

		switch ("$page/$op") {
			case 'xmlEditor/editor':
			case 'xmlEditor/json':
			case 'xmlEditor/media':
			case 'xmlEditor/convertWordToXml':
			case 'xmlEditor/convertJatsToJats':
			case 'xmlEditor/metadataForm':
			case 'xmlEditor/convertJatsToJatsWithMetadata':
			case 'xmlEditor/diagnostic':
				define('HANDLER_CLASS', 'XmlEditorHandler');
				define('XMLEDITOR_PLUGIN_NAME', $this->getName());
				$args[2] = $this->getPluginPath() . DIRECTORY_SEPARATOR . 'controllers' . DIRECTORY_SEPARATOR . 'XmlEditorHandler.inc.php';
				break;
		}

		return false;
	}

	/**
	 * Add actions to file grid
	 * @param $hookName string The name of the invoked hook
	 * @param $params array Hook parameters
	 * @return bool
	 */
	public function addActionsToFileGrid($hookName, $params) {
		// This hook is called when grid features are initialized
		// The actual action adding is handled by templateFetchCallback
		return false;
	}

	/**
	 * Adds additional links to submission files grid row
	 * @param $hookName string The name of the invoked hook
	 * @param $params array Hook parameters
	 */
	public function templateFetchCallback($hookName, $params) {
		$request = $this->getRequest();
		$router = $request->getRouter();
		$dispatcher = $router->getDispatcher();

		$templateMgr = $params[0];
		$resourceName = $params[1];

		if ($resourceName == 'controllers/grid/gridRow.tpl') {
			$row = $templateMgr->getTemplateVars('row');
			$data = $row->getData();

			if (is_array($data) && (isset($data['submissionFile']))) {
				$submissionFile = $data['submissionFile'];
				$fileExtension = strtolower($submissionFile->getData('mimetype'));

				// Get stage ID
				$stageId = (int)$request->getUserVar('stageId');

				// Add edit action for XML files
				if (strtolower($fileExtension) == 'text/xml') {
					import('lib.pkp.classes.linkAction.request.OpenWindowAction');
					$this->_editWithXmlEditorAction($row, $dispatcher, $request, $submissionFile, $stageId);

					// Add JATS conversion action for XML files
					import('lib.pkp.classes.linkAction.request.PostAndRedirectAction');
					$this->_convertJatsToJatsAction($row, $dispatcher, $request, $submissionFile, $stageId);
				}

				// Add conversion action for DOCX files
				if ($fileExtension == 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
					import('lib.pkp.classes.linkAction.request.PostAndRedirectAction');
					$this->_convertWordToXmlAction($row, $dispatcher, $request, $submissionFile, $stageId);
				}
			}
		}
	}

	/**
	 * Adds edit with XML Editor action to files grid
	 * @param $row SubmissionFilesGridRow
	 * @param Dispatcher $dispatcher
	 * @param PKPRequest $request
	 * @param $submissionFile SubmissionFile
	 * @param int $stageId
	 */
	private function _editWithXmlEditorAction($row, Dispatcher $dispatcher, PKPRequest $request, $submissionFile, int $stageId): void {
		$row->addAction(new LinkAction(
			'xmleditor_editor',
			new OpenWindowAction(
				$dispatcher->url($request, ROUTE_PAGE, null, 'xmlEditor', 'editor', null,
					array(
						'submissionId' => $submissionFile->getData('submissionId'),
						'submissionFileId' => $submissionFile->getData('id'),
						'stageId' => $stageId
					)
				)
			),
			__('plugins.generic.xmlEditor.links.editWithXmlEditor'),
			null
		));
	}

	/**
	 * Adds convert Word to XML action to files grid
	 * @param $row SubmissionFilesGridRow
	 * @param Dispatcher $dispatcher
	 * @param PKPRequest $request
	 * @param $submissionFile SubmissionFile
	 * @param int $stageId
	 */
	private function _convertWordToXmlAction($row, Dispatcher $dispatcher, PKPRequest $request, $submissionFile, int $stageId): void {
		$submissionId = $submissionFile->getData('submissionId');

		$conversionUrl = $dispatcher->url($request, ROUTE_PAGE, null, 'xmlEditor', 'convertWordToXml', null,
			array(
				'submissionId' => $submissionId,
				'submissionFileId' => $submissionFile->getData('id'),
				'stageId' => $stageId
			)
		);

		$redirectUrl = $dispatcher->url($request, ROUTE_PAGE, null, 'workflow', 'access', $submissionId);

		$row->addAction(new LinkAction(
			'xmleditor_convert',
			new PostAndRedirectAction($conversionUrl, $redirectUrl),
			__('plugins.generic.xmlEditor.links.convertWordToXml'),
			null
		));
	}

	/**
	 * Adds convert JATS to JATS action to XML files grid
	 * @param $row SubmissionFilesGridRow
	 * @param Dispatcher $dispatcher
	 * @param PKPRequest $request
	 * @param $submissionFile SubmissionFile
	 * @param int $stageId
	 */
	private function _convertJatsToJatsAction($row, Dispatcher $dispatcher, PKPRequest $request, $submissionFile, int $stageId): void {
		$submissionId = $submissionFile->getData('submissionId');

		// Show metadata form modal first
		$actionArgs = array(
			'submissionId' => $submissionId,
			'submissionFileId' => $submissionFile->getData('id'),
			'stageId' => $stageId
		);

		import('lib.pkp.classes.linkAction.request.AjaxModal');
		$row->addAction(new LinkAction(
			'xmleditor_jats_convert',
			new AjaxModal(
				$dispatcher->url($request, ROUTE_PAGE, null, 'xmlEditor', 'metadataForm', null, $actionArgs),
				__('plugins.generic.xmlEditor.links.convertJatsToJats'),
				'modal_convert_jats'
			),
			__('plugins.generic.xmlEditor.links.convertJatsToJats'),
			null
		));
	}

	/**
	 * @copydoc Plugin::getActions()
	 */
	public function getActions($request, $verb) {
		$router = $request->getRouter();
		import('lib.pkp.classes.linkAction.request.AjaxModal');
		return array_merge(
			\APP\plugins\generic\xmlEditor\comments\AuthorComments::actions($this, $request),
			$this->getEnabled()?array(
				new LinkAction(
					'settings',
					new AjaxModal(
						$router->url($request, null, null, 'manage', null, array('verb' => 'settings', 'plugin' => $this->getName(), 'category' => 'generic')),
						$this->getDisplayName()
					),
					__('manager.plugins.settings'),
					null
				),
			):array(),
			parent::getActions($request, $verb)
		);
	}

	/**
	 * @copydoc Plugin::manage()
	 */
	public function manage($args, $request) {
		$commentsSettings = \APP\plugins\generic\xmlEditor\comments\AuthorComments::manage($this, $request);
		if ($commentsSettings !== null) {
			return $commentsSettings;
		}
		switch ($request->getUserVar('verb')) {
			case 'settings':
				$context = $request->getContext();

				AppLocale::requireComponents(LOCALE_COMPONENT_APP_COMMON,  LOCALE_COMPONENT_PKP_MANAGER);
				$templateMgr = TemplateManager::getManager($request);
				$templateMgr->registerPlugin('function', 'plugin_url', array($this, 'smartyPluginUrl'));

				$this->import('XmlEditorSettingsForm');
				$form = new XmlEditorSettingsForm($this, $context->getId());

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
