#!/usr/bin/env php
<?php
/**
 * Test script to check OJS metadata availability
 * Run from command line: php test_ojs_metadata.php
 */

// Bootstrap OJS
define('INDEX_FILE_LOCATION', '/var/www/html/ojs-3_3/index.php');
require_once('/var/www/html/ojs-3_3/lib/pkp/includes/bootstrap.inc.php');

$application = PKPApplication::get();
$request = $application->getRequest();

echo "=== OJS Metadata Extraction Test ===\n\n";

// Get all contexts (journals)
$contextDao = Application::getContextDAO();
$contexts = $contextDao->getAll();

$contextCount = 0;
while ($context = $contexts->next()) {
    $contextCount++;
    if ($contextCount == 1) {
        echo "Processing journals...\n\n";
    }
    echo "==========================================\n";
    echo "JOURNAL: " . $context->getLocalizedName() . "\n";
    echo "==========================================\n\n";

    echo "--- Journal Metadata ---\n";
    echo "ID: " . $context->getId() . "\n";
    echo "Path: " . $context->getPath() . "\n";
    echo "Name (localized): " . ($context->getLocalizedName() ?: 'NOT SET') . "\n";
    echo "Acronym (localized): " . ($context->getLocalizedAcronym() ?: 'NOT SET') . "\n";
    echo "Online ISSN: " . ($context->getData('onlineIssn') ?: 'NOT SET') . "\n";
    echo "Print ISSN: " . ($context->getData('printIssn') ?: 'NOT SET') . "\n";
    echo "Publisher: " . ($context->getData('publisherInstitution') ?: 'NOT SET') . "\n";
    echo "License URL: " . ($context->getData('licenseUrl') ?: 'NOT SET') . "\n";
    echo "\n";

    // Get first submission for this context
    $submissionDao = DAORegistry::getDAO('SubmissionDAO');
    $submissions = $submissionDao->getByContextId($context->getId());

    $submission = $submissions->next();
    if ($submission) {

        echo "--- First Article in Journal ---\n";
        echo "Submission ID: " . $submission->getId() . "\n";
        echo "Title: " . $submission->getLocalizedTitle() . "\n";
        echo "Date Submitted: " . ($submission->getData('dateSubmitted') ?: 'NOT SET') . "\n";
        echo "\n";

        // Get publication
        $publication = $submission->getCurrentPublication();
        if ($publication) {
            echo "--- Publication Metadata ---\n";
            echo "Publication ID: " . $publication->getId() . "\n";
            echo "Date Published: " . ($publication->getData('datePublished') ?: 'NOT SET') . "\n";
            echo "Copyright Year: " . ($publication->getData('copyrightYear') ?: 'NOT SET') . "\n";
            echo "DOI: " . ($publication->getData('pub-id::doi') ?: 'NOT SET') . "\n";
            echo "Issue ID: " . ($publication->getData('issueId') ?: 'NOT SET') . "\n";
            echo "\n";

            // Get issue if assigned
            $issueId = $publication->getData('issueId');
            if ($issueId) {
                $issueDao = DAORegistry::getDAO('IssueDAO');
                $issue = $issueDao->getById($issueId);

                if ($issue) {
                    echo "--- Issue Metadata ---\n";
                    echo "Issue ID: " . $issue->getId() . "\n";
                    echo "Volume: " . ($issue->getVolume() ?: 'NOT SET') . "\n";
                    echo "Number: " . ($issue->getNumber() ?: 'NOT SET') . "\n";
                    echo "Title: " . ($issue->getLocalizedTitle() ?: 'NOT SET') . "\n";
                    echo "Year: " . $issue->getYear() . "\n";
                    echo "Published: " . ($issue->getPublished() ? 'YES' : 'NO') . "\n";
                    echo "Date Published: " . ($issue->getDatePublished() ?: 'NOT SET') . "\n";
                    echo "\n";
                } else {
                    echo "⚠ Issue ID $issueId exists but issue not found in database\n\n";
                }
            } else {
                echo "⚠ Article not assigned to an issue\n\n";
            }

            // Check editorial decisions
            echo "--- Editorial History ---\n";
            $editDecisionDao = DAORegistry::getDAO('EditDecisionDAO');
            $decisions = $editDecisionDao->getEditorDecisions($submission->getId());

            if (!empty($decisions)) {
                echo "Found " . count($decisions) . " editorial decision(s)\n";
                foreach ($decisions as $decision) {
                    echo "  - Stage: " . $decision['stageId'];
                    echo ", Decision: " . $decision['decision'];
                    echo ", Date: " . $decision['dateDecided'] . "\n";
                }
            } else {
                echo "No editorial decisions found\n";
            }
            echo "\n";

        } else {
            echo "⚠ No publication found for submission\n\n";
        }

        // Test metadata extraction
        echo "--- Testing Metadata Extraction ---\n";

        require_once(__DIR__ . '/classes/JATSMetadata.inc.php');

        $testDoc = new DOMDocument('1.0', 'UTF-8');
        $testDoc->loadXML('<?xml version="1.0"?>
<article xmlns:xlink="http://www.w3.org/1999/xlink">
  <front>
    <article-meta>
      <title-group>
        <article-title>Test</article-title>
      </title-group>
    </article-meta>
  </front>
</article>');

        echo "Testing JATSMetadata::addJournalMeta()...\n";
        try {
            JATSMetadata::addJournalMeta($testDoc, $context);
            $xpath = new DOMXPath($testDoc);
            $journalMeta = $xpath->query("//article/front/journal-meta");
            if ($journalMeta->length > 0) {
                echo "✓ Journal metadata added successfully\n";
                echo $testDoc->saveXML($journalMeta->item(0)) . "\n";
            } else {
                echo "✗ Journal metadata NOT added\n";
            }
        } catch (Exception $e) {
            echo "✗ Error: " . $e->getMessage() . "\n";
        }

        if ($publication && $publication->getData('datePublished')) {
            echo "\nTesting JATSMetadata::addPubDate()...\n";
            try {
                JATSMetadata::addPubDate($testDoc, $publication->getData('datePublished'), '10', '20');
                $xpath = new DOMXPath($testDoc);
                $pubDate = $xpath->query("//article/front/article-meta/pub-date");
                if ($pubDate->length > 0) {
                    echo "✓ Publication date added successfully\n";
                    echo $testDoc->saveXML($pubDate->item(0)) . "\n";
                } else {
                    echo "✗ Publication date NOT added\n";
                }
            } catch (Exception $e) {
                echo "✗ Error: " . $e->getMessage() . "\n";
            }
        }

        if ($publication && $publication->getData('pub-id::doi')) {
            echo "\nTesting JATSMetadata::addDOI()...\n";
            try {
                JATSMetadata::addDOI($testDoc, $publication);
                $xpath = new DOMXPath($testDoc);
                $doi = $xpath->query("//article/front/article-meta/article-id[@pub-id-type='doi']");
                if ($doi->length > 0) {
                    echo "✓ DOI added successfully\n";
                    echo $testDoc->saveXML($doi->item(0)) . "\n";
                } else {
                    echo "✗ DOI NOT added\n";
                }
            } catch (Exception $e) {
                echo "✗ Error: " . $e->getMessage() . "\n";
            }
        }

    } else {
        echo "⚠ No submissions found in this journal\n\n";
    }

    echo "\n";
}

echo "=== Test Complete ===\n";
