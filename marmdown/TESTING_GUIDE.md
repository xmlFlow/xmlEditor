# Complete Testing Guide for Metadata Feature

## Step-by-Step Test Process

### Step 1: Prepare Test Article

Before testing, ensure you have an article in OJS with metadata configured:

1. **Configure Journal Metadata:**
   - Go to **Settings → Journal → Masthead**
   - Set:
     - Journal Title: e.g., "Test Journal"
     - Journal Acronym: e.g., "TJ"
     - Online ISSN: e.g., "1234-5678"
     - Publisher: e.g., "Test Publisher"

2. **Configure License:**
   - Go to **Settings → Distribution → License**
   - Set Creative Commons license URL

3. **Create/Configure Article:**
   - Ensure article has a publication date
   - Optionally assign to an issue with volume/number
   - Optionally add a DOI

### Step 2: Upload XML File

1. Go to article workflow
2. Upload an XML file to Production Ready Files
3. Verify it appears in the file list

### Step 3: Trigger Conversion

1. Click **"Create JATS XML"** button on the XML file
2. Modal should appear with metadata form
3. Verify all checkboxes are present and checked:
   - ☑ Journal Metadata (journal-meta)
   - ☑ Issue Metadata (volume, issue)
   - ☑ Article Metadata
   - ☑ Publication Date (pub-date)
   - ☑ Publication History (history)
   - ☑ License & Permissions
   - ☑ DOI

4. Optionally enter page numbers
5. Click **"Continue"**

### Step 4: Wait for Conversion

- Conversion may take 10-30 seconds
- Modal should close automatically
- Page should refresh
- New file should appear: `*_jats_converted.xml`

### Step 5: Check the Conversion Log

**IMPORTANT**: This is the best way to see what happened!

1. Download the converted XML file
2. Look for attached/dependent file: `*_conversion_log.txt`
3. Open the log file

**What to look for in the log:**

```
JATS XML Conversion with Metadata Log
Date: ...
Submission ID: ...

Conversion Settings:
- Reorder References: Yes/No
- Split References: Yes/No
...

Metadata Update Settings:
- Update Journal Metadata: Yes
- Update Issue Metadata: Yes
- Update Article Metadata: Yes
...

--- Journal Data Available ---
Journal ID: 1
Journal Name: Test Journal
Journal Acronym: TJ
Online ISSN: 1234-5678
Publisher: Test Publisher
License URL: http://creativecommons.org/licenses/by/4.0/

Adding journal metadata...
✓ Journal metadata added

--- Article/Publication Data Available ---
Submission ID: 1
Publication ID: 1
Date Published: 2024-12-25
DOI: 10.1234/test.001
Issue ID: 1

Issue found - Volume: 25, Number: 4
Adding issue metadata...
✓ Issue metadata added

Processing article metadata...
Adding publication date: 2024-12-25
Page numbers - First: 10, Last: 20
✓ Publication date added

Adding article history...
✓ Article history added

Adding license/permissions...
✓ License/permissions added

Adding DOI: 10.1234/test.001
✓ DOI added

✓ Metadata processing completed!
```

**If you see "NOT SET" values:**
- That metadata is not configured in OJS
- Go back and configure it in OJS settings

**If you see errors:**
- Look for "✗ Error" messages
- Check PHP error log for details

### Step 6: Inspect the Converted XML

Download the converted XML and open in a text editor. Look for these elements:

#### Journal Metadata (should be right after `<front>`):

```xml
<front>
  <journal-meta>
    <journal-id journal-id-type="publisher-id">TJ</journal-id>
    <journal-title-group>
      <journal-title>Test Journal</journal-title>
    </journal-title-group>
    <issn pub-type="epub">1234-5678</issn>
    <publisher>
      <publisher-name>Test Publisher</publisher-name>
    </publisher>
  </journal-meta>
```

#### Issue Metadata (inside `<article-meta>`):

```xml
  <article-meta>
    <volume>25</volume>
    <issue>4</issue>
    <issue-title>Special Issue Title</issue-title>
```

#### Publication Date:

```xml
    <pub-date pub-type="epub" date-type="pub">
      <day>25</day>
      <month>12</month>
      <year>2024</year>
    </pub-date>
```

#### Page Numbers:

```xml
    <fpage>10</fpage>
    <lpage>20</lpage>
```

#### Article History:

```xml
    <history>
      <date date-type="received" iso-8601-date="2024-01-15">
        <day>15</day>
        <month>01</month>
        <year>2024</year>
      </date>
      <date date-type="accepted" iso-8601-date="2024-11-01">
        <day>01</day>
        <month>11</month>
        <year>2024</year>
      </date>
      <date date-type="epub" iso-8601-date="2024-12-25">
        <day>25</day>
        <month>12</month>
        <year>2024</year>
      </date>
    </history>
```

#### Permissions/License:

```xml
    <permissions>
      <copyright-statement>© 2024 The Author(s)</copyright-statement>
      <copyright-year>2024</copyright-year>
      <license xmlns:xlink="http://www.w3.org/1999/xlink"
               license-type="open-access"
               xlink:href="http://creativecommons.org/licenses/by/4.0/"
               xml:lang="en">
        <license-p>This is an open-access article distributed...</license-p>
      </license>
    </permissions>
```

#### DOI:

```xml
    <article-id pub-id-type="doi">10.1234/test.001</article-id>
```

### Step 7: Check PHP Error Log

For real-time debugging:

```bash
# Find your error log location
php -i | grep error_log

# Common locations:
tail -f /var/log/apache2/error.log
tail -f /var/log/php-fpm/error.log
tail -f /var/log/httpd/error_log

# Filter for metadata messages:
tail -f /var/log/apache2/error.log | grep -i "metadata\|journal data\|success"
```

**Expected messages in error log:**

```
Metadata form data: Array ( [updateJournalMeta] => 1 ...
Metadata options received: Array ( [updateJournalMeta] => 1 ...
JOURNAL DATA: Name=Test Journal, Acronym=TJ, ISSN=1234-5678, Publisher=Test Publisher
SUCCESS: Journal metadata added
SUCCESS: Issue metadata added
SUCCESS: Publication date added
SUCCESS: Article history added
SUCCESS: License/permissions added
SUCCESS: DOI added
Metadata XML saved to: /tmp/...
```

## Common Issues and Solutions

### Issue 1: "NOT SET" in Log File

**Symptom:** Log shows `Journal Name: NOT SET` or `Online ISSN: NOT SET`

**Solution:**
1. Go to OJS Settings → Journal → Masthead
2. Fill in the missing fields
3. Save settings
4. Try conversion again

### Issue 2: "⚠ Article not assigned to an issue"

**Symptom:** Log shows this warning, no issue metadata added

**Solution:**
1. Go to article → Publication tab
2. Click "Schedule for Publication"
3. Assign to an issue
4. Try conversion again

### Issue 3: "⚠ No publication date available"

**Symptom:** No pub-date in XML

**Solution:**
1. Check if article is published
2. Go to Publication tab → set "Date Published"
3. Or enter custom date in the metadata form
4. Try conversion again

### Issue 4: Metadata Not Appearing in XML

**Symptom:** Conversion succeeds but XML doesn't have metadata

**Checklist:**
1. ✅ Check conversion log file - does it show "✓" for metadata added?
2. ✅ Check PHP error log - any errors?
3. ✅ Verify you downloaded the CONVERTED file (not original)
4. ✅ Check if metadata elements exist but are empty
5. ✅ Verify OJS has the data (check log file "Data Available" section)

**If log shows metadata was added but XML doesn't have it:**
- This indicates a problem with saving the XML
- Check PHP error log for write errors
- Check file permissions on temp directory
- Check disk space

### Issue 5: Modal Doesn't Close After Conversion

**Symptom:** Form submits but modal stays open

**Solution:**
1. Click "X" to close modal manually
2. Refresh the page
3. Check PHP error log for errors
4. The converted file should still be created

### Issue 6: No Conversion Log File

**Symptom:** Converted XML appears but no log file attached

**Possible causes:**
- File creation failed (check permissions)
- Dependent file association failed

**Solution:**
1. Check PHP error log for errors about log file creation
2. Converted XML should still have metadata
3. Check XML directly to verify metadata was added

## Validation Checklist

Use this checklist after conversion:

- [ ] Conversion log file exists and is attached to converted XML
- [ ] Log shows all OJS data values (not "NOT SET")
- [ ] Log shows "✓" for each metadata type selected
- [ ] Converted XML file contains `<journal-meta>` element
- [ ] Converted XML contains `<pub-date>` element
- [ ] If issue assigned: XML contains `<volume>` and `<issue>`
- [ ] If DOI exists: XML contains `<article-id pub-id-type="doi">`
- [ ] If license URL set: XML contains `<permissions>` and `<license>`
- [ ] Page numbers appear if entered in form
- [ ] PHP error log shows SUCCESS messages
- [ ] No ERROR messages in log or PHP error log

## Success Indicators

**✅ Everything is working if:**
1. Modal appears with form
2. Form submits successfully
3. Modal closes and page refreshes
4. New converted file appears in file list
5. Conversion log attached to converted file
6. Log shows all "✓" success messages
7. XML contains all expected metadata elements
8. PHP error log shows "SUCCESS" messages
9. No "✗ Error" messages in conversion log
10. No PHP Fatal errors in error log

## Performance Notes

- Conversion typically takes 10-30 seconds
- Larger files may take longer
- If it takes more than 2 minutes, check PHP error log
- Browser may show "processing" or loading indicator
- Don't close browser tab until modal closes

## Support

If issues persist after following this guide:

1. **Check Conversion Log** (attached to converted XML)
2. **Check PHP Error Log** (timestamps matching conversion time)
3. **Verify OJS Configuration** (journal settings, article metadata)
4. **Review DEBUGGING.md** for detailed troubleshooting
5. **Run standalone test**: `php test_metadata_standalone.php`

## Quick Diagnosis Commands

```bash
# Check if plugin files have correct syntax
php -l /var/www/html/ojs-3_3/plugins/generic/xmlEditor/classes/JATSMetadata.inc.php
php -l /var/www/html/ojs-3_3/plugins/generic/xmlEditor/controllers/XmlEditorHandler.inc.php

# Check recent PHP errors
tail -100 /var/log/apache2/error.log | grep -i "fatal\|error\|metadata"

# Test standalone metadata functions
cd /var/www/html/ojs-3_3/plugins/generic/xmlEditor
php test_metadata_standalone.php

# Clear OJS cache
rm -rf /var/www/html/ojs-3_3/cache/*
```

## Example: Successful Conversion Log

Here's what a complete successful log looks like:

```
JATS XML Conversion with Metadata Log
Date: 2024-12-25 14:30:15
Submission ID: 1
Original File: manuscript.xml

Conversion Settings:
- Reorder References: Yes
- Split References: Yes
- Process Brackets: Yes
- Reference Check: Yes
- Detailed Output: No

Metadata Update Settings:
- Update Journal Metadata: Yes
- Update Issue Metadata: Yes
- Update Article Metadata: Yes
- Update Publication Date: Yes
- Update History: Yes
- Update License: Yes
- Update DOI: Yes

--------------------------------------------------------------------------------

Starting conversion...

✓ Conversion completed successfully!

Adding OJS metadata to JATS XML...

--- Journal Data Available ---
Journal ID: 1
Journal Name: Test Journal
Journal Acronym: TJ
Online ISSN: 1234-5678
Print ISSN:
Publisher: Test Publisher
License URL: http://creativecommons.org/licenses/by/4.0/

Adding journal metadata...
✓ Journal metadata added

--- Article/Publication Data Available ---
Submission ID: 1
Publication ID: 1
Date Published: 2024-12-25
Date Submitted: 2024-01-15
Copyright Year: 2024
DOI: 10.1234/test.001
Issue ID: 1

Checking for issue metadata (issueId: 1)...
Issue found - Volume: 25, Number: 4
Adding issue metadata...
✓ Issue metadata added

Processing article metadata...
Adding publication date: 2024-12-25
Page numbers - First: 10, Last: 20
✓ Publication date added
Adding article history...
✓ Article history added
Adding license/permissions (copyright year: 2024)...
✓ License/permissions added
Adding DOI: 10.1234/test.001
✓ DOI added

✓ Metadata processing completed!
```

This indicates everything worked perfectly!
