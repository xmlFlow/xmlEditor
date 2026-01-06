<?php

/**
 * @file plugins/generic/xmlEditor/XmlEditorHandler.inc.php
 *
 * Copyright (c) 2014-2019 Simon Fraser University
 * Copyright (c) 2003-2019 John Willinsky
 * Distributed under the GNU GPL v2. For full terms see the file docs/COPYING.
 *
 * @class XmlEditorHandler
 * @ingroup plugins_generic_xmleditor
 *
 * @brief Handle requests for XML Editor plugin
 */

import('classes.handler.Handler');
import('classes.notification.NotificationManager');
require_once __DIR__ . "/../lib/docxToJats/vendor/autoload.php";
require_once __DIR__ . "/../lib/jatsConverter/vendor/autoload.php";
use docx2jats\DOCXArchive;
use docx2jats\jats\Document;
use Withanage\JatsConverter\Factory\JatsConverterFactory;

class XmlEditorHandler extends Handler {
	/** @var Submission * */
	public $submission;
	/** @var Publication * */
	public $publication;
	/** @var XmlEditorPlugin The XML Editor plugin */
	protected $_plugin;

	/**
	 * Constructor
	 */
	function __construct() {
		parent::__construct();

		$this->_plugin = PluginRegistry::getPlugin('generic', XMLEDITOR_PLUGIN_NAME);
		$this->addRoleAssignment(
			array(ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_REVIEWER, ROLE_ID_AUTHOR),
			array('editor', 'json', 'media', 'convertWordToXml', 'convertJatsToJats', 'metadataForm', 'convertJatsToJatsWithMetadata', 'diagnostic')
		);
	}

	/**
	 * @copydoc PKPHandler::initialize()
	 */
	function initialize($request) {
		parent::initialize($request);

		// Skip submission loading for diagnostic page
		if ($request->getUserVar('op') !== 'diagnostic') {
			$this->submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
			$this->publication = $this->submission->getLatestPublication();
		}

		$this->setupTemplate($request);
	}

	/**
	 * @copydoc PKPHandler::authorize()
	 */
	function authorize($request, &$args, $roleAssignments) {
		// Skip authorization for diagnostic page
		if ($request->getUserVar('op') === 'diagnostic') {
			return parent::authorize($request, $args, $roleAssignments);
		}

		import('lib.pkp.classes.security.authorization.WorkflowStageAccessPolicy');
		$this->addPolicy(new WorkflowStageAccessPolicy($request, $args, $roleAssignments, 'submissionId', (int)$request->getUserVar('stageId')));
		return parent::authorize($request, $args, $roleAssignments);
	}

	/**
	 * Get the plugin.
	 * @return XmlEditorPlugin
	 */
	function getPlugin() {
		return $this->_plugin;
	}

	/**
	 * Display XML editor
	 *
	 * @param $args array
	 * @param $request PKPRequest
	 * @return string
	 */
	public function editor($args, $request) {
		$stageId = (int)$request->getUserVar('stageId');
		$submissionFileId = (int)$request->getUserVar('submissionFileId');
		$submissionId = (int)$request->getUserVar('submissionId');

		if (!$submissionId || !$stageId || !$submissionFileId) {
			fatalError('Invalid request');
		}

		$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
		$editorTemplateFile = method_exists($this->_plugin, 'getTemplateResource')
			? $this->_plugin->getTemplateResource('editor.tpl')
			: ($this->_plugin->getTemplateResourceName() . ':templates/editor.tpl');

		$router = $request->getRouter();
		$documentUrl = $router->url($request, null, 'xmlEditor', 'json', null,
			array(
				'submissionId' => $submissionId,
				'submissionFileId' => $submissionFileId,
				'stageId' => $stageId
			)
		);

		AppLocale::requireComponents(LOCALE_COMPONENT_APP_COMMON, LOCALE_COMPONENT_PKP_MANAGER);
		$templateMgr = TemplateManager::getManager($request);
		$publication = $submission->getCurrentPublication();
		$title = $publication->getLocalizedData('title') ?? __('plugins.generic.xmlEditor.name');

		$templateMgr->assign(array(
			'documentUrl' => $documentUrl,
			'editorUrl' => $this->_plugin->getEditorUrl($request),
			'pluginUrl' => $this->_plugin->getPluginUrl($request),
			'title' => $title,
			'submissionId' => $submissionId,
			'submissionFileId' => $submissionFileId,
			'stageId' => $stageId
		));

		return $templateMgr->fetch($editorTemplateFile);
	}

	/**
	 * Fetch/save JSON document
	 *
	 * @param $args array
	 * @param $request PKPRequest
	 * @return JSONMessage
	 */
	public function json($args, $request) {
		import('plugins.generic.xmlEditor.classes.DAR');
		$dar = new DAR();

		$submissionFileId = (int)$request->getUserVar('submissionFileId');
		$submissionFile = Services::get('submissionFile')->get($submissionFileId);
		$context = $request->getContext();
		$submissionId = (int)$request->getUserVar('submissionId');

		if (!$submissionFile) {
			fatalError('Invalid request');
		}

		if (empty($submissionFile)) {
			echo __('plugins.generic.xmlEditor.archive.noArticle');
			exit;
		}

		$formLocales = PKPLocale::getSupportedFormLocales();

		// DELETE: Remove media file
		if ($_SERVER["REQUEST_METHOD"] === "DELETE") {
			$postData = file_get_contents('php://input');
			$media = (array)json_decode($postData);

			if (!empty($media)) {
				$dependentFilesIterator = Services::get('submissionFile')->getMany([
					'assocTypes' => [ASSOC_TYPE_SUBMISSION_FILE],
					'assocIds' => [$submissionFileId],
					'submissionIds' => [$submissionId],
					'fileStages' => [SUBMISSION_FILE_DEPENDENT],
					'includeDependentFiles' => true,
				]);

				foreach ($dependentFilesIterator as $dependentFile) {
					$fileName = $dependentFile->getLocalizedData('name');
					if ($fileName == $media['fileName']) {
						Services::get('submissionFile')->delete($dependentFile);
					}
				}
			}
		}

		// GET: Load document for editing
		if ($_SERVER["REQUEST_METHOD"] === "GET") {
			$mediaBlob = $dar->construct($dar, $request, $submissionFile);
			header('Content-Type: application/json');
			return json_encode($mediaBlob, JSON_UNESCAPED_SLASHES);
		}

		// PUT: Save document or upload media
		elseif ($_SERVER["REQUEST_METHOD"] === "PUT") {
			$postData = file_get_contents('php://input');

			if (!empty($postData)) {
				$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
				$postDataJson = json_decode($postData);
				$resources = (isset($postDataJson->archive) && isset($postDataJson->archive->resources))
					? (array)$postDataJson->archive->resources
					: [];
				$media = isset($postDataJson->media) ? (array)$postDataJson->media : [];

				// Upload media file
				if (!empty($media) && array_key_exists("data", $media)) {
					import('lib.pkp.classes.file.FileManager');
					$fileManager = new FileManager();
					$extension = $fileManager->parseFileExtension($media["fileName"]);

					$genreId = $this->_getGenreId($request, $extension);
					if (!$genreId) {
						return new JSONMessage(false);
					}

					$mediaBlob = base64_decode(preg_replace('#^data:\w+/\w+;base64,#i', '', $media["data"]));
					$tempMediaFile = tempnam(sys_get_temp_dir(), 'xmleditor');
					file_put_contents($tempMediaFile, $mediaBlob);

					$submissionDir = Services::get('submissionFile')->getSubmissionDir($context->getData('id'), $submission->getData('id'));
					$fileId = Services::get('file')->add($tempMediaFile, $submissionDir . '/' . uniqid() . '.' . $extension);
					unlink($tempMediaFile);

					$newSubmissionFile = DAORegistry::getDao('SubmissionFileDAO')->newDataObject();
					$newSubmissionFile->setData('fileId', $fileId);
					$mediaFileName = !empty($media["fileName"]) ? $media["fileName"] : 'media_' . date('YmdHis') . '.' . $extension;
					$newSubmissionFile->setData('name', array_fill_keys(array_keys($formLocales), $mediaFileName));
					$newSubmissionFile->setData('submissionId', $submission->getData('id'));
					$newSubmissionFile->setData('uploaderUserId', $request->getUser()->getId());
					$newSubmissionFile->setData('assocType', ASSOC_TYPE_SUBMISSION_FILE);
					$newSubmissionFile->setData('assocId', $submissionFile->getData('id'));
					$newSubmissionFile->setData('genreId', $this->_getGenreId($request, $extension));
					$newSubmissionFile->setData('fileStage', SUBMISSION_FILE_DEPENDENT);

					Services::get('submissionFile')->add($newSubmissionFile, $request);
				}
				// Save manuscript XML
				elseif (!empty($resources) && isset($resources[DAR_MANUSCRIPT_FILE]) && is_object($resources[DAR_MANUSCRIPT_FILE])) {
					$this->updateManuscriptFile($request, $resources, $submission, $submissionFile);
				} else {
					return new JSONMessage(false);
				}

				return new JSONMessage(true);
			}
		}

		// POST: Handle post requests (similar to PUT for media upload)
		elseif ($_SERVER["REQUEST_METHOD"] === "POST") {
			$postData = file_get_contents('php://input');

			if (!empty($postData)) {
				$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
				$postDataJson = json_decode($postData);
				// Check both archive.resources (new format) and resources (legacy format)
				$resources = (isset($postDataJson->archive) && isset($postDataJson->archive->resources))
					? (array)$postDataJson->archive->resources
					: ((isset($postDataJson->resources)) ? (array)$postDataJson->resources : []);
				$media = isset($postDataJson->media) ? (array)$postDataJson->media : [];

				// Upload media file
				if (!empty($media) && array_key_exists("data", $media)) {
					import('lib.pkp.classes.file.FileManager');
					$fileManager = new FileManager();
					$extension = $fileManager->parseFileExtension($media["fileName"]);

					$genreId = $this->_getGenreId($request, $extension);
					if (!$genreId) {
						return new JSONMessage(false);
					}

					$mediaBlob = base64_decode(preg_replace('#^data:\w+/\w+;base64,#i', '', $media["data"]));
					$tempMediaFile = tempnam(sys_get_temp_dir(), 'xmleditor');
					file_put_contents($tempMediaFile, $mediaBlob);

					$submissionDir = Services::get('submissionFile')->getSubmissionDir($context->getData('id'), $submission->getData('id'));
					$fileId = Services::get('file')->add($tempMediaFile, $submissionDir . '/' . uniqid() . '.' . $extension);
					unlink($tempMediaFile);

					$newSubmissionFile = DAORegistry::getDao('SubmissionFileDAO')->newDataObject();
					$newSubmissionFile->setData('fileId', $fileId);
					$mediaFileName = !empty($media["fileName"]) ? $media["fileName"] : 'media_' . date('YmdHis') . '.' . $extension;
					$newSubmissionFile->setData('name', array_fill_keys(array_keys($formLocales), $mediaFileName));
					$newSubmissionFile->setData('submissionId', $submission->getData('id'));
					$newSubmissionFile->setData('uploaderUserId', $request->getUser()->getId());
					$newSubmissionFile->setData('assocType', ASSOC_TYPE_SUBMISSION_FILE);
					$newSubmissionFile->setData('assocId', $submissionFile->getData('id'));
					$newSubmissionFile->setData('genreId', $this->_getGenreId($request, $extension));
					$newSubmissionFile->setData('fileStage', SUBMISSION_FILE_DEPENDENT);

					Services::get('submissionFile')->add($newSubmissionFile, $request);
				}
				// Save manuscript XML
				elseif (!empty($resources) && isset($resources[DAR_MANUSCRIPT_FILE]) && is_object($resources[DAR_MANUSCRIPT_FILE])) {
					$this->updateManuscriptFile($request, $resources, $submission, $submissionFile);
				} else {
					return new JSONMessage(false);
				}

				return new JSONMessage(true);
			}
		}

		else {
			return new JSONMessage(false);
		}
	}

	/**
	 * Update manuscript XML file
	 * @param $request
	 * @param $resources array
	 * @param $submission Article
	 * @param $submissionFile SubmissionFile
	 * @return SubmissionFile
	 */
	protected function updateManuscriptFile($request, $resources, $submission, $submissionFile) {
		$modifiedData = $resources[DAR_MANUSCRIPT_FILE]->data;
		$context = $request->getContext();

		// Data loss prevention: Compare sizes to detect if editor is stripping content
		$originalContent = Services::get('file')->fs->read($submissionFile->getData('path'));
		$originalSize = strlen($originalContent);
		$modifiedSize = strlen($modifiedData);

		// Check if there's significant data loss (more than 50% reduction)
		if ($modifiedSize > 0 && $originalSize > 0) {
			$sizeRatio = $modifiedSize / $originalSize;

			// If the modified content is less than 50% of the original, check for actual content
			if ($sizeRatio < 0.5) {
				// Parse both XMLs to check if body/back sections are missing
				$originalDom = new DOMDocument();
				$modifiedDom = new DOMDocument();

				$originalDom->loadXML($originalContent);
				$modifiedDom->loadXML($modifiedData);

				$originalXpath = new DOMXPath($originalDom);
				$modifiedXpath = new DOMXPath($modifiedDom);

				$originalHasBody = $originalXpath->query('/article/body')->length > 0;
				$modifiedHasBody = $modifiedXpath->query('/article/body')->length > 0;

				$originalHasBack = $originalXpath->query('/article/back')->length > 0;
				$modifiedHasBack = $modifiedXpath->query('/article/back')->length > 0;

				// If the original had body/back but the modified doesn't, reject the update
				if (($originalHasBody && !$modifiedHasBody) || ($originalHasBack && !$modifiedHasBack)) {
					error_log("XML Editor: Prevented data loss in submission {$submission->getData('id')}. " .
						"Original size: {$originalSize} bytes, Modified size: {$modifiedSize} bytes. " .
						"Original had body: " . ($originalHasBody ? 'yes' : 'no') . ", " .
						"Modified has body: " . ($modifiedHasBody ? 'yes' : 'no'));

					// Return the original file ID without making changes
					return $submissionFile->getData('fileId');
				}
			}
		}

		// Write the modified data directly to a temporary file
		$tmpfname = tempnam(sys_get_temp_dir(), 'xmleditor');
		file_put_contents($tmpfname, $modifiedData);

		import('lib.pkp.classes.file.FileManager');
		$fileManager = new FileManager();
		$extension = $fileManager->parseFileExtension($submissionFile->getData('path'));
		$submissionDir = Services::get('submissionFile')->getSubmissionDir($context->getData('id'), $submission->getData('id'));
		$fileId = Services::get('file')->add($tmpfname, $submissionDir . '/' . uniqid() . '.' . $extension);

		Services::get('submissionFile')->edit($submissionFile, ['fileId' => $fileId, 'uploaderUserId' => $request->getUser()->getId()], $request);

		unlink($tmpfname);

		return $fileId;
	}

	/**
	 * Display images attached to XML document
	 *
	 * @param $args array
	 * @param $request PKPRequest
	 * @return void
	 */
	public function media($args, $request) {
		$submissionFileId = (int)$request->getUserVar('assocId');
		$submissionFile = Services::get('submissionFile')->get($submissionFileId);

		if (!$submissionFile) {
			fatalError('Invalid request');
		}

		// Make sure submission file is an XML document
		if (!in_array($submissionFile->getData('mimetype'), array('text/xml', 'application/xml'))) {
			fatalError('Invalid request');
		}

		import('lib.pkp.classes.submission.SubmissionFile');
		$dependentFiles = Services::get('submissionFile')->getMany([
			'assocTypes' => [ASSOC_TYPE_SUBMISSION_FILE],
			'assocIds' => [$submissionFile->getData('id')],
			'submissionIds' => [$submissionFile->getData('submissionId')],
			'fileStages' => [SUBMISSION_FILE_DEPENDENT],
			'includeDependentFiles' => true,
		]);

		$mediaFile = null;
		foreach ($dependentFiles as $dependentFile) {
			if ($dependentFile->getData('fileId') == $request->getUserVar('fileId')) {
				$mediaFile = $dependentFile;
				break;
			}
		}

		if (!$mediaFile) {
			$request->getDispatcher()->handle404();
		}

		header('Content-Type:' . $mediaFile->getData('mimetype'));
		$mediaFileContent = Services::get('file')->fs->read($mediaFile->getData('path'));
		header('Content-Length: ' . strlen($mediaFileContent));
		return $mediaFileContent;
	}

	/**
	 * Get genre ID for media files
	 * @param $request PKPRequest
	 * @param $extension string
	 * @return mixed
	 */
	private function _getGenreId($request, $extension) {
		$genreId = null;
		$journal = $request->getJournal();
		$genreDao = DAORegistry::getDAO('GenreDAO');
		$genres = $genreDao->getByDependenceAndContextId(true, $journal->getId());

		while ($candidateGenre = $genres->next()) {
			if ($extension) {
				if ($candidateGenre->getKey() == 'IMAGE') {
					$genreId = $candidateGenre->getId();
					break;
				}
			} else {
				if ($candidateGenre->getKey() == 'MULTIMEDIA') {
					$genreId = $candidateGenre->getId();
					break;
				}
			}
		}
		return $genreId;
	}

	/**
	 * Convert Word document to JATS XML
	 * @param $args array
	 * @param $request PKPRequest
	 * @return JSONMessage
	 */
	public function convertWordToXml($args, $request) {
		$submissionFileId = (int)$request->getUserVar('submissionFileId');
		$submissionId = (int)$request->getUserVar('submissionId');
		$stageId = (int)$request->getUserVar('stageId');

		$submissionFile = Services::get('submissionFile')->get($submissionFileId);

		if (!$submissionFile) {
			return new JSONMessage(false, __('plugins.generic.xmlEditor.conversion.error'));
		}

		$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
		$context = $request->getContext();

		// Verify file is a DOCX file
		$mimeType = $submissionFile->getData('mimetype');
		if ($mimeType !== 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
			return new JSONMessage(false, __('plugins.generic.xmlEditor.conversion.error'));
		}

		try {
			// Get file path
			import('lib.pkp.classes.file.PrivateFileManager');
			$fileManager = new PrivateFileManager();
			$filePath = $fileManager->getBasePath() . '/' . $submissionFile->getData('path');

			// Convert DOCX to JATS using docxToJats
			$docxArchive = new DOCXArchive($filePath);
			$jatsDocument = new Document($docxArchive);
			$jatsXML = $jatsDocument->saveXML();

			// Save converted XML to temporary file
			$tmpfname = tempnam(sys_get_temp_dir(), 'xmleditor');
			file_put_contents($tmpfname, $jatsXML);

			// Create new XML submission file
			$submissionDir = Services::get('submissionFile')->getSubmissionDir($context->getData('id'), $submissionId);
			$newFileId = Services::get('file')->add(
				$tmpfname,
				$submissionDir . DIRECTORY_SEPARATOR . uniqid() . '.xml'
			);

			// Create new file name (replace .docx with .xml)
			$newName = [];
			$existingNames = $submissionFile->getData('name');
			if (!empty($existingNames)) {
				foreach ($existingNames as $localeKey => $name) {
					$newName[$localeKey] = pathinfo($name, PATHINFO_FILENAME) . '.xml';
				}
			} else {
				// Fallback: create a default name if none exists
				$formLocales = PKPLocale::getSupportedFormLocales();
				$defaultName = 'manuscript_' . date('YmdHis') . '.xml';
				$newName = array_fill_keys(array_keys($formLocales), $defaultName);
			}

			// Create new submission file object
			$submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');
			$newSubmissionFile = $submissionFileDao->newDataObject();
			$newSubmissionFile->setAllData([
				'fileId' => $newFileId,
				'assocType' => $submissionFile->getData('assocType'),
				'assocId' => $submissionFile->getData('assocId'),
				'fileStage' => $submissionFile->getData('fileStage'),
				'mimetype' => 'application/xml',
				'locale' => $submissionFile->getData('locale'),
				'genreId' => $submissionFile->getData('genreId'),
				'name' => $newName,
				'submissionId' => $submissionId,
			]);

			$newSubmissionFile = Services::get('submissionFile')->add($newSubmissionFile, $request);
			unlink($tmpfname);

			// Extract and attach images from DOCX
			$mediaData = $docxArchive->getMediaFilesContent();
			if (!empty($mediaData)) {
				foreach ($mediaData as $originalName => $singleData) {
					$this->_attachImageFile($request, $submission, $submissionFileDao, $newSubmissionFile, $fileManager, $originalName, $singleData);
				}
			}

			return new JSONMessage(true, [
				'submissionId' => $submissionId,
				'fileId' => $newSubmissionFile->getData('fileId'),
				'fileStage' => $newSubmissionFile->getData('fileStage'),
			]);

		} catch (Exception $e) {
			error_log('XML Editor conversion error: ' . $e->getMessage());
			return new JSONMessage(false, __('plugins.generic.xmlEditor.conversion.error'));
		}
	}

	/**
	 * Copy dependent files from source submission file to target submission file
	 * @param $request PKPRequest
	 * @param $submission Submission
	 * @param $sourceSubmissionFile SubmissionFile The original file with dependent files
	 * @param $targetSubmissionFile SubmissionFile The new file to attach dependent files to
	 * @param $context Context
	 */
	private function _copyDependentFiles($request, $submission, $sourceSubmissionFile, $targetSubmissionFile, $context) {
		// Get all dependent files from the source submission file
		$dependentFilesIterator = Services::get('submissionFile')->getMany([
			'assocTypes' => [ASSOC_TYPE_SUBMISSION_FILE],
			'assocIds' => [$sourceSubmissionFile->getData('id')],
			'submissionIds' => [$submission->getData('id')],
			'fileStages' => [SUBMISSION_FILE_DEPENDENT],
			'includeDependentFiles' => true,
		]);

		$submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');
		$formLocales = PKPLocale::getSupportedFormLocales();

		foreach ($dependentFilesIterator as $dependentFile) {
			// Read the content of the dependent file
			$dependentFileContent = Services::get('file')->fs->read($dependentFile->getData('path'));

			// Create a temporary file for the dependent file content
			$tmpFile = tempnam(sys_get_temp_dir(), 'xmleditor_dep_');
			file_put_contents($tmpFile, $dependentFileContent);

			// Determine the file extension
			import('lib.pkp.classes.file.FileManager');
			$fileManager = new FileManager();
			$fileName = $dependentFile->getLocalizedData('name');
			$extension = $fileManager->parseFileExtension($fileName);

			// Add the file to the submission directory
			$submissionDir = Services::get('submissionFile')->getSubmissionDir($context->getData('id'), $submission->getData('id'));
			$newFileId = Services::get('file')->add(
				$tmpFile,
				$submissionDir . '/' . uniqid() . '.' . $extension
			);

			// Create new dependent file object
			$newDependentFile = $submissionFileDao->newDataObject();
			$newDependentFile->setAllData([
				'fileId' => $newFileId,
				'assocId' => $targetSubmissionFile->getId(),
				'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
				'fileStage' => SUBMISSION_FILE_DEPENDENT,
				'submissionId' => $submission->getId(),
				'genreId' => $dependentFile->getData('genreId'),
				'name' => array_fill_keys(array_keys($formLocales), $fileName),
				'mimetype' => $dependentFile->getData('mimetype')
			]);

			Services::get('submissionFile')->add($newDependentFile, $request);
			unlink($tmpFile);
		}
	}

	/**
	 * Attach image file extracted from DOCX as dependent file
	 * @param $request PKPRequest
	 * @param $submission Submission
	 * @param $submissionFileDao SubmissionFileDAO
	 * @param $newSubmissionFile SubmissionFile
	 * @param $fileManager PrivateFileManager
	 * @param $originalName string
	 * @param $singleData string
	 */
	private function _attachImageFile($request, $submission, $submissionFileDao, $newSubmissionFile, $fileManager, $originalName, $singleData) {
		$tmpfnameSuppl = tempnam(sys_get_temp_dir(), 'xmleditor');
		file_put_contents($tmpfnameSuppl, $singleData);
		$mimeType = mime_content_type($tmpfnameSuppl);

		// Determine genre for image files
		$genreDao = DAORegistry::getDAO('GenreDAO');
		$genres = $genreDao->getByDependenceAndContextId(true, $request->getContext()->getId());
		$supplGenreId = null;
		while ($genre = $genres->next()) {
			if (($mimeType == "image/png" || $mimeType == "image/jpeg") && $genre->getKey() == "IMAGE") {
				$supplGenreId = $genre->getId();
				break;
			}
		}

		if (!$supplGenreId) {
			unlink($tmpfnameSuppl);
			return;
		}

		$submissionDir = Services::get('submissionFile')->getSubmissionDir($submission->getData('contextId'), $submission->getId());
		$newFileId = Services::get('file')->add(
			$tmpfnameSuppl,
			$submissionDir . '/' . uniqid() . '.' . $fileManager->parseFileExtension($originalName)
		);

		// Create dependent file
		$imageName = !empty($originalName) ? basename($originalName) : 'image_' . date('YmdHis') . '.' . $fileManager->parseFileExtension($originalName);
		$newSupplementaryFile = $submissionFileDao->newDataObject();
		$newSupplementaryFile->setAllData([
			'fileId' => $newFileId,
			'assocId' => $newSubmissionFile->getId(),
			'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
			'fileStage' => SUBMISSION_FILE_DEPENDENT,
			'submissionId' => $submission->getId(),
			'genreId' => $supplGenreId,
			'name' => array_fill_keys(array_keys($newSubmissionFile->getData('name')), $imageName)
		]);

		Services::get('submissionFile')->add($newSupplementaryFile, $request);
		unlink($tmpfnameSuppl);
	}

	/**
	 * Convert JATS XML to JATS XML using jats-converter
	 * @param $args array
	 * @param $request PKPRequest
	 * @return JSONMessage
	 */
	public function convertJatsToJats($args, $request) {
		$submissionFileId = (int)$request->getUserVar('submissionFileId');
		$submissionId = (int)$request->getUserVar('submissionId');
		$stageId = (int)$request->getUserVar('stageId');

		$submissionFile = Services::get('submissionFile')->get($submissionFileId);

		if (!$submissionFile) {
			return new JSONMessage(false, __('plugins.generic.xmlEditor.jatsConversion.error'));
		}

		$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
		$context = $request->getContext();

		// Verify file is an XML file
		$mimeType = $submissionFile->getData('mimetype');
		if (!in_array(strtolower($mimeType), ['text/xml', 'application/xml'])) {
			return new JSONMessage(false, __('plugins.generic.xmlEditor.jatsConversion.error'));
		}

		// Get plugin settings
		$plugin = $this->getPlugin();
		$reorderReferences = (bool)$plugin->getSetting($context->getId(), 'reorderReferences');
		$splitReferences = (bool)$plugin->getSetting($context->getId(), 'splitReferences');
		$processBrackets = (bool)$plugin->getSetting($context->getId(), 'processBrackets');
		$referenceCheck = (bool)$plugin->getSetting($context->getId(), 'referenceCheck');
		$detailed = (bool)$plugin->getSetting($context->getId(), 'detailed');

		try {
			// Get file path
			import('lib.pkp.classes.file.PrivateFileManager');
			$fileManager = new PrivateFileManager();
			$filePath = $fileManager->getBasePath() . '/' . $submissionFile->getData('path');

			// Create temporary input file
			$tmpInputFile = tempnam(sys_get_temp_dir(), 'jats_input_');
			copy($filePath, $tmpInputFile);

			// Create temporary output file
			$tmpOutputFile = tempnam(sys_get_temp_dir(), 'jats_output_');

			// Initialize log collection
			$logMessages = [];
			$logMessages[] = "JATS XML Conversion Log";
			$logMessages[] = "Date: " . date('Y-m-d H:i:s');
			$logMessages[] = "Submission ID: " . $submissionId;
			$logMessages[] = "Original File: " . $submissionFile->getLocalizedData('name');
			$logMessages[] = "\nConversion Settings:";
			$logMessages[] = "- Reorder References: " . ($reorderReferences ? 'Yes' : 'No');
			$logMessages[] = "- Split References: " . ($splitReferences ? 'Yes' : 'No');
			$logMessages[] = "- Process Brackets: " . ($processBrackets ? 'Yes' : 'No');
			$logMessages[] = "- Reference Check: " . ($referenceCheck ? 'Yes' : 'No');
			$logMessages[] = "- Detailed Output: " . ($detailed ? 'Yes' : 'No');
			$logMessages[] = "\n" . str_repeat('-', 80) . "\n";

			// Configure JATS converter using factory
			$converterFactory = new JatsConverterFactory();
			$converter = $converterFactory->create(
				'1.3',                          // schema version
				null,                            // schema path (use default)
				null,                            // parser (use default)
				null,                            // reference builder (use default)
				false,                           // enable logging (use our own logging via progress callback)
				$splitReferences,                // split references
				$reorderReferences,              // reorder references
				false,                           // enhance DOIs (disabled by default)
				'crossref',                      // DOI source
				null,                            // DOI email
				[],                              // DOI config
				$processBrackets                 // process bracketed citations
			);

			// Set reference check separately (not in factory)
			if ($referenceCheck) {
				$converter->setCheckReferences(true);
				$logMessages[] = "Enabled: Reference Check";
			}

			// Enable verbose mode for detailed output
			if ($detailed) {
				$converter->setVerbose(true);
			}

			// Log enabled features
			if ($reorderReferences) {
				$logMessages[] = "Enabled: Reorder References";
			}
			if ($splitReferences) {
				$logMessages[] = "Enabled: Split References";
			}
			if ($processBrackets) {
				$logMessages[] = "Enabled: Process Bracketed Citations";
			}
			if ($detailed) {
				$logMessages[] = "Enabled: Verbose/Detailed Output";
			}

			// Set progress callback for logging
			$converter->onProgress(function($message) use (&$logMessages) {
				$logMessages[] = "[Progress] " . $message;
			});

			$logMessages[] = "\nStarting conversion...\n";

			// Perform conversion
			$result = $converter->convert($tmpInputFile, $tmpOutputFile);

			// Log results
			if ($result->isSuccess()) {
				$logMessages[] = "\n✓ Conversion completed successfully!";
				foreach ($result->getMessages() as $message) {
					$logMessages[] = "[Info] " . $message;
				}
			} else {
				$logMessages[] = "\n✗ Conversion failed!";
				foreach ($result->getMessages() as $message) {
					$logMessages[] = "[Error] " . $message;
				}
				throw new Exception("JATS conversion failed");
			}

			// Save converted XML to new submission file
			$submissionDir = Services::get('submissionFile')->getSubmissionDir($context->getData('id'), $submissionId);
			$newFileId = Services::get('file')->add(
				$tmpOutputFile,
				$submissionDir . DIRECTORY_SEPARATOR . uniqid() . '_converted.xml'
			);

			// Create new file name
			$newName = [];
			$existingNames = $submissionFile->getData('name');
			if (!empty($existingNames)) {
				foreach ($existingNames as $localeKey => $name) {
					$baseName = pathinfo($name, PATHINFO_FILENAME);
					$newName[$localeKey] = $baseName . '_jats_converted.xml';
				}
			} else {
				// Fallback: create a default name if none exists
				$formLocales = PKPLocale::getSupportedFormLocales();
				$defaultName = 'manuscript_jats_converted_' . date('YmdHis') . '.xml';
				$newName = array_fill_keys(array_keys($formLocales), $defaultName);
			}

			// Create new submission file object
			$submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');
			$newSubmissionFile = $submissionFileDao->newDataObject();
			$newSubmissionFile->setAllData([
				'fileId' => $newFileId,
				'assocType' => $submissionFile->getData('assocType'),
				'assocId' => $submissionFile->getData('assocId'),
				'fileStage' => $submissionFile->getData('fileStage'),
				'mimetype' => 'application/xml',
				'locale' => $submissionFile->getData('locale'),
				'genreId' => $submissionFile->getData('genreId'),
				'name' => $newName,
				'submissionId' => $submissionId,
			]);

			$newSubmissionFile = Services::get('submissionFile')->add($newSubmissionFile, $request);

			// Copy dependent files (images, media) from original file to converted file
			$this->_copyDependentFiles($request, $submission, $submissionFile, $newSubmissionFile, $context);

			// Create and save log file
			$originalFileName = $submissionFile->getLocalizedData('name');
			if (!empty($originalFileName)) {
				$logFileName = pathinfo($originalFileName, PATHINFO_FILENAME) . '_conversion_log.txt';
			} else {
				$logFileName = 'jats_conversion_log_' . date('YmdHis') . '.txt';
			}
			$logContent = implode("\n", $logMessages);
			$tmpLogFile = tempnam(sys_get_temp_dir(), 'jats_log_');
			file_put_contents($tmpLogFile, $logContent);

			$logFileId = Services::get('file')->add(
				$tmpLogFile,
				$submissionDir . DIRECTORY_SEPARATOR . uniqid() . '_log.txt'
			);

			// Create log file as dependent file
			$logSubmissionFile = $submissionFileDao->newDataObject();
			$logSubmissionFile->setAllData([
				'fileId' => $logFileId,
				'assocId' => $newSubmissionFile->getId(),
				'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
				'fileStage' => SUBMISSION_FILE_DEPENDENT,
				'submissionId' => $submissionId,
				'genreId' => $submissionFile->getData('genreId'),
				'name' => array_fill_keys(array_keys($newName), $logFileName)
			]);

			Services::get('submissionFile')->add($logSubmissionFile, $request);

			// Clean up temporary files
			unlink($tmpInputFile);
			unlink($tmpOutputFile);
			unlink($tmpLogFile);

			// Create notification for user
			$notificationMgr = new NotificationManager();
			$notificationMgr->createTrivialNotification(
				$request->getUser()->getId(),
				NOTIFICATION_TYPE_SUCCESS,
				['contents' => __('plugins.generic.xmlEditor.jatsConversion.success')]
			);

			// Return success response
			return new JSONMessage(true);

		} catch (Exception $e) {
			error_log('JATS Converter error: ' . $e->getMessage());

			// Save error log even on failure
			if (isset($logMessages) && isset($submissionDir)) {
				$logMessages[] = "\n✗ FATAL ERROR: " . $e->getMessage();
				$logMessages[] = "\nStack trace:";
				$logMessages[] = $e->getTraceAsString();

				$logFileName = 'jats_conversion_error_log.txt';
				$logContent = implode("\n", $logMessages);
				$tmpLogFile = tempnam(sys_get_temp_dir(), 'jats_error_log_');
				file_put_contents($tmpLogFile, $logContent);

				try {
					Services::get('file')->add(
						$tmpLogFile,
						$submissionDir . DIRECTORY_SEPARATOR . uniqid() . '_error_log.txt'
					);
				} catch (Exception $logException) {
					// Ignore log save errors
				}
				unlink($tmpLogFile);
			}

			// Clean up temporary files if they exist
			if (isset($tmpInputFile) && file_exists($tmpInputFile)) {
				unlink($tmpInputFile);
			}
			if (isset($tmpOutputFile) && file_exists($tmpOutputFile)) {
				unlink($tmpOutputFile);
			}

			return new JSONMessage(false, __('plugins.generic.xmlEditor.jatsConversion.error'));
		}
	}

	/**
	 * Display metadata form for JATS conversion
	 * @param $args array
	 * @param $request PKPRequest
	 * @return string
	 */
	public function metadataForm($args, $request) {
		$submissionFileId = (int)$request->getUserVar('submissionFileId');
		$submissionId = (int)$request->getUserVar('submissionId');
		$stageId = (int)$request->getUserVar('stageId');

		$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
		$submissionFile = Services::get('submissionFile')->get($submissionFileId);

		if (!$submissionFile) {
			return new JSONMessage(false, __('plugins.generic.xmlEditor.file.notFound'));
		}

		// Load the metadata form
		import('plugins.generic.xmlEditor.classes.MetadataForm');
		$form = new MetadataForm($request, $this->_plugin, $submission, $submissionFileId, $stageId);

		if ($request->getUserVar('save')) {
			error_log("=== FORM SUBMISSION DETECTED ===");
			error_log("Raw POST data: " . print_r($_POST, true));

			$form->readInputData();

			// Debug what form data was read
			error_log("Form data after readInputData:");
			error_log("  updateJournalMeta: " . ($form->getData('updateJournalMeta') ?: 'NOT SET'));
			error_log("  updateIssueMeta: " . ($form->getData('updateIssueMeta') ?: 'NOT SET'));
			error_log("  updateArticleMeta: " . ($form->getData('updateArticleMeta') ?: 'NOT SET'));
			error_log("  updatePubDate: " . ($form->getData('updatePubDate') ?: 'NOT SET'));
			error_log("  firstPage: " . ($form->getData('firstPage') ?: 'NOT SET'));
			error_log("  datePublished: " . ($form->getData('datePublished') ?: 'NOT SET'));

			if ($form->validate()) {
				$formData = $form->execute();

				// Log the form data for debugging
				error_log("=== Metadata form data returned by execute(): ===");
				error_log(print_r($formData, true));

				if (empty($formData)) {
					error_log("WARNING: formData is empty!");
				}

				// Call the conversion with metadata
				$result = $this->convertJatsToJatsWithMetadata($args, $request, $formData);

				// If successful, redirect to refresh the page
				if ($result->getStatus()) {
					return $request->redirectUrlJson($request->getDispatcher()->url($request, ROUTE_PAGE, null, 'workflow', 'access', null,
						array(
							'submissionId' => $request->getUserVar('submissionId'),
							'stageId' => $request->getUserVar('stageId')
						)
					));
				}

				return $result;
			} else {
				error_log("ERROR: Form validation failed!");
			}
		} else {
			$form->initData();
		}

		return new JSONMessage(true, $form->fetch($request));
	}

	/**
	 * Convert JATS XML to JATS XML with metadata population
	 * @param $args array
	 * @param $request PKPRequest
	 * @param $metadataOptions array|null
	 * @return JSONMessage
	 */
	public function convertJatsToJatsWithMetadata($args, $request, $metadataOptions = null) {
		$submissionFileId = (int)$request->getUserVar('submissionFileId');
		$submissionId = (int)$request->getUserVar('submissionId');
		$stageId = (int)$request->getUserVar('stageId');

		$submissionFile = Services::get('submissionFile')->get($submissionFileId);

		if (!$submissionFile) {
			return new JSONMessage(false, __('plugins.generic.xmlEditor.jatsConversion.error'));
		}

		$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
		$context = $request->getContext();
		$publication = $submission->getCurrentPublication();

		// Verify file is an XML file
		$mimeType = $submissionFile->getData('mimetype');
		if (!in_array(strtolower($mimeType), ['text/xml', 'application/xml'])) {
			return new JSONMessage(false, __('plugins.generic.xmlEditor.jatsConversion.error'));
		}

		// Get plugin settings
		$plugin = $this->getPlugin();
		$reorderReferences = (bool)$plugin->getSetting($context->getId(), 'reorderReferences');
		$splitReferences = (bool)$plugin->getSetting($context->getId(), 'splitReferences');
		$processBrackets = (bool)$plugin->getSetting($context->getId(), 'processBrackets');
		$referenceCheck = (bool)$plugin->getSetting($context->getId(), 'referenceCheck');
		$detailed = (bool)$plugin->getSetting($context->getId(), 'detailed');

		try {
			// Get file path
			import('lib.pkp.classes.file.PrivateFileManager');
			$fileManager = new PrivateFileManager();
			$filePath = $fileManager->getBasePath() . '/' . $submissionFile->getData('path');

			// Create temporary input file
			$tmpInputFile = tempnam(sys_get_temp_dir(), 'jats_input_');
			copy($filePath, $tmpInputFile);

			// Create temporary output file
			$tmpOutputFile = tempnam(sys_get_temp_dir(), 'jats_output_');

			// Initialize log collection
			$logMessages = [];
			$logMessages[] = "JATS XML Conversion with Metadata Log";
			$logMessages[] = "Date: " . date('Y-m-d H:i:s');
			$logMessages[] = "Submission ID: " . $submissionId;
			$logMessages[] = "Original File: " . $submissionFile->getLocalizedData('name');
			$logMessages[] = "\nConversion Settings:";
			$logMessages[] = "- Reorder References: " . ($reorderReferences ? 'Yes' : 'No');
			$logMessages[] = "- Split References: " . ($splitReferences ? 'Yes' : 'No');
			$logMessages[] = "- Process Brackets: " . ($processBrackets ? 'Yes' : 'No');
			$logMessages[] = "- Reference Check: " . ($referenceCheck ? 'Yes' : 'No');
			$logMessages[] = "- Detailed Output: " . ($detailed ? 'Yes' : 'No');

			if ($metadataOptions) {
				$logMessages[] = "\nMetadata Update Settings:";
				$logMessages[] = "- Update Journal Metadata: " . ($metadataOptions['updateJournalMeta'] ? 'Yes' : 'No');
				$logMessages[] = "- Update Issue Metadata: " . ($metadataOptions['updateIssueMeta'] ? 'Yes' : 'No');
				$logMessages[] = "- Update Article Metadata: " . ($metadataOptions['updateArticleMeta'] ? 'Yes' : 'No');
				$logMessages[] = "- Update Article Title: " . ($metadataOptions['updateTitle'] ? 'Yes' : 'No');
				$logMessages[] = "- Update Authors & Affiliations: " . ($metadataOptions['updateAuthors'] ? 'Yes' : 'No');
				$logMessages[] = "- Update Abstract: " . ($metadataOptions['updateAbstract'] ? 'Yes' : 'No');
				$logMessages[] = "- Update Keywords: " . ($metadataOptions['updateKeywords'] ? 'Yes' : 'No');
				$logMessages[] = "- Update Categories: " . ($metadataOptions['updateCategories'] ? 'Yes' : 'No');
				$logMessages[] = "- Update Publication Date: " . ($metadataOptions['updatePubDate'] ? 'Yes' : 'No');
				$logMessages[] = "- Update History: " . ($metadataOptions['updateHistory'] ? 'Yes' : 'No');
				$logMessages[] = "- Update Copyright Holder: " . ($metadataOptions['updateCopyrightHolder'] ? 'Yes' : 'No');
				$logMessages[] = "- Update License: " . ($metadataOptions['updateLicense'] ? 'Yes' : 'No');
				$logMessages[] = "- Update DOI: " . ($metadataOptions['updateDOI'] ? 'Yes' : 'No');
			}

			$logMessages[] = "\n" . str_repeat('-', 80) . "\n";

			// Configure JATS converter using factory
			$converterFactory = new JatsConverterFactory();
			$converter = $converterFactory->create(
				'1.3',
				null,
				null,
				null,
				false,
				$splitReferences,
				$reorderReferences,
				false,
				'crossref',
				null,
				[],
				$processBrackets
			);

			if ($referenceCheck) {
				$converter->setCheckReferences(true);
				$logMessages[] = "Enabled: Reference Check";
			}

			if ($detailed) {
				$converter->setVerbose(true);
			}

			// Set progress callback for logging
			$converter->onProgress(function($message) use (&$logMessages) {
				$logMessages[] = "[Progress] " . $message;
			});

			$logMessages[] = "\nStarting conversion...\n";

			// Perform conversion
			$result = $converter->convert($tmpInputFile, $tmpOutputFile);

			if ($result->isSuccess()) {
				$logMessages[] = "\n✓ Conversion completed successfully!";
				foreach ($result->getMessages() as $message) {
					$logMessages[] = "[Info] " . $message;
				}
			} else {
				$logMessages[] = "\n✗ Conversion failed!";
				foreach ($result->getMessages() as $message) {
					$logMessages[] = "[Error] " . $message;
				}
				throw new Exception("JATS conversion failed");
			}

			// Add metadata if requested
			if ($metadataOptions) {
				$logMessages[] = "\nAdding OJS metadata to JATS XML...\n";
				error_log("Metadata options received: " . print_r($metadataOptions, true));

				import('plugins.generic.xmlEditor.classes.JATSMetadata');

				// Load the converted XML
				$jatsDocument = new DOMDocument('1.0', 'utf-8');
				$jatsDocument->load($tmpOutputFile);

				// DEBUG: Show what journal metadata we have
				$logMessages[] = "\n--- Journal Data Available ---";
				$logMessages[] = "Journal ID: " . $context->getId();
				$logMessages[] = "Journal Name: " . ($context->getLocalizedName() ?: 'NOT SET');
				$logMessages[] = "Journal Acronym: " . ($context->getLocalizedAcronym() ?: 'NOT SET');
				$logMessages[] = "Online ISSN: " . ($context->getData('onlineIssn') ?: 'NOT SET');
				$logMessages[] = "Print ISSN: " . ($context->getData('printIssn') ?: 'NOT SET');
				$logMessages[] = "Publisher: " . ($context->getData('publisherInstitution') ?: 'NOT SET');
				$logMessages[] = "License URL: " . ($context->getData('licenseUrl') ?: 'NOT SET');
				$logMessages[] = "";

				error_log("JOURNAL DATA: Name=" . $context->getLocalizedName() .
						  ", Acronym=" . $context->getLocalizedAcronym() .
						  ", ISSN=" . $context->getData('onlineIssn') .
						  ", Publisher=" . $context->getData('publisherInstitution'));

				// Add journal metadata
				if (!empty($metadataOptions['updateJournalMeta'])) {
					$logMessages[] = "Adding journal metadata...";
					try {
						JATSMetadata::addJournalMeta($jatsDocument, $context);
						$logMessages[] = "✓ Journal metadata added";
						error_log("SUCCESS: Journal metadata added");
					} catch (Exception $e) {
						$logMessages[] = "✗ Error adding journal metadata: " . $e->getMessage();
						error_log("ERROR adding journal metadata: " . $e->getMessage());
					}
				}

				// DEBUG: Show article/publication data
				$logMessages[] = "--- Article/Publication Data Available ---";
				$logMessages[] = "Submission ID: " . $submission->getId();
				$logMessages[] = "Publication ID: " . $publication->getId();
				$logMessages[] = "Date Published: " . ($publication->getData('datePublished') ?: 'NOT SET');
				$logMessages[] = "Date Submitted: " . ($submission->getData('dateSubmitted') ?: 'NOT SET');
				$logMessages[] = "Copyright Year: " . ($publication->getData('copyrightYear') ?: 'NOT SET');
				$logMessages[] = "DOI: " . ($publication->getData('pub-id::doi') ?: 'NOT SET');
				$logMessages[] = "Issue ID: " . ($publication->getData('issueId') ?: 'NOT SET');
				$logMessages[] = "";

				// Add issue metadata
				if (!empty($metadataOptions['updateIssueMeta'])) {
					$issueId = $publication->getData('issueId');
					$logMessages[] = "Checking for issue metadata (issueId: " . ($issueId ? $issueId : 'none') . ")...";

					if ($issueId) {
						$issueDao = DAORegistry::getDAO('IssueDAO');
						$issue = $issueDao->getById($issueId);
						if ($issue) {
							$logMessages[] = "Issue found - Volume: " . ($issue->getVolume() ?: 'none') . ", Number: " . ($issue->getNumber() ?: 'none');
							$logMessages[] = "Adding issue metadata...";
							try {
								JATSMetadata::addIssueMeta($jatsDocument, $issue);
								$logMessages[] = "✓ Issue metadata added";
								error_log("SUCCESS: Issue metadata added");
							} catch (Exception $e) {
								$logMessages[] = "✗ Error adding issue metadata: " . $e->getMessage();
								error_log("ERROR adding issue metadata: " . $e->getMessage());
							}
						} else {
							$logMessages[] = "⚠ Issue not found";
						}
					} else {
						$logMessages[] = "⚠ Article not assigned to an issue";
					}
				}

				// Add article metadata
				if (!empty($metadataOptions['updateArticleMeta'])) {
					$logMessages[] = "Processing article metadata...";

					// Article title and subtitle
					if (!empty($metadataOptions['updateTitle'])) {
						$title = $publication->getLocalizedData('title');
						$subtitle = $publication->getLocalizedData('subtitle');
						$logMessages[] = "Adding article title" . ($subtitle ? " and subtitle" : "") . "...";
						try {
							JATSMetadata::addArticleTitle($jatsDocument, $publication);
							$logMessages[] = "✓ Article title added";
							error_log("SUCCESS: Article title added");
						} catch (Exception $e) {
							$logMessages[] = "✗ Error adding article title: " . $e->getMessage();
							error_log("ERROR adding article title: " . $e->getMessage());
						}
					}

					// Authors and affiliations
					if (!empty($metadataOptions['updateAuthors'])) {
						$authors = $publication->getData('authors');
						$logMessages[] = "Adding authors and affiliations (" . count($authors) . " authors)...";
						try {
							JATSMetadata::addAuthors($jatsDocument, $publication);
							$logMessages[] = "✓ Authors and affiliations added";
							error_log("SUCCESS: Authors and affiliations added");
						} catch (Exception $e) {
							$logMessages[] = "✗ Error adding authors: " . $e->getMessage();
							error_log("ERROR adding authors: " . $e->getMessage());
						}
					}

					// Abstract
					if (!empty($metadataOptions['updateAbstract'])) {
						$abstract = $publication->getLocalizedData('abstract');
						$logMessages[] = "Adding abstract (" . ($abstract ? strlen($abstract) . " characters" : "none available") . ")...";
						try {
							JATSMetadata::addAbstract($jatsDocument, $publication);
							if ($abstract) {
								$logMessages[] = "✓ Abstract added";
								error_log("SUCCESS: Abstract added");
							} else {
								$logMessages[] = "⚠ No abstract available for this article";
							}
						} catch (Exception $e) {
							$logMessages[] = "✗ Error adding abstract: " . $e->getMessage();
							error_log("ERROR adding abstract: " . $e->getMessage());
						}
					}

					// Keywords
					if (!empty($metadataOptions['updateKeywords'])) {
						$keywords = $publication->getData('keywords');
						$keywordCount = 0;
						if ($keywords) {
							foreach ($keywords as $locale => $kws) {
								if (is_array($kws)) {
									$keywordCount += count($kws);
								}
							}
						}
						$logMessages[] = "Adding keywords (" . $keywordCount . " keywords)...";
						try {
							JATSMetadata::addKeywords($jatsDocument, $publication);
							if ($keywordCount > 0) {
								$logMessages[] = "✓ Keywords added";
								error_log("SUCCESS: Keywords added");
							} else {
								$logMessages[] = "⚠ No keywords available for this article";
							}
						} catch (Exception $e) {
							$logMessages[] = "✗ Error adding keywords: " . $e->getMessage();
							error_log("ERROR adding keywords: " . $e->getMessage());
						}
					}

					// Categories and subjects
					if (!empty($metadataOptions['updateCategories'])) {
						$subjects = $publication->getData('subjects');
						$disciplines = $publication->getData('disciplines');
						$logMessages[] = "Adding categories and subjects...";
						try {
							JATSMetadata::addCategories($jatsDocument, $publication);
							if ($subjects || $disciplines) {
								$logMessages[] = "✓ Categories and subjects added";
								error_log("SUCCESS: Categories and subjects added");
							} else {
								$logMessages[] = "⚠ No categories or subjects available";
							}
						} catch (Exception $e) {
							$logMessages[] = "✗ Error adding categories: " . $e->getMessage();
							error_log("ERROR adding categories: " . $e->getMessage());
						}
					}

					// Publication date
					if (!empty($metadataOptions['updatePubDate'])) {
						$datePublished = $metadataOptions['datePublished'] ?: $publication->getData('datePublished');
						if ($datePublished) {
							$logMessages[] = "Adding publication date: " . $datePublished;
							$logMessages[] = "Page numbers - First: " . ($metadataOptions['firstPage'] ?: 'none') . ", Last: " . ($metadataOptions['lastPage'] ?: 'none');
							try {
								JATSMetadata::addPubDate(
									$jatsDocument,
									$datePublished,
									$metadataOptions['firstPage'],
									$metadataOptions['lastPage']
								);
								$logMessages[] = "✓ Publication date added";
								error_log("SUCCESS: Publication date added");
							} catch (Exception $e) {
								$logMessages[] = "✗ Error adding publication date: " . $e->getMessage();
								error_log("ERROR adding publication date: " . $e->getMessage());
							}
						} else {
							$logMessages[] = "⚠ No publication date available";
						}
					}

					// Article history
					if (!empty($metadataOptions['updateHistory'])) {
						$datePublished = $metadataOptions['datePublished'] ?: $publication->getData('datePublished');
						$logMessages[] = "Adding article history...";
						try {
							JATSMetadata::addArticleHistory($jatsDocument, $submission, $datePublished);
							$logMessages[] = "✓ Article history added";
							error_log("SUCCESS: Article history added");
						} catch (Exception $e) {
							$logMessages[] = "✗ Error adding article history: " . $e->getMessage();
							error_log("ERROR adding article history: " . $e->getMessage());
						}
					}

					// Copyright holder
					if (!empty($metadataOptions['updateCopyrightHolder'])) {
						$copyrightHolder = $publication->getLocalizedData('copyrightHolder');
						$logMessages[] = "Adding copyright holder: " . ($copyrightHolder ? $copyrightHolder : "none available");
						try {
							JATSMetadata::addCopyrightHolder($jatsDocument, $publication);
							if ($copyrightHolder) {
								$logMessages[] = "✓ Copyright holder added";
								error_log("SUCCESS: Copyright holder added");
							} else {
								$logMessages[] = "⚠ No copyright holder available for this article";
							}
						} catch (Exception $e) {
							$logMessages[] = "✗ Error adding copyright holder: " . $e->getMessage();
							error_log("ERROR adding copyright holder: " . $e->getMessage());
						}
					}

					// License/permissions
					if (!empty($metadataOptions['updateLicense'])) {
						$copyrightYear = $publication->getData('copyrightYear');
						$logMessages[] = "Adding license/permissions (copyright year: " . ($copyrightYear ? $copyrightYear : 'auto') . ")...";
						try {
							JATSMetadata::addLicense($jatsDocument, $context, $copyrightYear);
							$logMessages[] = "✓ License/permissions added";
							error_log("SUCCESS: License/permissions added");
						} catch (Exception $e) {
							$logMessages[] = "✗ Error adding license: " . $e->getMessage();
							error_log("ERROR adding license: " . $e->getMessage());
						}
					}

					// DOI
					if (!empty($metadataOptions['updateDOI'])) {
						$doi = $publication->getData('pub-id::doi');
						$logMessages[] = "Adding DOI: " . ($doi ? $doi : 'none available');
						try {
							JATSMetadata::addDOI($jatsDocument, $publication);
							if ($doi) {
								$logMessages[] = "✓ DOI added";
								error_log("SUCCESS: DOI added");
							} else {
								$logMessages[] = "⚠ No DOI available for this article";
							}
						} catch (Exception $e) {
							$logMessages[] = "✗ Error adding DOI: " . $e->getMessage();
							error_log("ERROR adding DOI: " . $e->getMessage());
						}
					}
				}

				// Save the updated XML
				$jatsDocument->save($tmpOutputFile);
				$logMessages[] = "\n✓ Metadata processing completed!";
				error_log("Metadata XML saved to: " . $tmpOutputFile);
			} else {
				$logMessages[] = "\nNo metadata options provided - skipping metadata update";
				error_log("No metadata options provided");
			}

			// Save converted XML to new submission file
			$submissionDir = Services::get('submissionFile')->getSubmissionDir($context->getData('id'), $submissionId);
			$newFileId = Services::get('file')->add(
				$tmpOutputFile,
				$submissionDir . DIRECTORY_SEPARATOR . uniqid() . '_converted.xml'
			);

			// Create new file name
			$newName = [];
			$existingNames = $submissionFile->getData('name');
			if (!empty($existingNames)) {
				foreach ($existingNames as $localeKey => $name) {
					$baseName = pathinfo($name, PATHINFO_FILENAME);
					$newName[$localeKey] = $baseName . '_jats_converted.xml';
				}
			} else {
				$formLocales = PKPLocale::getSupportedFormLocales();
				$defaultName = 'manuscript_jats_converted_' . date('YmdHis') . '.xml';
				$newName = array_fill_keys(array_keys($formLocales), $defaultName);
			}

			// Create new submission file object
			$submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');
			$newSubmissionFile = $submissionFileDao->newDataObject();
			$newSubmissionFile->setAllData([
				'fileId' => $newFileId,
				'assocType' => $submissionFile->getData('assocType'),
				'assocId' => $submissionFile->getData('assocId'),
				'fileStage' => $submissionFile->getData('fileStage'),
				'mimetype' => 'application/xml',
				'locale' => $submissionFile->getData('locale'),
				'genreId' => $submissionFile->getData('genreId'),
				'name' => $newName,
				'submissionId' => $submissionId,
			]);

			$newSubmissionFile = Services::get('submissionFile')->add($newSubmissionFile, $request);

			// Copy dependent files (images, media) from original file to converted file
			$this->_copyDependentFiles($request, $submission, $submissionFile, $newSubmissionFile, $context);

			// Create and save log file
			$originalFileName = $submissionFile->getLocalizedData('name');
			if (!empty($originalFileName)) {
				$logFileName = pathinfo($originalFileName, PATHINFO_FILENAME) . '_conversion_log.txt';
			} else {
				$logFileName = 'jats_conversion_log_' . date('YmdHis') . '.txt';
			}
			$logContent = implode("\n", $logMessages);
			$tmpLogFile = tempnam(sys_get_temp_dir(), 'jats_log_');
			file_put_contents($tmpLogFile, $logContent);

			$logFileId = Services::get('file')->add(
				$tmpLogFile,
				$submissionDir . DIRECTORY_SEPARATOR . uniqid() . '_log.txt'
			);

			// Create log file as dependent file
			$logSubmissionFile = $submissionFileDao->newDataObject();
			$logSubmissionFile->setAllData([
				'fileId' => $logFileId,
				'assocId' => $newSubmissionFile->getId(),
				'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
				'fileStage' => SUBMISSION_FILE_DEPENDENT,
				'submissionId' => $submissionId,
				'genreId' => $submissionFile->getData('genreId'),
				'name' => array_fill_keys(array_keys($newName), $logFileName)
			]);

			Services::get('submissionFile')->add($logSubmissionFile, $request);

			// Clean up temporary files
			unlink($tmpInputFile);
			unlink($tmpOutputFile);
			unlink($tmpLogFile);

			// Create notification for user
			$notificationMgr = new NotificationManager();
			$notificationMgr->createTrivialNotification(
				$request->getUser()->getId(),
				NOTIFICATION_TYPE_SUCCESS,
				['contents' => __('plugins.generic.xmlEditor.jatsConversion.success')]
			);

			// Return success response
			return new JSONMessage(true);

		} catch (Exception $e) {
			error_log('JATS Converter error: ' . $e->getMessage());

			// Save error log even on failure
			if (isset($logMessages) && isset($submissionDir)) {
				$logMessages[] = "\n✗ FATAL ERROR: " . $e->getMessage();
				$logMessages[] = "\nStack trace:";
				$logMessages[] = $e->getTraceAsString();

				$logFileName = 'jats_conversion_error_log.txt';
				$logContent = implode("\n", $logMessages);
				$tmpLogFile = tempnam(sys_get_temp_dir(), 'jats_error_log_');
				file_put_contents($tmpLogFile, $logContent);

				try {
					Services::get('file')->add(
						$tmpLogFile,
						$submissionDir . DIRECTORY_SEPARATOR . uniqid() . '_error_log.txt'
					);
				} catch (Exception $logException) {
					// Ignore log save errors
				}
				unlink($tmpLogFile);
			}

			// Clean up temporary files if they exist
			if (isset($tmpInputFile) && file_exists($tmpInputFile)) {
				unlink($tmpInputFile);
			}
			if (isset($tmpOutputFile) && file_exists($tmpOutputFile)) {
				unlink($tmpOutputFile);
			}

			return new JSONMessage(false, __('plugins.generic.xmlEditor.jatsConversion.error'));
		}
	}

	/**
	 * Display diagnostic page for troubleshooting
	 *
	 * @param $args array
	 * @param $request PKPRequest
	 * @return string
	 */
	public function diagnostic($args, $request) {
		$stageId = (int)$request->getUserVar('stageId');
		$submissionFileId = (int)$request->getUserVar('submissionFileId');
		$submissionId = (int)$request->getUserVar('submissionId');

		// Build diagnostic HTML
		$html = '<!DOCTYPE html>
<html>
<head>
    <title>OJS XML Editor Diagnostic</title>
    <style>
        body { font-family: monospace; padding: 20px; background: #f5f5f5; }
        .section { background: white; padding: 15px; margin: 10px 0; border-radius: 5px; border: 1px solid #ddd; }
        .success { color: green; }
        .error { color: red; }
        .warning { color: orange; }
        pre { background: #f0f0f0; padding: 10px; overflow-x: auto; }
    </style>
</head>
<body>
    <h1>OJS XML Editor Diagnostic</h1>

    <div class="section">
        <h2>1. URL Parameters</h2>';

		if ($submissionId && $stageId && $submissionFileId) {
			$html .= '<div class="success">✓ All required parameters present:</div>
                <pre>submissionId: ' . $submissionId . '
submissionFileId: ' . $submissionFileId . '
stageId: ' . $stageId . '</pre>';
		} else {
			$html .= '<div class="error">✗ Missing required parameters</div>
                <pre>submissionId: ' . ($submissionId ?: 'MISSING') . '
submissionFileId: ' . ($submissionFileId ?: 'MISSING') . '
stageId: ' . ($stageId ?: 'MISSING') . '</pre>';
		}

		$html .= '</div>

    <div class="section">
        <h2>2. Authentication Status</h2>';

		$user = $request->getUser();
		if ($user) {
			$html .= '<div class="success">✓ User logged in: ' . htmlspecialchars($user->getUsername()) . '</div>
                <div>User ID: ' . $user->getId() . '</div>';
		} else {
			$html .= '<div class="error">✗ Not logged in</div>
                <p><a href="' . $request->url(null, 'login') . '">Please log in</a></p>';
		}

		$html .= '</div>

    <div class="section">
        <h2>3. Submission File Check</h2>';

		if ($submissionFileId) {
			$submissionFile = Services::get('submissionFile')->get($submissionFileId);
			if ($submissionFile) {
				$html .= '<div class="success">✓ Submission file found</div>
                    <pre>File ID: ' . $submissionFile->getId() . '
File Name: ' . $submissionFile->getLocalizedData('name') . '
MIME Type: ' . $submissionFile->getData('mimetype') . '</pre>';
			} else {
				$html .= '<div class="error">✗ Submission file not found (ID: ' . $submissionFileId . ')</div>';
			}
		} else {
			$html .= '<div class="warning">⚠ No submission file ID provided</div>';
		}

		$html .= '</div>

    <div class="section">
        <h2>4. JSON Endpoint Test</h2>
        <div id="jsonTest">Testing via JavaScript...</div>
    </div>

    <div class="section">
        <h2>5. Editor Link</h2>
        <p><a href="' . $request->url(null, 'xmlEditor', 'editor', null, array(
			'submissionId' => $submissionId,
			'submissionFileId' => $submissionFileId,
			'stageId' => $stageId
		)) . '">Open Editor</a></p>
    </div>

    <script>
        // Test JSON endpoint
        const jsonUrl = "' . $request->url(null, 'xmlEditor', 'json', null, array(
			'submissionId' => $submissionId,
			'submissionFileId' => $submissionFileId,
			'stageId' => $stageId
		)) . '";

        fetch(jsonUrl, { credentials: "include" })
            .then(async response => {
                const jsonTestDiv = document.getElementById("jsonTest");
                if (response.redirected && response.url.includes("/login")) {
                    jsonTestDiv.innerHTML = \'<div class="error">✗ Redirected to login</div>\';
                } else if (response.ok) {
                    const data = await response.json();
                    jsonTestDiv.innerHTML = \'<div class="success">✓ JSON endpoint working!</div><p>Response keys: \' + Object.keys(data).join(", ") + \'</p>\';
                } else {
                    jsonTestDiv.innerHTML = \'<div class="error">✗ Request failed (status: \' + response.status + \')</div>\';
                }
            })
            .catch(err => {
                document.getElementById("jsonTest").innerHTML = \'<div class="error">✗ Error: \' + err.message + \'</div>\';
            });
    </script>
</body>
</html>';

		echo $html;
		exit;
	}
}
