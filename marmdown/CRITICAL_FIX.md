# CRITICAL FIX - Form Submission Issue

## Problem Found

The metadata form was posting to the **wrong endpoint**, causing metadata options to never be processed!

### What Was Wrong

**Form action was:**
```smarty
<form action="{url op="convertJatsToJatsWithMetadata" ...}">
```

**Form processing was in:**
```php
public function metadataForm($args, $request) {
    if ($request->getUserVar('save')) {
        // Process form and call convertJatsToJatsWithMetadata
    }
}
```

**Result:** Form posted directly to conversion function without processing the metadata selections!

---

## Fix Applied

### 1. Fixed Form Action

**Changed in `templates/metadataForm.tpl`:**

```smarty
<!-- OLD - WRONG -->
<form action="{url op="convertJatsToJatsWithMetadata" ...}">

<!-- NEW - CORRECT -->
<form action="{url op="metadataForm" ...}">
    <input type="hidden" name="save" value="1"/>
```

### 2. Added Extensive Debugging

**Added to `controllers/XmlEditorHandler.inc.php`:**

```php
if ($request->getUserVar('save')) {
    error_log("=== FORM SUBMISSION DETECTED ===");
    error_log("Raw POST data: " . print_r($_POST, true));

    $form->readInputData();

    // Show what each field contains
    error_log("updateJournalMeta: " . ($form->getData('updateJournalMeta') ?: 'NOT SET'));
    error_log("updateIssueMeta: " . ($form->getData('updateIssueMeta') ?: 'NOT SET'));
    // ... etc

    $formData = $form->execute();
    error_log("Metadata form data: " . print_r($formData, true));

    // Now call conversion with formData
    $result = $this->convertJatsToJatsWithMetadata($args, $request, $formData);
}
```

---

## How to Verify the Fix

### 1. Test the Form

1. Go to OJS workflow
2. Click "Create JATS XML" on an XML file
3. Modal appears with checkboxes
4. Keep checkboxes checked (default)
5. Click "Continue"

### 2. Check PHP Error Log

You should now see:

```
=== FORM SUBMISSION DETECTED ===
Raw POST data: Array
(
    [updateJournalMeta] => 1
    [updateIssueMeta] => 1
    [updateArticleMeta] => 1
    [updatePubDate] => 1
    [updateHistory] => 1
    [updateLicense] => 1
    [updateDOI] => 1
    [firstPage] =>
    [lastPage] =>
    [datePublished] => 2024-12-25
    [save] => 1
)

Form data after readInputData:
  updateJournalMeta: 1
  updateIssueMeta: 1
  updateArticleMeta: 1
  updatePubDate: 1
  firstPage: NOT SET
  datePublished: 2024-12-25

=== Metadata form data returned by execute(): ===
Array
(
    [updateJournalMeta] => 1
    [updateIssueMeta] => 1
    [updateArticleMeta] => 1
    [updatePubDate] => 1
    [updateHistory] => 1
    [updateLicense] => 1
    [updateDOI] => 1
    [firstPage] =>
    [lastPage] =>
    [datePublished] => 2024-12-25
)

Metadata options received: Array
(
    [updateJournalMeta] => 1
    [updateIssueMeta] => 1
    ...
)

JOURNAL DATA: Name=Test Journal, ISSN=1234-5678...
SUCCESS: Journal metadata added
SUCCESS: Publication date added
...
```

### 3. Check Conversion Log

The log file (attached to converted XML) should show:

```
Metadata Update Settings:
- Update Journal Metadata: Yes
- Update Issue Metadata: Yes
- Update Article Metadata: Yes
...

--- Journal Data Available ---
Journal Name: Test Journal
...

Adding journal metadata...
✓ Journal metadata added
```

### 4. Verify XML Has Metadata

Open the converted XML file:

```xml
<front>
  <journal-meta>
    <journal-id journal-id-type="publisher-id">...</journal-id>
    <issn pub-type="epub">...</issn>
  </journal-meta>

  <article-meta>
    <pub-date pub-type="epub" date-type="pub">
      <day>25</day>
      <month>12</month>
      <year>2024</year>
    </pub-date>
  </article-meta>
</front>
```

---

## What Should NOT Appear Anymore

❌ **You should NOT see:**
```
No metadata options provided - skipping metadata update
```

✅ **Instead you should see:**
```
Adding OJS metadata to JATS XML...
✓ Journal metadata added
✓ Publication date added
✓ Metadata processing completed!
```

---

## If Still Not Working

### Step 1: Clear Cache

```bash
rm -rf /var/www/html/ojs-3_3/cache/*
```

### Step 2: Check Form Template

Verify the file `/var/www/html/ojs-3_3/plugins/generic/xmlEditor/templates/metadataForm.tpl` contains:

```smarty
<form class="pkp_form" id="jatsMetadataForm" method="post" action="{url op="metadataForm" submissionId=$submissionId stageId=$stageId submissionFileId=$submissionFileId}">
    {csrf}
    <input type="hidden" name="save" value="1"/>
```

### Step 3: Check Browser Console

Open browser DevTools (F12) → Network tab:
- Submit the form
- Look for POST request to `metadataForm`
- Check "Payload" or "Form Data" to see if checkboxes are included

### Step 4: Verify Checkbox Names

In the form template, each checkbox should have BOTH `id` and `name`:

```smarty
{fbvElement type="checkbox" id="updateJournalMeta" name="updateJournalMeta" ...}
```

### Step 5: Check PHP Error Log Location

Find your error log:

```bash
php -i | grep error_log

# Common locations:
tail -f /var/log/apache2/error.log
tail -f /var/log/php-fpm/error.log
tail -f /var/log/httpd/error_log
```

---

## Expected Flow After Fix

```
1. User clicks "Create JATS XML"
   ↓
2. Modal opens → GET metadataForm
   ↓
3. User fills form, clicks "Continue"
   ↓
4. Form POSTs to metadataForm with save=1
   ↓
5. Handler processes form:
   - Reads input data
   - Validates form
   - Executes form (returns array)
   - Logs form data
   ↓
6. Handler calls convertJatsToJatsWithMetadata(formData)
   ↓
7. Conversion runs with metadata options
   ↓
8. Metadata added to XML
   ↓
9. Success! Modal closes, page refreshes
```

---

## Debugging Commands

### View Recent Errors
```bash
tail -100 /var/log/apache2/error.log | grep -A 5 "FORM SUBMISSION"
```

### Watch Live
```bash
tail -f /var/log/apache2/error.log | grep -i "metadata\|form submission\|success"
```

### Check if Form Template Updated
```bash
grep "op=\"metadataForm\"" /var/www/html/ojs-3_3/plugins/generic/xmlEditor/templates/metadataForm.tpl
```

Should output:
```
<form class="pkp_form" id="jatsMetadataForm" method="post" action="{url op="metadataForm" submissionId=$submissionId stageId=$stageId submissionFileId=$submissionFileId}">
```

---

## Summary

**The Issue:** Form posted to wrong endpoint, bypassing form processing

**The Fix:**
- Changed form action from `convertJatsToJatsWithMetadata` to `metadataForm`
- Added hidden field `save=1`
- Added extensive debugging

**The Result:** Form data now properly processed and passed to conversion function

**Verify It Works:** Check PHP error log for "FORM SUBMISSION DETECTED" and form data array

---

## File Changes

| File | Change |
|------|--------|
| `templates/metadataForm.tpl` | Changed form action, added save field |
| `controllers/XmlEditorHandler.inc.php` | Added debugging in metadataForm method |

**All files verified:** ✅ No syntax errors

---

**This fix should resolve the "No metadata options provided" issue!**

Test it now and check the PHP error log to see the form data being processed. 🎯
