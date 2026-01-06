# Debugging the Metadata Update Feature

## How to Check if Metadata is Being Added

### 1. Check PHP Error Logs

The implementation includes extensive logging. Check your PHP error log for messages like:

```
Metadata form data: Array (...)
Metadata options received: Array (...)
Adding journal metadata for context: ...
Adding publication date: ...
Metadata XML saved to: /tmp/...
```

**Find your error log:**
```bash
# Common locations:
tail -f /var/log/apache2/error.log
tail -f /var/log/php-fpm/error.log
tail -f /var/log/nginx/error.log

# Or check php.ini for error_log setting:
php -i | grep error_log
```

### 2. Check the Conversion Log File

After conversion, a log file is attached as a dependent file to the converted XML. This log shows:
- Conversion settings used
- Metadata update settings selected
- Which metadata was added
- Success/warning messages

**To view:**
1. Download the converted XML file
2. Look for attached dependent file: `*_conversion_log.txt`
3. Open and review the log

### 3. Inspect the Generated XML

Download the converted XML file and check if metadata elements exist:

```xml
<!-- Should contain journal-meta -->
<journal-meta>
  <journal-id journal-id-type="publisher-id">...</journal-id>
  <journal-title-group>...</journal-title-group>
  <issn pub-type="epub">...</issn>
</journal-meta>

<!-- Should contain issue info -->
<volume>25</volume>
<issue>4</issue>

<!-- Should contain pub-date -->
<pub-date pub-type="epub" date-type="pub">
  <day>15</day>
  <month>03</month>
  <year>2024</year>
</pub-date>

<!-- Should contain history -->
<history>
  <date date-type="received">...</date>
  <date date-type="accepted">...</date>
</history>
```

## Common Issues and Solutions

### Issue 1: Form Not Submitting

**Symptom:** Modal closes but no conversion happens

**Check:**
1. Browser console for JavaScript errors
2. Network tab to see if POST request is sent
3. PHP error log for server-side errors

**Solution:**
- Clear browser cache
- Check that all required fields have `name` attributes
- Verify CSRF token is valid

### Issue 2: Metadata Not Added

**Symptom:** Conversion succeeds but metadata is missing

**Debug Steps:**

1. **Check if form data is received:**
```bash
tail -f /path/to/error.log | grep "Metadata form data"
```

Expected output:
```
Metadata form data: Array
(
    [updateJournalMeta] => 1
    [updateIssueMeta] => 1
    [updateArticleMeta] => 1
    ...
)
```

2. **Check if metadata options are passed to conversion:**
```bash
tail -f /path/to/error.log | grep "Metadata options received"
```

3. **Check individual metadata additions:**
```bash
tail -f /path/to/error.log | grep "Adding journal metadata"
tail -f /path/to/error.log | grep "Adding issue metadata"
tail -f /path/to/error.log | grep "Adding publication date"
```

4. **Verify XML was saved:**
```bash
tail -f /path/to/error.log | grep "Metadata XML saved"
```

### Issue 3: Only Some Metadata Added

**Possible Causes:**
1. **Missing data in OJS:**
   - Check if journal has ISSN configured
   - Check if article is assigned to an issue
   - Check if article has publication date
   - Check if article has DOI

2. **Checkboxes not checked:**
   - Verify which checkboxes were selected in the form

3. **Data validation errors:**
   - Check error log for warnings like "⚠ No publication date available"

### Issue 4: Journal Metadata Missing

**Check in OJS:**
1. Go to Settings → Journal → Masthead
2. Verify these fields are filled:
   - Journal Title
   - Journal Acronym
   - Online ISSN
   - Publisher

**Check in code:**
```bash
grep "Adding journal metadata" /path/to/error.log
```

### Issue 5: Issue Metadata Missing

**Check in OJS:**
1. Go to the article's publication tab
2. Verify article is assigned to an issue
3. Check issue settings:
   - Volume number
   - Issue number
   - Issue title

**Check in log file:**
Look for messages like:
```
⚠ Article not assigned to an issue
```
or
```
✓ Issue metadata added
```

## Manual Testing Steps

### Test 1: Basic Conversion with All Metadata

1. Upload an XML file to OJS workflow
2. Click "Create JATS XML"
3. Modal should appear with all checkboxes checked by default
4. Leave all checkboxes checked
5. Click "Continue"
6. Wait for conversion to complete
7. Download converted file
8. Verify all metadata sections exist

### Test 2: Selective Metadata

1. Click "Create JATS XML"
2. Uncheck "Issue Metadata"
3. Uncheck "DOI"
4. Click "Continue"
5. Verify converted file has journal and article metadata but NOT issue metadata or DOI

### Test 3: Custom Page Numbers

1. Click "Create JATS XML"
2. Enter "123" in First Page
3. Enter "145" in Last Page
4. Click "Continue"
5. Verify converted file contains:
```xml
<fpage>123</fpage>
<lpage>145</lpage>
```

### Test 4: Custom Publication Date

1. Click "Create JATS XML"
2. Change publication date to "2024-12-25"
3. Click "Continue"
4. Verify converted file contains:
```xml
<pub-date pub-type="epub" date-type="pub">
  <day>25</day>
  <month>12</month>
  <year>2024</year>
</pub-date>
```

## Enabling More Verbose Debugging

### Add Temporary Debug Output

Edit `/var/www/html/ojs-3_3/plugins/generic/xmlEditor/controllers/XmlEditorHandler.inc.php`:

```php
// After line where metadata is added, add:
error_log("XML after journal meta: " . $jatsDocument->saveXML());
```

This will log the entire XML after each metadata addition.

### Check DOMDocument Operations

Add debugging to `/var/www/html/ojs-3_3/plugins/generic/xmlEditor/classes/JATSMetadata.inc.php`:

```php
public static function addJournalMeta(DOMDocument $document, $context): void
{
    error_log("addJournalMeta called with context: " . $context->getId());

    // ... existing code ...

    error_log("Journal meta elements created: " . $journalMeta->childNodes->length);
}
```

## Verify Form Submission

Add to browser console after clicking "Continue":

```javascript
// Check form data being submitted
$('#jatsMetadataForm').on('submit', function(e) {
    console.log('Form data:', $(this).serialize());
});
```

## Quick Verification Script

Create this file: `/var/www/html/ojs-3_3/plugins/generic/xmlEditor/test_metadata.php`

```php
<?php
require_once('classes/JATSMetadata.inc.php');

$testXml = '<?xml version="1.0"?>
<article>
  <front>
    <article-meta>
      <title-group>
        <article-title>Test Article</article-title>
      </title-group>
    </article-meta>
  </front>
</article>';

$doc = new DOMDocument();
$doc->loadXML($testXml);

echo "Before adding pub-date:\n";
echo $doc->saveXML();

// Test adding publication date
JATSMetadata::addPubDate($doc, '2024-12-25', '10', '20');

echo "\nAfter adding pub-date:\n";
echo $doc->saveXML();
```

Run: `php test_metadata.php`

## Contact Information

If issues persist after following this guide:
1. Check the conversion log file attached to the converted XML
2. Review PHP error logs with timestamps matching the conversion time
3. Verify OJS has all required metadata configured
4. Ensure the article is published or has a publication date set
