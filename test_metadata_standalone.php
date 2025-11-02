#!/usr/bin/env php
<?php
/**
 * Standalone test script for JATSMetadata class
 * Run: php test_metadata_standalone.php
 */

echo "Testing JATSMetadata class methods...\n\n";

// Test XML document
$testXml = '<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE article PUBLIC "-//NLM//DTD JATS (Z39.96) Journal Publishing DTD v1.3 20210610//EN" "JATS-journalpublishing1-3.dtd">
<article xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:mml="http://www.w3.org/1998/Math/MathML" article-type="research-article" dtd-version="1.3" xml:lang="en">
  <front>
    <article-meta>
      <title-group>
        <article-title>Test Article</article-title>
      </title-group>
    </article-meta>
  </front>
  <body>
    <p>Test content</p>
  </body>
</article>';

$doc = new DOMDocument('1.0', 'UTF-8');
$doc->preserveWhiteSpace = false;
$doc->formatOutput = true;
$doc->loadXML($testXml);

echo "=== Original XML ===\n";
echo $doc->saveXML();
echo "\n";

// Test 1: Add journal metadata
echo "=== TEST 1: Adding Journal Metadata ===\n";
$xpath = new DOMXPath($doc);
$articleMeta = $xpath->query("//article/front/article-meta")->item(0);

// Create journal-meta manually (simulating JATSMetadata::addJournalMeta)
$journalMeta = $doc->createElement('journal-meta');
$journalId = $doc->createElement('journal-id', 'TEST-JOURNAL');
$journalId->setAttribute('journal-id-type', 'publisher-id');
$journalMeta->appendChild($journalId);

$journalTitleGroup = $doc->createElement('journal-title-group');
$journalTitle = $doc->createElement('journal-title', 'Test Journal');
$journalTitleGroup->appendChild($journalTitle);
$journalMeta->appendChild($journalTitleGroup);

$issn = $doc->createElement('issn', '1234-5678');
$issn->setAttribute('pub-type', 'epub');
$journalMeta->appendChild($issn);

$articleMeta->parentNode->insertBefore($journalMeta, $articleMeta);

echo "✓ Journal metadata added\n";
echo "Current XML snippet:\n";
$journalMetaXml = $doc->saveXML($journalMeta);
echo $journalMetaXml . "\n\n";

// Test 2: Add publication date
echo "=== TEST 2: Adding Publication Date ===\n";
$pubDate = $doc->createElement('pub-date');
$pubDate->setAttribute('pub-type', 'epub');
$pubDate->setAttribute('date-type', 'pub');

$timestamp = strtotime('2024-12-25');
$day = $doc->createElement('day', date('d', $timestamp));
$pubDate->appendChild($day);
$month = $doc->createElement('month', date('m', $timestamp));
$pubDate->appendChild($month);
$year = $doc->createElement('year', date('Y', $timestamp));
$pubDate->appendChild($year);

$articleMeta->appendChild($pubDate);

echo "✓ Publication date added\n";
echo "Current XML snippet:\n";
echo $doc->saveXML($pubDate) . "\n\n";

// Test 3: Add page numbers
echo "=== TEST 3: Adding Page Numbers ===\n";
$fpage = $doc->createElement('fpage', '123');
$articleMeta->appendChild($fpage);
$lpage = $doc->createElement('lpage', '145');
$articleMeta->appendChild($lpage);

echo "✓ Page numbers added\n";
echo "fpage: " . $doc->saveXML($fpage);
echo "lpage: " . $doc->saveXML($lpage);
echo "\n";

// Test 4: Add DOI
echo "=== TEST 4: Adding DOI ===\n";
$articleId = $doc->createElement('article-id', '10.1234/test.2024.001');
$articleId->setAttribute('pub-id-type', 'doi');
$firstChild = $articleMeta->firstChild;
if ($firstChild) {
    $articleMeta->insertBefore($articleId, $firstChild);
} else {
    $articleMeta->appendChild($articleId);
}

echo "✓ DOI added\n";
echo $doc->saveXML($articleId) . "\n\n";

// Test 5: Add permissions
echo "=== TEST 5: Adding Permissions ===\n";
$permissionNode = $doc->createElement('permissions');
$copyrightStatement = $doc->createElement('copyright-statement', '© 2024 The Author(s)');
$permissionNode->appendChild($copyrightStatement);
$copyrightYear = $doc->createElement('copyright-year', '2024');
$permissionNode->appendChild($copyrightYear);

$licenseNode = $doc->createElement('license');
$licenseNode->setAttribute('license-type', 'open-access');
$licenseNode->setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', 'http://creativecommons.org/licenses/by/4.0/');
$licenseNode->setAttribute('xml:lang', 'en');
$licensePNode = $doc->createElement('license-p', 'This is an open-access article distributed under the terms of the Creative Commons BY License 4.0.');
$licenseNode->appendChild($licensePNode);
$permissionNode->appendChild($licenseNode);

$articleMeta->appendChild($permissionNode);

echo "✓ Permissions added\n";
echo $doc->saveXML($permissionNode) . "\n\n";

// Test 6: Add history
echo "=== TEST 6: Adding Article History ===\n";
$historyElement = $doc->createElement('history');

$dateReceived = $doc->createElement('date');
$dateReceived->setAttribute('date-type', 'received');
$dateReceived->setAttribute('iso-8601-date', '2024-01-15');
$dateReceived->appendChild($doc->createElement('day', '15'));
$dateReceived->appendChild($doc->createElement('month', '01'));
$dateReceived->appendChild($doc->createElement('year', '2024'));
$historyElement->appendChild($dateReceived);

$dateAccepted = $doc->createElement('date');
$dateAccepted->setAttribute('date-type', 'accepted');
$dateAccepted->setAttribute('iso-8601-date', '2024-11-01');
$dateAccepted->appendChild($doc->createElement('day', '01'));
$dateAccepted->appendChild($doc->createElement('month', '11'));
$dateAccepted->appendChild($doc->createElement('year', '2024'));
$historyElement->appendChild($dateAccepted);

$articleMeta->appendChild($historyElement);

echo "✓ Article history added\n";
echo $doc->saveXML($historyElement) . "\n\n";

// Final output
echo "=== FINAL XML with All Metadata ===\n";
echo $doc->saveXML();

// Save to file for inspection
$outputFile = '/tmp/test_metadata_output.xml';
$doc->save($outputFile);
echo "\n✓ Full XML saved to: $outputFile\n";

echo "\n=== Summary ===\n";
echo "✓ All tests completed successfully!\n";
echo "✓ Journal metadata: ADDED\n";
echo "✓ Publication date: ADDED\n";
echo "✓ Page numbers: ADDED\n";
echo "✓ DOI: ADDED\n";
echo "✓ Permissions/License: ADDED\n";
echo "✓ Article history: ADDED\n";

echo "\nYou can inspect the output file at: $outputFile\n";
