<?php

/**
 * @file plugins/generic/xmlEditor/classes/JATSMetadata.inc.php
 *
 * Copyright (c) 2014-2025 Simon Fraser University
 * Copyright (c) 2003-2025 John Willinsky
 * Distributed under the GNU GPL v2. For full terms see the file docs/COPYING.
 *
 * @class JATSMetadata
 * @brief Class to populate JATS XML with OJS journal, issue, and article metadata
 */

class JATSMetadata extends \DOMDocument
{
	/**
	 * Add journal metadata to JATS XML
	 * @param DOMDocument $document
	 * @param $context Journal/Context
	 * @return void
	 */
	public static function addJournalMeta(DOMDocument $document, $context): void
	{
		$xpath = new DOMXpath($document);

		// Remove existing journal-meta if present
		$journalMeta = $xpath->query("//article/front/journal-meta");
		foreach ($journalMeta as $journalMetaEntry) {
			try {
				$journalMetaEntry->parentNode->removeChild($journalMetaEntry);
			} catch (Exception $e) {
				error_log($e->getMessage());
			}
		}

		$articleMeta = $xpath->query("//article/front/article-meta");
		if (count($articleMeta) == 1) {
			// Create journal-meta element
			$journalMeta = $document->createElement('journal-meta');

			// Add journal-id
			$journalId = $document->createElement('journal-id', htmlspecialchars($context->getLocalizedAcronym()));
			$journalId->setAttribute('journal-id-type', 'publisher-id');
			$journalMeta->appendChild($journalId);

			// Add journal-title-group
			$journalTitleGroup = $document->createElement('journal-title-group');
			$journalTitle = $document->createElement('journal-title', htmlspecialchars($context->getLocalizedName()));
			$journalTitleGroup->appendChild($journalTitle);

			// Add journal abbreviation
			$abbrev = $context->getLocalizedSetting('abbreviation');
			if ($abbrev) {
				$abbrevJournalTitle = $document->createElement('abbrev-journal-title', htmlspecialchars($abbrev));
				$abbrevJournalTitle->setAttribute('abbrev-type', 'publisher');
				$journalTitleGroup->appendChild($abbrevJournalTitle);
			}

			$journalMeta->appendChild($journalTitleGroup);

			// Add ISSN (online)
			if ($context->getData('onlineIssn')) {
				$issn = $document->createElement('issn', htmlspecialchars($context->getData('onlineIssn')));
				$issn->setAttribute('pub-type', 'epub');
				$journalMeta->appendChild($issn);
			}

			// Add ISSN (print)
			if ($context->getData('printIssn')) {
				$issn = $document->createElement('issn', htmlspecialchars($context->getData('printIssn')));
				$issn->setAttribute('pub-type', 'ppub');
				$journalMeta->appendChild($issn);
			}

			// Add publisher
			$publisher = $document->createElement('publisher');
			$publisherName = $document->createElement('publisher-name',
				htmlspecialchars($context->getData('publisherInstitution') ?: 'Unknown Publisher'));
			$publisher->appendChild($publisherName);

			// Add publisher location (city, country)
			$publisherLocation = $context->getData('location');
			if ($publisherLocation) {
				$publisherLoc = $document->createElement('publisher-loc', htmlspecialchars($publisherLocation));
				$publisher->appendChild($publisherLoc);
			}

			$journalMeta->appendChild($publisher);

			// Insert journal-meta before article-meta
			$articleMeta->item(0)->parentNode->insertBefore($journalMeta, $articleMeta->item(0));
		}
	}

	/**
	 * Add issue metadata to JATS XML
	 * @param DOMDocument $document
	 * @param $issue Issue
	 * @return void
	 */
	public static function addIssueMeta(DOMDocument $document, $issue): void
	{
		if (!$issue) return;

		$xpath = new DOMXpath($document);
		$articleMeta = $xpath->query("//article/front/article-meta");

		if (count($articleMeta) == 0) return;

		$articleMetaNode = $articleMeta->item(0);

		// Remove existing volume, issue elements
		foreach (['volume', 'issue', 'issue-title'] as $element) {
			$nodes = $xpath->query("//article/front/article-meta/{$element}");
			foreach ($nodes as $node) {
				$node->parentNode->removeChild($node);
			}
		}

		// Add volume
		if ($issue->getVolume()) {
			$volume = $document->createElement('volume', htmlspecialchars($issue->getVolume()));
			$articleMetaNode->appendChild($volume);
		}

		// Add issue number
		if ($issue->getNumber()) {
			$issueElement = $document->createElement('issue', htmlspecialchars($issue->getNumber()));
			$articleMetaNode->appendChild($issueElement);
		}

		// Add issue title
		if ($issue->getLocalizedTitle()) {
			$issueTitle = $document->createElement('issue-title', htmlspecialchars($issue->getLocalizedTitle()));
			$articleMetaNode->appendChild($issueTitle);
		}
	}

	/**
	 * Add article publication date to JATS XML
	 * @param DOMDocument $document
	 * @param $datePublished string
	 * @param $firstPage string|null
	 * @param $lastPage string|null
	 * @return void
	 */
	public static function addPubDate(DOMDocument $document, $datePublished, $firstPage = null, $lastPage = null): void
	{
		$xpath = new DOMXpath($document);

		// Remove existing pub-date elements
		$pubDates = $xpath->query("//article/front/article-meta/pub-date");
		foreach ($pubDates as $pubDate) {
			$pubDate->parentNode->removeChild($pubDate);
		}

		$articleMeta = $xpath->query("//article/front/article-meta");
		if (count($articleMeta) == 0) return;

		$timestamp = strtotime($datePublished);

		// Create pub-date element
		$pubDate = $document->createElement('pub-date');
		$pubDate->setAttribute('pub-type', 'epub');
		$pubDate->setAttribute('date-type', 'pub');

		$day = $document->createElement('day', date('d', $timestamp));
		$pubDate->appendChild($day);

		$month = $document->createElement('month', date('m', $timestamp));
		$pubDate->appendChild($month);

		$year = $document->createElement('year', date('Y', $timestamp));
		$pubDate->appendChild($year);

		$articleMeta->item(0)->appendChild($pubDate);

		// Add page numbers if provided
		if ($firstPage) {
			$fpageNodes = $xpath->query("//article/front/article-meta/fpage");
			foreach ($fpageNodes as $node) {
				$node->parentNode->removeChild($node);
			}
			$fpage = $document->createElement('fpage', htmlspecialchars($firstPage));
			$articleMeta->item(0)->appendChild($fpage);
		}

		if ($lastPage) {
			$lpageNodes = $xpath->query("//article/front/article-meta/lpage");
			foreach ($lpageNodes as $node) {
				$node->parentNode->removeChild($node);
			}
			$lpage = $document->createElement('lpage', htmlspecialchars($lastPage));
			$articleMeta->item(0)->appendChild($lpage);
		}
	}

	/**
	 * Add article publication history
	 * @param DOMDocument $document
	 * @param $submission Submission
	 * @param $datePublished string|null
	 * @return void
	 */
	public static function addArticleHistory(DOMDocument $document, Submission $submission, $datePublished = null): void
	{
		$xpath = new DOMXpath($document);

		// Remove existing history
		$history = $xpath->query("//article/front/article-meta/history");
		foreach ($history as $item) {
			$item->parentNode->removeChild($item);
		}

		$historyElement = $document->createElement('history');

		// Add received date (submission date)
		$dateReceived = $submission->getData('dateSubmitted');
		if ($dateReceived) {
			$dateReceived = self::createDate($document, $dateReceived, 'received');
			$historyElement->appendChild($dateReceived);
		}

		// Add accepted date
		$editDecisionDao = DAORegistry::getDAO('EditDecisionDAO');
		$dateAccepted = null;
		$decisions = $editDecisionDao->getEditorDecisions($submission->getId());
		foreach ($decisions as $decision) {
			if ($decision['stageId'] == WORKFLOW_STAGE_ID_EXTERNAL_REVIEW &&
			    $decision['decision'] == SUBMISSION_EDITOR_DECISION_ACCEPT) {
				$dateAccepted = $decision['dateDecided'];
				break;
			}
		}

		if ($dateAccepted) {
			$historyElement->appendChild(self::createDate($document, $dateAccepted, 'accepted'));
		}

		// Add published date
		if ($datePublished) {
			$historyElement->appendChild(self::createDate($document, $datePublished, 'epub'));
		}

		// Add history to article-meta
		$articleMeta = $xpath->query("//article/front/article-meta");
		if ($articleMeta && count($historyElement->childNodes) > 0) {
			$articleMeta->item(0)->appendChild($historyElement);
		}
	}

	/**
	 * Add article license/permissions
	 * @param DOMDocument $document
	 * @param $context Journal/Context
	 * @param $copyrightYear string|null
	 * @return void
	 */
	public static function addLicense(DOMDocument $document, $context, $copyrightYear = null): void
	{
		$xpath = new DOMXpath($document);

		// Remove existing permissions
		$permissions = $xpath->query("//article/front/article-meta/permissions");
		foreach ($permissions as $permission) {
			$permission->parentNode->removeChild($permission);
		}

		$articleMeta = $xpath->query("//article/front/article-meta");
		$licenseUrl = $context->getData('licenseUrl');

		if (count($articleMeta) > 0 && $licenseUrl) {
			// Parse Creative Commons license URL
			PKPString::regexp_match_get('/http[s]?:(www\.)?\/\/creativecommons.org\/licenses\/([a-z]+(-[a-z]+)*)\/(\d+\.\d+)\/*([a-z]*).*/i', $licenseUrl, $matches);

			if (count($matches) >= 5 && $matches[2] && $matches[4]) {
				if (!$copyrightYear) {
					$copyrightYear = date('Y');
				}

				$permissionNode = $document->createElement('permissions');

				// Add copyright statement
				$copyrightStatement = $document->createElement('copyright-statement',
					'© ' . htmlspecialchars($copyrightYear) . ' The Author(s)');
				$permissionNode->appendChild($copyrightStatement);

				// Add copyright year
				$copyrightYearNode = $document->createElement('copyright-year', htmlspecialchars($copyrightYear));
				$permissionNode->appendChild($copyrightYearNode);

				// Add license
				$licenseNode = $document->createElement('license');
				$licenseNode->setAttribute('license-type', 'open-access');
				// Use setAttributeNS for proper namespace handling
				$licenseNode->setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', htmlspecialchars($licenseUrl));
				$licenseNode->setAttribute('xml:lang', 'en');

				$licensePNode = $document->createElement('license-p');
				$licenseText = "This is an open-access article distributed under the terms of the Creative Commons " .
				               strtoupper($matches[2]) . " License " . $matches[4] . ", which permits unrestricted use, " .
				               "distribution, and reproduction in any medium, provided the original author and source are credited.";
				$licensePTextNode = $document->createTextNode($licenseText);
				$licensePNode->appendChild($licensePTextNode);

				$licenseNode->appendChild($licensePNode);
				$permissionNode->appendChild($licenseNode);

				$articleMeta[0]->appendChild($permissionNode);
			}
		}
	}

	/**
	 * Add DOI to article
	 * @param DOMDocument $document
	 * @param $publication Publication
	 * @return void
	 */
	public static function addDOI(DOMDocument $document, $publication): void
	{
		$doi = $publication->getData('pub-id::doi');
		if (!$doi) return;

		$xpath = new DOMXpath($document);

		// Check if DOI already exists
		$existingDoi = $xpath->query("//article/front/article-meta/article-id[@pub-id-type='doi']");
		if ($existingDoi->length > 0) {
			// Update existing DOI
			$existingDoi->item(0)->nodeValue = htmlspecialchars($doi);
		} else {
			// Add new DOI
			$articleMeta = $xpath->query("//article/front/article-meta");
			if ($articleMeta->length > 0) {
				$articleId = $document->createElement('article-id', htmlspecialchars($doi));
				$articleId->setAttribute('pub-id-type', 'doi');

				// Insert at the beginning of article-meta
				$firstChild = $articleMeta->item(0)->firstChild;
				if ($firstChild) {
					$articleMeta->item(0)->insertBefore($articleId, $firstChild);
				} else {
					$articleMeta->item(0)->appendChild($articleId);
				}
			}
		}
	}

	/**
	 * Add article title and subtitle
	 * @param DOMDocument $document
	 * @param $publication Publication
	 * @return void
	 */
	public static function addArticleTitle(DOMDocument $document, $publication): void
	{
		$xpath = new DOMXpath($document);
		$articleMeta = $xpath->query("//article/front/article-meta");
		if ($articleMeta->length == 0) return;

		// Remove existing title-group
		$existingTitleGroups = $xpath->query("//article/front/article-meta/title-group");
		foreach ($existingTitleGroups as $group) {
			$group->parentNode->removeChild($group);
		}

		// Create title-group
		$titleGroup = $document->createElement('title-group');

		// Add article title
		$title = $publication->getLocalizedData('title');
		if ($title) {
			$articleTitle = $document->createElement('article-title', htmlspecialchars(strip_tags($title)));
			$titleGroup->appendChild($articleTitle);
		}

		// Add subtitle if available
		$subtitle = $publication->getLocalizedData('subtitle');
		if ($subtitle) {
			$articleSubtitle = $document->createElement('subtitle', htmlspecialchars(strip_tags($subtitle)));
			$titleGroup->appendChild($articleSubtitle);
		}

		// Insert title-group at the beginning of article-meta
		$articleMetaNode = $articleMeta->item(0);
		if ($articleMetaNode->firstChild) {
			$articleMetaNode->insertBefore($titleGroup, $articleMetaNode->firstChild);
		} else {
			$articleMetaNode->appendChild($titleGroup);
		}
	}

	/**
	 * Add authors and contributors with affiliations
	 * @param DOMDocument $document
	 * @param $publication Publication
	 * @return void
	 */
	public static function addAuthors(DOMDocument $document, $publication): void
	{
		$authors = $publication->getData('authors');
		if (empty($authors)) return;

		$xpath = new DOMXpath($document);

		// Remove existing contrib-group
		$existingContribGroups = $xpath->query("//article/front/article-meta/contrib-group");
		foreach ($existingContribGroups as $group) {
			$group->parentNode->removeChild($group);
		}

		// Remove existing aff elements
		$existingAffs = $xpath->query("//article/front/article-meta/aff");
		foreach ($existingAffs as $aff) {
			$aff->parentNode->removeChild($aff);
		}

		$articleMeta = $xpath->query("//article/front/article-meta");
		if ($articleMeta->length == 0) return;

		// Create contrib-group
		$contribGroup = $document->createElement('contrib-group');

		// Track affiliations to avoid duplicates
		// Store as array of [affiliation => [text, country]]
		$affiliations = [];
		$affCounter = 1;

		foreach ($authors as $author) {
			$contrib = $document->createElement('contrib');
			$contrib->setAttribute('contrib-type', 'author');

			// Add ORCID if available
			$orcid = $author->getOrcid();
			if ($orcid) {
				$contribId = $document->createElement('contrib-id', htmlspecialchars($orcid));
				$contribId->setAttribute('contrib-id-type', 'orcid');
				$contrib->appendChild($contribId);
			}

			// Add name
			$name = $document->createElement('name');

			$familyName = $author->getLocalizedFamilyName();
			if ($familyName) {
				$surname = $document->createElement('surname', htmlspecialchars($familyName));
				$name->appendChild($surname);
			}

			$givenName = $author->getLocalizedGivenName();
			if ($givenName) {
				$givenNames = $document->createElement('given-names', htmlspecialchars($givenName));
				$name->appendChild($givenNames);
			}

			$contrib->appendChild($name);

			// Add email if available
			$email = $author->getEmail();
			if ($email) {
				$emailElement = $document->createElement('email', htmlspecialchars($email));
				$contrib->appendChild($emailElement);
			}

			// Add affiliation reference
			$affiliation = $author->getLocalizedAffiliation();
			$country = $author->getCountryLocalized();

			if ($affiliation) {
				// Create unique key for affiliation+country combination
				$affKey = null;
				foreach ($affiliations as $id => $affData) {
					if ($affData['text'] === $affiliation && $affData['country'] === $country) {
						$affKey = $id;
						break;
					}
				}

				if ($affKey === null) {
					// New affiliation
					$affiliations[$affCounter] = [
						'text' => $affiliation,
						'country' => $country
					];
					$affKey = $affCounter;
					$affCounter++;
				}

				$xref = $document->createElement('xref');
				$xref->setAttribute('ref-type', 'aff');
				$xref->setAttribute('rid', 'aff' . $affKey);
				$xref->nodeValue = $affKey;
				$contrib->appendChild($xref);
			}

			// Mark corresponding author if applicable
			if ($author->getPrimaryContact()) {
				$contrib->setAttribute('corresp', 'yes');
			}

			$contribGroup->appendChild($contrib);
		}

		// Insert contrib-group into article-meta
		$titleGroup = $xpath->query("//article/front/article-meta/title-group");
		if ($titleGroup->length > 0) {
			// Insert after title-group
			$nextSibling = $titleGroup->item(0)->nextSibling;
			if ($nextSibling) {
				$articleMeta->item(0)->insertBefore($contribGroup, $nextSibling);
			} else {
				$articleMeta->item(0)->appendChild($contribGroup);
			}
		} else {
			// Just append
			$articleMeta->item(0)->appendChild($contribGroup);
		}

		// Add affiliation elements with structured data
		foreach ($affiliations as $affId => $affData) {
			$affElement = $document->createElement('aff');
			$affElement->setAttribute('id', 'aff' . $affId);

			$label = $document->createElement('label', $affId);
			$affElement->appendChild($label);

			// Add institution element with affiliation text
			$institution = $document->createElement('institution', htmlspecialchars($affData['text']));
			$affElement->appendChild($institution);

			// Add country if available
			if (!empty($affData['country'])) {
				$countryElement = $document->createElement('country', htmlspecialchars($affData['country']));
				$affElement->appendChild($countryElement);
			}

			$articleMeta->item(0)->appendChild($affElement);
		}
	}

	/**
	 * Add abstract to JATS XML
	 * @param DOMDocument $document
	 * @param $publication Publication
	 * @return void
	 */
	public static function addAbstract(DOMDocument $document, $publication): void
	{
		$abstract = $publication->getLocalizedData('abstract');
		if (empty($abstract)) return;

		$xpath = new DOMXpath($document);

		// Remove existing abstract
		$existingAbstracts = $xpath->query("//article/front/article-meta/abstract");
		foreach ($existingAbstracts as $abs) {
			$abs->parentNode->removeChild($abs);
		}

		$articleMeta = $xpath->query("//article/front/article-meta");
		if ($articleMeta->length == 0) return;

		// Create abstract element
		$abstractElement = $document->createElement('abstract');

		// Strip HTML tags and convert to plain text, then wrap in <p>
		$abstractText = strip_tags($abstract);
		$p = $document->createElement('p');
		$p->appendChild($document->createTextNode($abstractText));
		$abstractElement->appendChild($p);

		// Insert abstract after contrib-group or title-group
		$contribGroup = $xpath->query("//article/front/article-meta/contrib-group");
		if ($contribGroup->length > 0) {
			$nextSibling = $contribGroup->item($contribGroup->length - 1)->nextSibling;
			if ($nextSibling) {
				$articleMeta->item(0)->insertBefore($abstractElement, $nextSibling);
			} else {
				$articleMeta->item(0)->appendChild($abstractElement);
			}
		} else {
			$articleMeta->item(0)->appendChild($abstractElement);
		}
	}

	/**
	 * Add keywords to JATS XML
	 * @param DOMDocument $document
	 * @param $publication Publication
	 * @return void
	 */
	public static function addKeywords(DOMDocument $document, $publication): void
	{
		// Get keywords from submissionKeyword
		$keywords = $publication->getData('keywords');
		if (empty($keywords)) return;

		$xpath = new DOMXpath($document);

		// Remove existing kwd-group
		$existingKwdGroups = $xpath->query("//article/front/article-meta/kwd-group");
		foreach ($existingKwdGroups as $group) {
			$group->parentNode->removeChild($group);
		}

		$articleMeta = $xpath->query("//article/front/article-meta");
		if ($articleMeta->length == 0) return;

		// Keywords might be in different locales
		foreach ($keywords as $locale => $keywordArray) {
			if (empty($keywordArray)) continue;

			$kwdGroup = $document->createElement('kwd-group');
			$kwdGroup->setAttribute('kwd-group-type', 'author');

			foreach ($keywordArray as $keyword) {
				if (!empty($keyword)) {
					$kwd = $document->createElement('kwd', htmlspecialchars($keyword));
					$kwdGroup->appendChild($kwd);
				}
			}

			if ($kwdGroup->hasChildNodes()) {
				$articleMeta->item(0)->appendChild($kwdGroup);
			}
		}
	}

	/**
	 * Add article categories/subjects
	 * @param DOMDocument $document
	 * @param $publication Publication
	 * @return void
	 */
	public static function addCategories(DOMDocument $document, $publication): void
	{
		$subjects = $publication->getData('subjects');
		$disciplines = $publication->getData('disciplines');

		if (empty($subjects) && empty($disciplines)) return;

		$xpath = new DOMXpath($document);

		// Remove existing article-categories
		$existingCategories = $xpath->query("//article/front/article-meta/article-categories");
		foreach ($existingCategories as $cat) {
			$cat->parentNode->removeChild($cat);
		}

		$articleMeta = $xpath->query("//article/front/article-meta");
		if ($articleMeta->length == 0) return;

		$articleCategories = $document->createElement('article-categories');

		// Add subjects
		if (!empty($subjects)) {
			$subjGroup = $document->createElement('subj-group');
			$subjGroup->setAttribute('subj-group-type', 'heading');

			foreach ($subjects as $locale => $subjectArray) {
				if (!empty($subjectArray)) {
					foreach ($subjectArray as $subject) {
						if (!empty($subject)) {
							$subjectElement = $document->createElement('subject', htmlspecialchars($subject));
							$subjGroup->appendChild($subjectElement);
						}
					}
				}
			}

			if ($subjGroup->hasChildNodes()) {
				$articleCategories->appendChild($subjGroup);
			}
		}

		// Add disciplines
		if (!empty($disciplines)) {
			$subjGroup = $document->createElement('subj-group');
			$subjGroup->setAttribute('subj-group-type', 'discipline');

			foreach ($disciplines as $locale => $disciplineArray) {
				if (!empty($disciplineArray)) {
					foreach ($disciplineArray as $discipline) {
						if (!empty($discipline)) {
							$subjectElement = $document->createElement('subject', htmlspecialchars($discipline));
							$subjGroup->appendChild($subjectElement);
						}
					}
				}
			}

			if ($subjGroup->hasChildNodes()) {
				$articleCategories->appendChild($subjGroup);
			}
		}

		if ($articleCategories->hasChildNodes()) {
			// Insert at the beginning of article-meta
			$firstChild = $articleMeta->item(0)->firstChild;
			if ($firstChild) {
				$articleMeta->item(0)->insertBefore($articleCategories, $firstChild);
			} else {
				$articleMeta->item(0)->appendChild($articleCategories);
			}
		}
	}

	/**
	 * Add copyright holder
	 * @param DOMDocument $document
	 * @param $publication Publication
	 * @return void
	 */
	public static function addCopyrightHolder(DOMDocument $document, $publication): void
	{
		$copyrightHolder = $publication->getLocalizedData('copyrightHolder');
		if (empty($copyrightHolder)) return;

		$xpath = new DOMXpath($document);
		$permissions = $xpath->query("//article/front/article-meta/permissions");

		if ($permissions->length > 0) {
			// Check if copyright-holder already exists
			$existingHolder = $xpath->query("//article/front/article-meta/permissions/copyright-holder");
			foreach ($existingHolder as $holder) {
				$holder->parentNode->removeChild($holder);
			}

			// Add copyright holder after copyright-year
			$copyrightYear = $xpath->query("//article/front/article-meta/permissions/copyright-year");
			$holderElement = $document->createElement('copyright-holder', htmlspecialchars($copyrightHolder));

			if ($copyrightYear->length > 0) {
				$nextSibling = $copyrightYear->item(0)->nextSibling;
				if ($nextSibling) {
					$permissions->item(0)->insertBefore($holderElement, $nextSibling);
				} else {
					$permissions->item(0)->appendChild($holderElement);
				}
			} else {
				$permissions->item(0)->appendChild($holderElement);
			}
		}
	}

	/**
	 * Create a date element
	 * @param DOMDocument $document
	 * @param string $dateAndTime
	 * @param string|null $type
	 * @return DOMElement
	 */
	private static function createDate(DOMDocument $document, string $dateAndTime, $type = null): DOMElement
	{
		$timestamp = strtotime($dateAndTime);
		$date = $document->createElement('date');

		if ($type) {
			$date->setAttribute('date-type', $type);
		}

		$date->setAttribute('iso-8601-date', date('Y-m-d', $timestamp));

		$day = $document->createElement('day', date('d', $timestamp));
		$date->appendChild($day);

		$month = $document->createElement('month', date('m', $timestamp));
		$date->appendChild($month);

		$year = $document->createElement('year', date('Y', $timestamp));
		$date->appendChild($year);

		return $date;
	}
}
