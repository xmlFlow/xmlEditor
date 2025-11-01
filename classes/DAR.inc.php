<?php

/**
 * DAR archive format for texture libero editor
 * @class DAR
 *
 * @brief DAR Archive format
 */
class DAR {


	/**
	 * creates a DAR JSON file
	 *
	 * @param DAR $dar
	 * @param $request
	 * @param $submissionFile
	 * @return array
	 */
	public function construct(DAR $dar, $request, $submissionFile): array {

		$assets = array();
		$manuscript = Services::get('file')->fs->read($submissionFile->getData('path'));
		$context = $request->getContext();
		$manuscript = $dar->createManuscript($manuscript, $context);

		$contents = $dar->createManifest($manuscript, $assets);
		$mediaInfos = $dar->createMediaInfo($request, $assets);

		$resources = array(
			DAR_MANIFEST_FILE => array(
				'encoding' => 'utf8',
				'data' => $contents,
				'size' => strlen($contents),
				'createdAt' => 0,
				'updatedAt' => 0,
			),
			DAR_MANUSCRIPT_FILE => array(
				'encoding' => 'utf8',
				'data' => $manuscript,
				'size' => strlen($manuscript),
				'createdAt' => 0,
				'updatedAt' => 0,
			),
		);
		$mediaBlob = array(
			'version' => 1,
			'resources' => array_merge($resources, $mediaInfos)
		);
		return $mediaBlob;
	}


	public function createManuscript($manuscript, $context = null) {
		$manuscriptXmlDom = new DOMDocument;
		$manuscriptXmlDom->preserveWhiteSpace = false;
		$manuscriptXmlDom->formatOutput = true;

		// Try to load the manuscript XML
		if (!$manuscriptXmlDom->loadXML($manuscript)) {
			// If loading fails, create a new minimal document
			$domImpl = new DOMImplementation();
			$dtd = $domImpl->createDocumentType("article", "-//NLM//DTD JATS (Z39.96) Journal Archiving and Interchange DTD v1.2 20190208//EN", "JATS-archivearticle1.dtd");
			$editableManuscriptDom = $domImpl->createDocument("", "", $dtd);
			$editableManuscriptDom->encoding = 'UTF-8';
			$editableManuscriptDom->article = $editableManuscriptDom->createElement('article');
			$editableManuscriptDom->article->setAttributeNS(
				"http://www.w3.org/2000/xmlns/",
				"xmlns:xlink",
				"http://www.w3.org/1999/xlink"
			);
			$editableManuscriptDom->article->setAttribute("article-type", "research-article");
			$editableManuscriptDom->appendChild($editableManuscriptDom->article);
			$this->createEmptyMetadata($editableManuscriptDom, $context);
			return $editableManuscriptDom->saveXML();
		}

		$xpath = new DOMXpath($manuscriptXmlDom);

		// Check if the article element exists and has all required content
		$articleElement = $xpath->query("/article")->item(0);
		if (!$articleElement) {
			// No article element - create minimal document
			$domImpl = new DOMImplementation();
			$dtd = $domImpl->createDocumentType("article", "-//NLM//DTD JATS (Z39.96) Journal Archiving and Interchange DTD v1.2 20190208//EN", "JATS-archivearticle1.dtd");
			$editableManuscriptDom = $domImpl->createDocument("", "", $dtd);
			$editableManuscriptDom->encoding = 'UTF-8';
			$editableManuscriptDom->article = $editableManuscriptDom->createElement('article');
			$editableManuscriptDom->article->setAttributeNS(
				"http://www.w3.org/2000/xmlns/",
				"xmlns:xlink",
				"http://www.w3.org/1999/xlink"
			);
			$editableManuscriptDom->article->setAttribute("article-type", "research-article");
			$editableManuscriptDom->appendChild($editableManuscriptDom->article);
			$this->createEmptyMetadata($editableManuscriptDom, $context);
			return $editableManuscriptDom->saveXML();
		}

		// Check if the manuscript has substantial content (body or back sections)
		$hasBody = $xpath->query("/article/body")->length > 0;
		$hasBack = $xpath->query("/article/back")->length > 0;
		$hasFrontContent = $xpath->query("/article/front/*")->length > 0;

		// If the manuscript already has substantial content, return it as-is
		// This prevents data loss when re-opening existing documents
		if ($hasBody || $hasBack || $hasFrontContent) {
			// Just ensure the document is properly formatted
			return $manuscriptXmlDom->saveXML();
		}

		// Only create new structure if the document is truly empty
		$domImpl = new DOMImplementation();
		$dtd = $domImpl->createDocumentType("article", "-//NLM//DTD JATS (Z39.96) Journal Archiving and Interchange DTD v1.2 20190208//EN", "JATS-archivearticle1.dtd");
		$editableManuscriptDom = $domImpl->createDocument("", "", $dtd);
		$editableManuscriptDom->encoding = 'UTF-8';

		$editableManuscriptDom->article = $editableManuscriptDom->createElement('article');
		foreach ($xpath->query('namespace::*', $manuscriptXmlDom->documentElement) as $node) {
			$nodeName = $node->nodeName;
			$nodeValue = $node->nodeValue;
			if ($nodeName !== "xmlns:xlink") {
				$editableManuscriptDom->article->setAttribute($nodeName, $nodeValue);
			}
		}
		$editableManuscriptDom->article->setAttributeNS(
			"http://www.w3.org/2000/xmlns/",
			"xmlns:xlink",
			"http://www.w3.org/1999/xlink"
		);

		$editableManuscriptDom->article->setAttribute("article-type", "research-article");
		$editableManuscriptDom->appendChild($editableManuscriptDom->article);

		// Create empty metadata for truly empty documents
		$this->createEmptyMetadata($editableManuscriptDom, $context);

		return $editableManuscriptDom->saveXML();
	}

	/**
	 * build DAR_MANIFEST_FILE from xml document
	 *
	 * @param $document string raw XML
	 * @param $assets array list of figure metadata
	 * @return mixed
	 */
	public function createManifest($manuscriptXml, &$assets) {

		$dom = new DOMDocument();
		if (!$dom->loadXML($manuscriptXml)) {
			fatalError("Unable to load XML document content in DOM in order to generate manifest XML.");
		}

		$k = 0;
		$assets = array();
		$figElements = $dom->getElementsByTagName('fig');
		foreach ($figElements as $figure) {
			$pos = $k + 1;
			$figItem = $figElements->item($k);
			$graphic = $figItem->getElementsByTagName('graphic');
			if (sizeof($graphic) > 0) {

				// figure without graphic?
				if (!$figItem || !$graphic) {
					continue;
				}

				// get fig id
				$figId = null;
				if ($figItem->hasAttribute('id')) {
					$figId = $figItem->getAttribute('id');
				} else {
					$figId = "ojs-fig-{$pos}";
				}

				// get path
				$figGraphPath = $graphic->item(0)->getAttribute('xlink:href');

				// save assets
				$assets[] = array(
					'id' => $figId,
					'type' => 'image/jpg',
					'path' => $figGraphPath,
				);
			}
			$k++;
		}

		$sxml = simplexml_load_string('<dar><documents><document id="manuscript" type="article" path="manuscript.xml" /></documents><assets></assets></dar>');
		foreach ($assets as $asset) {
			$assetNode = $sxml->assets->addChild('asset');
			$assetNode->addAttribute('id', $asset['id']);
			$assetNode->addAttribute('type', $asset['type']);
			$assetNode->addAttribute('path', $asset['path']);
		}

		return $sxml->asXML();
	}

	/**
	 * Build media info
	 *
	 * @param $request PKPRquest
	 * @param $assets array
	 * @return array
	 */
	public function createMediaInfo($request, $assets) {

		$infos = array();
		$router = $request->getRouter();
		$dispatcher = $router->getDispatcher();

		$submissionFileId = $request->getUserVar('submissionFileId');
		$stageId = $request->getUserVar('stageId');
		$submissionId = $request->getUserVar('submissionId');
		// build mapping to assets file paths

		$dependentFilesIterator = Services::get('submissionFile')->getMany([
			'assocTypes' => [ASSOC_TYPE_SUBMISSION_FILE],
			'assocIds' => [$submissionFileId],
			'submissionIds' => [$submissionId],
			'fileStages' => [SUBMISSION_FILE_DEPENDENT],
			'includeDependentFiles' => true,
		]);

		foreach ($dependentFilesIterator as $asset) {
			$url = $dispatcher->url($request, ROUTE_PAGE, null, 'texture', 'media', null, array(
				'submissionId' => $submissionId,
				'stageId' => $stageId,
				'assocId' => $submissionFileId,
				'fileId' => $asset->getData('fileId')

			));

			$infos[$asset->getLocalizedData('name')] = array(
				'encoding' => 'url',
				'data' => $url
			);

		}
		return $infos;
	}

	/**
	 * @param DOMDocument $dom
	 * @param $context Context|null
	 */
	protected function createEmptyMetadata(DOMDocument $dom, $context = null): void {
		$dom->front = $dom->createElement('front');
		$dom->article->appendChild($dom->front);

		// Add journal metadata if context is available
		if ($context) {
			$dom->journalMeta = $dom->createElement('journal-meta');
			$dom->front->appendChild($dom->journalMeta);

			// Journal ID
			$journalPath = $context->getData('urlPath') ?: $context->getPath();
			if ($journalPath) {
				$journalId = $dom->createElement('journal-id');
				$journalId->appendChild($dom->createTextNode($journalPath));
				$journalId->setAttribute('journal-id-type', 'ojs');
				$dom->journalMeta->appendChild($journalId);
			}

			// Journal title group
			$journalTitleGroup = $dom->createElement('journal-title-group');
			$dom->journalMeta->appendChild($journalTitleGroup);

			// Primary journal title
			$primaryLocale = $context->getPrimaryLocale();
			$journalName = $context->getName($primaryLocale);
			if ($journalName) {
				$journalTitle = $dom->createElement('journal-title');
				$journalTitle->appendChild($dom->createTextNode($journalName));
				$journalTitle->setAttribute('xml:lang', substr($primaryLocale, 0, 2));
				$journalTitleGroup->appendChild($journalTitle);

				// Add translated journal titles
				$allNames = $context->getName(null);
				if (is_array($allNames)) {
					foreach ($allNames as $locale => $title) {
						if ($locale != $primaryLocale && !empty($title)) {
							$transGroup = $dom->createElement('trans-title-group');
							$transGroup->setAttribute('xml:lang', substr($locale, 0, 2));
							$transTitle = $dom->createElement('trans-title');
							$transTitle->appendChild($dom->createTextNode($title));
							$transGroup->appendChild($transTitle);
							$journalTitleGroup->appendChild($transGroup);
						}
					}
				}
			}

			// ISSN - print
			$printIssn = $context->getSetting('printIssn');
			if (!empty($printIssn)) {
				$issnPrint = $dom->createElement('issn');
				$issnPrint->appendChild($dom->createTextNode($printIssn));
				$issnPrint->setAttribute('pub-type', 'ppub');
				$dom->journalMeta->appendChild($issnPrint);
			}

			// ISSN - online
			$onlineIssn = $context->getSetting('onlineIssn');
			if (!empty($onlineIssn)) {
				$issnOnline = $dom->createElement('issn');
				$issnOnline->appendChild($dom->createTextNode($onlineIssn));
				$issnOnline->setAttribute('pub-type', 'epub');
				$dom->journalMeta->appendChild($issnOnline);
			}

			// Publisher
			$publisherInstitution = $context->getSetting('publisherInstitution');
			if (!empty($publisherInstitution)) {
				$publisher = $dom->createElement('publisher');
				$publisherName = $dom->createElement('publisher-name');
				$publisherName->appendChild($dom->createTextNode($publisherInstitution));
				$publisher->appendChild($publisherName);
				$dom->journalMeta->appendChild($publisher);
			}
		}

		$dom->articleMeta = $dom->createElement('article-meta');
		$dom->front->appendChild($dom->articleMeta);

		$dom->titleGroup = $dom->createElement('title-group');
		$dom->articleTitle = $dom->createElement('article-title');

		$dom->titleGroup->appendChild($dom->articleTitle);
		$dom->articleMeta->appendChild($dom->titleGroup);


		$dom->abstract = $dom->createElement('abstract');
		$dom->articleMeta->appendChild($dom->abstract);
	}

	/**
	 * @param $submissionId
	 * @param $fileId
	 * @return array
	 */
	public function getDependentFilePaths($submissionId, $fileId): array {

		import('lib.pkp.classes.submission.SubmissionFile'); // Constants
		$dependentFiles = Services::get('submissionFile')->getMany([
			'assocTypes' => [ASSOC_TYPE_SUBMISSION_FILE],
			'assocIds' => [$fileId],
			'submissionIds' => [$submissionId],
			'fileStages' => [SUBMISSION_FILE_DEPENDENT],
			'includeDependentFiles' => true,
		]);

		$assetsFilePaths = array();
		foreach ($dependentFiles as $dFile) {
			$assetsFilePaths[$dFile->getOriginalFileName()] = $dFile->getFilePath();
		}
		return $assetsFilePaths;
	}

}
