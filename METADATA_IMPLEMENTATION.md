# JATS XML Metadata Update Implementation

## Overview
This implementation adds metadata population functionality to the xmlEditor plugin, allowing users to fill JATS XML files with metadata from the journal, issue, and article when converting JATS files.

## Features Implemented

### 1. Metadata Form Modal
When users click "Create JATS XML" on an XML file, they now see a modal form asking whether to update metadata and what type of metadata to include.

**Location:** `templates/metadataForm.tpl`

### 2. Metadata Types Supported

#### Journal Metadata
- Journal ID
- Journal title
- ISSN (online and print)
- Publisher name

#### Issue Metadata
- Volume number
- Issue number
- Issue title

#### Article Metadata
- **Publication Date**: pub-date with day, month, year
- **Publication History**: Dates for received, accepted, and published
- **License/Permissions**: Creative Commons license information
- **DOI**: Digital Object Identifier
- **Page Numbers**: First page (fpage) and last page (lpage)

### 3. User Interface

The form provides checkboxes for users to select:
- ☑ Journal Metadata (journal-meta)
- ☑ Issue Metadata (volume, issue)
- ☑ Article Metadata with sub-options:
  - ☑ Publication Date (pub-date)
  - ☑ Publication History (history)
  - ☑ License & Permissions
  - ☑ DOI
- Text fields for:
  - First Page
  - Last Page
  - Date Published (pre-filled from OJS)

### 4. Implementation Files

#### New Files Created:
1. **`classes/JATSMetadata.inc.php`**
   - Utility class for populating JATS XML with metadata
   - Methods for adding journal, issue, and article metadata
   - Similar structure to texture plugin's JATS.inc.php

2. **`classes/MetadataForm.inc.php`**
   - Form handler for the metadata selection modal
   - Validates user input
   - Returns selected options to the controller

3. **`templates/metadataForm.tpl`**
   - Smarty template for the metadata selection form
   - Uses OJS form builder functions (fbvFormSection, fbvElement)

#### Modified Files:
1. **`XmlEditorPlugin.inc.php`**
   - Added routes for `metadataForm` and `convertJatsToJatsWithMetadata`
   - Changed conversion action from direct POST to modal form

2. **`controllers/XmlEditorHandler.inc.php`**
   - Added `metadataForm()` method to display the form
   - Added `convertJatsToJatsWithMetadata()` method
   - Integrated metadata population after JATS conversion
   - Added logging for metadata operations

3. **`locale/en_US/locale.po`**
   - Added all new locale strings for the form

## How It Works

### User Workflow:
1. User uploads/edits an XML file in OJS workflow
2. User clicks "Create JATS XML" button
3. **Modal appears** asking which metadata to update
4. User selects desired options (journal, issue, article)
5. User can customize page numbers and publication date
6. User clicks "Continue"
7. System performs JATS conversion
8. System adds selected metadata from OJS
9. New XML file is created with populated metadata
10. Conversion log is attached showing what was added

### Technical Flow:
```
XML File → [Convert JATS XML] → Metadata Form Modal
    ↓
    Form Submission
    ↓
    JATS Converter (jats-converter library)
    ↓
    Metadata Population (JATSMetadata class)
    ↓
    New JATS XML File + Conversion Log
```

## Metadata Sources

### Journal Metadata:
- Pulled from: `$context` (Journal/Context object)
- Fields: name, acronym, ISSN, publisher

### Issue Metadata:
- Pulled from: `$publication->getData('issueId')` → IssueDAO
- Fields: volume, number, title

### Article Metadata:
- Pulled from: `$submission` and `$publication` objects
- Fields: dates (submitted, accepted, published), DOI, copyright

## Example JATS Output

Based on the JATS 1.3 specification, the generated metadata follows this structure:

```xml
<article>
  <front>
    <journal-meta>
      <journal-id journal-id-type="publisher-id">JSR</journal-id>
      <journal-title-group>
        <journal-title>Journal of Scientific Research</journal-title>
      </journal-title-group>
      <issn pub-type="epub">2345-6789</issn>
      <publisher>
        <publisher-name>Academic Publishing House</publisher-name>
      </publisher>
    </journal-meta>

    <article-meta>
      <article-id pub-id-type="doi">10.1234/jsr.2024.001</article-id>

      <volume>25</volume>
      <issue>4</issue>
      <issue-title>Special Issue: Gene Editing Technologies</issue-title>

      <pub-date pub-type="epub" date-type="pub">
        <day>15</day>
        <month>03</month>
        <year>2024</year>
      </pub-date>

      <fpage>123</fpage>
      <lpage>145</lpage>

      <history>
        <date date-type="received">...</date>
        <date date-type="accepted">...</date>
        <date date-type="epub">...</date>
      </history>

      <permissions>
        <copyright-statement>© 2024 The Author(s)</copyright-statement>
        <copyright-year>2024</copyright-year>
        <license license-type="open-access">...</license>
      </permissions>
    </article-meta>
  </front>
</article>
```

## Configuration

No additional configuration required. The feature works with:
- Existing plugin settings for JATS conversion
- OJS journal settings (ISSN, publisher, license)
- OJS submission metadata (dates, authors, etc.)

## Compatibility

- Works with existing JATS converter settings
- Compatible with OJS 3.3+
- Follows JATS 1.3 specification
- Based on texture plugin's approach

## Logging

The conversion process logs:
- Conversion settings used
- Metadata update settings selected
- Progress messages
- Success/failure status
- Any errors encountered

Log file is attached as a dependent file to the converted XML.

## Notes for Users

1. **All metadata fields are optional** - users can select which to include
2. **Date format**: Publication date should be in YYYY-MM-DD format
3. **Page numbers**: Optional, can be left blank
4. **Pre-filled values**: Form pre-fills publication date from OJS if available
5. **Existing metadata**: Any existing metadata in the XML will be replaced with OJS data
6. **Issue metadata**: Only available if the article is assigned to an issue

## Future Enhancements

Potential future additions:
- Author/contributor metadata extraction
- Affiliation data
- Abstract and keywords
- Funding information
- Article categories and subjects
