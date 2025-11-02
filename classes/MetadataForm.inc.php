<?php

/**
 * @file plugins/generic/xmlEditor/classes/MetadataForm.inc.php
 *
 * Copyright (c) 2014-2025 Simon Fraser University
 * Copyright (c) 2003-2025 John Willinsky
 * Distributed under the GNU GPL v2. For full terms see the file docs/COPYING.
 *
 * @class MetadataForm
 * @brief Form for selecting which metadata to add to JATS XML
 */

import('lib.pkp.classes.form.Form');

class MetadataForm extends Form
{
	/** @var Submission */
	var $_submission = null;

	/** @var Publication */
	var $_publication = null;

	/** @var XmlEditorPlugin */
	var $_plugin = null;

	/** @var int */
	var $_submissionFileId = null;

	/** @var int */
	var $_stageId = null;

	/**
	 * Constructor.
	 * @param $request Request
	 * @param $plugin XmlEditorPlugin
	 * @param $submission Submission
	 * @param $submissionFileId int
	 * @param $stageId int
	 */
	function __construct($request, $plugin, $submission, $submissionFileId, $stageId)
	{
		$this->_submission = $submission;
		$this->_publication = $submission->getCurrentPublication();
		$this->_plugin = $plugin;
		$this->_submissionFileId = $submissionFileId;
		$this->_stageId = $stageId;

		parent::__construct($plugin->getTemplateResource('metadataForm.tpl'));

		AppLocale::requireComponents(LOCALE_COMPONENT_APP_EDITOR, LOCALE_COMPONENT_PKP_SUBMISSION);

		$this->addCheck(new FormValidatorPost($this));
		$this->addCheck(new FormValidatorCSRF($this));
	}

	/**
	 * Display the form.
	 * @param $request Request
	 * @param $template string
	 * @param $display bool
	 * @return string
	 */
	function fetch($request, $template = null, $display = false)
	{
		$templateMgr = TemplateManager::getManager($request);

		$datePublished = $this->_publication->getData('datePublished');
		if ($datePublished) {
			$datePublished = date('Y-m-d', strtotime($datePublished));
		}

		$templateMgr->assign(array(
			'submissionId' => $this->_submission->getId(),
			'stageId' => $this->_stageId,
			'submissionFileId' => $this->_submissionFileId,
			'datePublished' => $datePublished
		));

		return parent::fetch($request, $template, $display);
	}

	/**
	 * Assign form data to user-submitted data.
	 */
	function readInputData()
	{
		$this->readUserVars(array(
			'updateJournalMeta',
			'updateIssueMeta',
			'updateArticleMeta',
			'updateTitle',
			'updateAuthors',
			'updateAbstract',
			'updateKeywords',
			'updateCategories',
			'updatePubDate',
			'updateHistory',
			'updateCopyrightHolder',
			'updateLicense',
			'updateDOI',
			'firstPage',
			'lastPage',
			'datePublished'
		));
	}

	/**
	 * @copydoc Form::execute()
	 */
	function execute(...$functionArgs)
	{
		// Return the form data to be used by the handler
		return array(
			'updateJournalMeta' => (bool)$this->getData('updateJournalMeta'),
			'updateIssueMeta' => (bool)$this->getData('updateIssueMeta'),
			'updateArticleMeta' => (bool)$this->getData('updateArticleMeta'),
			'updateTitle' => (bool)$this->getData('updateTitle'),
			'updateAuthors' => (bool)$this->getData('updateAuthors'),
			'updateAbstract' => (bool)$this->getData('updateAbstract'),
			'updateKeywords' => (bool)$this->getData('updateKeywords'),
			'updateCategories' => (bool)$this->getData('updateCategories'),
			'updatePubDate' => (bool)$this->getData('updatePubDate'),
			'updateHistory' => (bool)$this->getData('updateHistory'),
			'updateCopyrightHolder' => (bool)$this->getData('updateCopyrightHolder'),
			'updateLicense' => (bool)$this->getData('updateLicense'),
			'updateDOI' => (bool)$this->getData('updateDOI'),
			'firstPage' => $this->getData('firstPage'),
			'lastPage' => $this->getData('lastPage'),
			'datePublished' => $this->getData('datePublished')
		);
	}

	/**
	 * Get the submission
	 * @return Submission
	 */
	function getSubmission()
	{
		return $this->_submission;
	}

	/**
	 * Get the publication
	 * @return Publication
	 */
	function getPublication()
	{
		return $this->_publication;
	}
}
