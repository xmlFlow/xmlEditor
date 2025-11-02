# Metadata Update Feature - Fixes Applied

## Issue
The metadata was not being added to JATS XML files during conversion.

## Root Causes Identified

### 1. Missing `name` Attributes in Form Checkboxes
**Problem:** The checkboxes in the metadata form only had `id` attributes but no `name` attributes. In HTML forms, the `name` attribute is required for form data to be submitted to the server.

**Fix Applied:** Added `name` attributes to all checkbox elements in `templates/metadataForm.tpl`

**Before:**
```smarty
{fbvElement type="checkbox" id="updateJournalMeta" checked=true label="..."}
```

**After:**
```smarty
{fbvElement type="checkbox" id="updateJournalMeta" name="updateJournalMeta" checked=true label="..."}
```

### 2. Namespace Handling for xlink:href
**Problem:** The `xlink:href` attribute was not being set with proper namespace declaration, which could cause issues in XML validation.

**Fix Applied:** Updated `classes/JATSMetadata.inc.php` to use `setAttributeNS()` for proper namespace handling

**Before:**
```php
$licenseNode->setAttribute('xlink:href', htmlspecialchars($licenseUrl));
```

**After:**
```php
$licenseNode->setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', htmlspecialchars($licenseUrl));
```

### 3. Enhanced Logging and Debugging
**Added:** Comprehensive error logging throughout the metadata addition process to help diagnose issues:

- Form data logging when submitted
- Metadata options logging when received
- Individual metadata addition logging
- Success/warning messages for each step
- File save confirmation

**Location:** `controllers/XmlEditorHandler.inc.php` lines 862, 1010, 1021, etc.

### 4. Improved Event Handling
**Added:** Proper event handling for modal close and page refresh after successful conversion

**Fix Applied:** Added `setEvent('dataChanged')` to trigger page refresh after conversion completes

## Files Modified

### 1. `/var/www/html/ojs-3_3/plugins/generic/xmlEditor/templates/metadataForm.tpl`
- Added `name` attributes to all 7 checkboxes

### 2. `/var/www/html/ojs-3_3/plugins/generic/xmlEditor/classes/JATSMetadata.inc.php`
- Fixed xlink namespace handling in `addLicense()` method

### 3. `/var/www/html/ojs-3_3/plugins/generic/xmlEditor/controllers/XmlEditorHandler.inc.php`
- Added comprehensive logging in `metadataForm()` method
- Enhanced `convertJatsToJatsWithMetadata()` with detailed progress logging
- Added proper event handling for modal close
- Changed `if ($metadataOptions['key'])` to `if (!empty($metadataOptions['key']))` for safer checking

## Testing Performed

### Standalone Test
Created and ran `/var/www/html/ojs-3_3/plugins/generic/xmlEditor/test_metadata_standalone.php`

**Results:** ✅ All tests passed
- ✅ Journal metadata added correctly
- ✅ Publication date added correctly
- ✅ Page numbers added correctly
- ✅ DOI added correctly
- ✅ Permissions/License added correctly
- ✅ Article history added correctly

### Syntax Validation
All PHP files pass syntax check:
```bash
✓ JATSMetadata.inc.php - No syntax errors
✓ MetadataForm.inc.php - No syntax errors
✓ XmlEditorPlugin.inc.php - No syntax errors
✓ XmlEditorHandler.inc.php - No syntax errors
```

## How to Test the Fix

### Step 1: Upload an XML File
1. Go to OJS workflow for any article
2. Upload an XML file (or use existing one)

### Step 2: Trigger Conversion with Metadata
1. Click "Create JATS XML" button on the XML file
2. Modal should appear with metadata options
3. Verify all checkboxes are present and checked by default
4. Click "Continue"

### Step 3: Verify Metadata Was Added

#### Option A: Check the Conversion Log
1. Download the converted XML file
2. Look for attached dependent file: `*_conversion_log.txt`
3. Open the log file and look for:
```
Adding OJS metadata to JATS XML...
✓ Journal metadata added
✓ Publication date added
✓ Article history added
...
```

#### Option B: Inspect the XML File
1. Download the converted XML file
2. Open in text editor
3. Look for these elements:

```xml
<!-- Journal metadata -->
<journal-meta>
  <journal-id journal-id-type="publisher-id">...</journal-id>
  <journal-title-group>...</journal-title-group>
  <issn pub-type="epub">...</issn>
</journal-meta>

<!-- Publication date -->
<pub-date pub-type="epub" date-type="pub">
  <day>...</day>
  <month>...</month>
  <year>...</year>
</pub-date>

<!-- Page numbers -->
<fpage>...</fpage>
<lpage>...</lpage>

<!-- Article history -->
<history>
  <date date-type="received">...</date>
  <date date-type="accepted">...</date>
</history>

<!-- Permissions -->
<permissions>
  <copyright-statement>...</copyright-statement>
  <license license-type="open-access" xlink:href="...">...</license>
</permissions>

<!-- DOI -->
<article-id pub-id-type="doi">...</article-id>
```

#### Option C: Check PHP Error Log
```bash
# View error log in real-time
tail -f /var/log/apache2/error.log | grep "Metadata"

# Or check for specific messages
grep "Metadata form data" /var/log/apache2/error.log
grep "Adding journal metadata" /var/log/apache2/error.log
grep "Metadata processing completed" /var/log/apache2/error.log
```

**Expected output:**
```
Metadata form data: Array ( [updateJournalMeta] => 1 ...
Metadata options received: Array ( [updateJournalMeta] => 1 ...
Adding journal metadata for context: Test Journal
Adding publication date: 2024-12-25
Metadata processing completed!
```

## Troubleshooting

### If Metadata Still Not Added

1. **Clear browser cache and OJS template cache:**
```bash
# Clear OJS cache
cd /var/www/html/ojs-3_3
rm -rf cache/*
```

2. **Check form submission in browser:**
   - Open browser DevTools (F12)
   - Go to Network tab
   - Submit the form
   - Look for POST request to `convertJatsToJatsWithMetadata`
   - Check "Payload" or "Form Data" to verify checkboxes are being sent

3. **Enable PHP error reporting:**
```php
// Add to config.inc.php temporarily
error_reporting(E_ALL);
ini_set('display_errors', 1);
```

4. **Check if OJS data exists:**
   - Journal Settings → Masthead (check ISSN, publisher)
   - Article metadata (check if article has publication date, DOI)
   - Issue assignment (check if article is assigned to an issue)

5. **Run the standalone test:**
```bash
cd /var/www/html/ojs-3_3/plugins/generic/xmlEditor
php test_metadata_standalone.php
```

This will confirm the JATSMetadata methods work independently.

## Summary of Changes

| File | Change Type | Description |
|------|-------------|-------------|
| `templates/metadataForm.tpl` | Fix | Added `name` attributes to checkboxes |
| `classes/JATSMetadata.inc.php` | Fix | Fixed xlink namespace handling |
| `controllers/XmlEditorHandler.inc.php` | Enhancement | Added comprehensive logging |
| `controllers/XmlEditorHandler.inc.php` | Fix | Changed to use `!empty()` for safer checking |
| `controllers/XmlEditorHandler.inc.php` | Enhancement | Added event handling for modal |
| `test_metadata_standalone.php` | New | Created test script |
| `DEBUGGING.md` | New | Created debugging guide |
| `FIXES_APPLIED.md` | New | This document |

## Next Steps

1. Test the functionality with a real XML file in OJS
2. Check the error log for any issues
3. Verify metadata appears in the converted XML
4. Review the conversion log file for confirmation
5. If issues persist, follow the debugging guide in `DEBUGGING.md`

## Expected Behavior After Fix

When users click "Create JATS XML":
1. ✅ Modal appears with metadata form
2. ✅ All checkboxes are checked by default
3. ✅ Form submits successfully
4. ✅ Conversion runs with metadata options
5. ✅ Metadata is added to XML based on selections
6. ✅ Conversion log shows what metadata was added
7. ✅ Modal closes and page refreshes
8. ✅ New converted XML file appears in file list

## Known Limitations

1. **Issue metadata** - Only available if article is assigned to an issue
2. **DOI** - Only added if article has a DOI configured
3. **Publication date** - Uses OJS publication date or user-provided date
4. **License** - Only works with Creative Commons URLs
5. **Article history** - Depends on editorial decisions being recorded in OJS

## Support

For issues or questions:
1. Review `DEBUGGING.md` for troubleshooting steps
2. Check PHP error logs with timestamps
3. Review conversion log attached to converted XML
4. Run standalone test script to verify functions work
