# XML Editor Plugin for OJS

A generic plugin for Open Journal Systems (OJS) that enables editing of XML files in JATS format with integrated media management and OJS metadata injection.

## Requirements

- OJS 3.4.x
- PHP 8.1+

## Features

- OJS metadata injection into JATS XML
- Media file management for figures and supplementary files
- Reference handling with configurable options

## Installation

1. Download the release tarball and upload it under Settings > Website > Plugins > Upload a New Plugin, or extract it to `plugins/generic/xmlEditor/`
2. Enable the plugin via Settings > Website > Plugins

## Configuration

Plugin settings available under Settings > Website > Plugins > XML Editor Settings:
- Reorder references
- Split references
- Add brackets to references

## Branch Compatibility

| Branch | OJS Version |
|--------|-------------|
| stable-3_3_0 | OJS 3.3.x |
| stable-3_4_0 | OJS 3.4.x |
| stable-3_5_0 | OJS 3.5.x |

## System inventory API (read-only, plugin API version 2)

Used by the pubReady plugin dashboard. All routes are `GET`, need an API token
of a journal manager or site administrator, and are context-routed like the
rest of the plugin API:

| Route | Returns |
|---|---|
| `{journal}/api/v1/xmlEditor/system/info` | application, core version, plugin API version, PHP version, install mode (`n/a` before OJS 3.6), `exec`/`tar` availability, gallery URLs, this plugin's version and git branch |
| `{journal}/api/v1/xmlEditor/system/plugins` | every installed plugin from the `versions` table with per-context enabled flags, whether its directory exists, and its git branch if it is a checkout |
| `{journal}/api/v1/xmlEditor/system/plugins/gallery` | OJS's own Plugin Gallery verdict per plugin (`available`, `incompatible`, `upgradable`, `current`, `newer`); `reachable: false` when the gallery could not be fetched |

Nothing here installs, upgrades or changes plugin state.

## Workflow state (read-only)

`GET {journal}/api/v1/xmlEditor/submissions/workflow-state?ids=12,15,40` answers
the workflow position of up to 100 submissions in one call, for the pubReady
Editorial Office. It needs an API token of a site administrator, journal
manager, section editor or assistant; every id is still checked like a single
submission read (same journal, and an assignment unless the user may edit it).

```json
{
  "submissions": [
    {
      "submissionId": 12,
      "status": "queued",
      "stageId": 3,
      "dateLastActivity": "2026-11-18 10:00:00",
      "reviewRounds": [{"stageId": 3, "round": 2, "status": "pendingReviews"}],
      "lastDecision": {"decision": 8, "stageId": 3, "dateDecided": "2026-11-10 09:00:00"}
    }
  ],
  "notFound": [15, 40]
}
```

- `status`: `queued`, `scheduled`, `published`, `declined` or `unknown`.
- `stageId`: 1 Submission, 3 Review, 4 Copyediting, 5 Production; `null`
  outside that range.
- `reviewRounds`: the latest round of the review stage, `[]` when the
  submission never had one (still before review, or review skipped). `status` is the
  core review-round status by name (`pendingReviewers`, `pendingReviews`,
  `reviewsReady`, `reviewsCompleted`, `reviewsOverdue`, `revisionsRequested`,
  `revisionsSubmitted`, `resubmitForReview`, `resubmitForReviewSubmitted`,
  `sentToExternal`, `accepted`, `declined`, `pendingRecommendations`,
  `recommendationsReady`, `recommendationsCompleted`, `returnedToReview`,
  else `unknown`).
- `lastDecision`: the newest editorial decision, `decision` being core's
  decision type number (`PKP\decision\Decision::*`); `null` when none was taken.
- `notFound`: ids that do not exist, belong to another journal or the user may
  not read. The three cases are not told apart.
- A missing, malformed or too long `ids` answers `400 {error: "invalid_ids", errorMessage}`.

## Sections (read-only)

`GET {journal}/api/v1/xmlEditor/sections` lists the sections of the journal
the request is routed to, ordered by their position (`seq`, then `id`). It
needs an API token of a journal manager, section editor, assistant or author
of that journal (the same roles as `journal-metadata`); there is no parameter,
so another journal's sections can never be read.

```json
{
  "sections": [
    {
      "id": 1,
      "title": {"en": "Articles", "de": "Artikel"},
      "abbrev": {"en": "ART"},
      "inactive": false,
      "seq": 1
    }
  ]
}
```

- `title`, `abbrev`: every locale that has a value; `{}` when none has.
- `inactive`: the section is switched off for new submissions.

## Submission files (file API level 4)

Used by the pubReady Editorial Office. Every route needs an API token of a
site administrator, journal manager, section editor or assistant of the
journal in the URL. A section editor or assistant must also hold an editorial
stage assignment on the submission; an author never reaches these routes.
`system/info` reports `"fileApi": 4`.

| Route | Does |
|---|---|
| `GET {journal}/api/v1/xmlEditor/files/{submissionId}?stages=1,2,3,4,5` | lists the submission's files of the given workflow stages (default all five) |
| `GET {journal}/api/v1/xmlEditor/files/{submissionId}/{submissionFileId}/download` | the file's bytes as an attachment |
| `POST {journal}/api/v1/xmlEditor/files/{submissionId}` | new file; body `{"fileStage", "genreId", "name", "data": base64}` |
| `POST {journal}/api/v1/xmlEditor/files/{submissionId}/{submissionFileId}/revision` | new revision of a file; body `{"name", "data": base64}` |
| `GET {journal}/api/v1/xmlEditor/genres` | enabled genres: `[{"id", "name", "category"}]` (category 1 document, 2 artwork, 3 supplementary) |

Workflow stage → file stages: 1 submission (2); 2 internal review file and
revision (19, 20); 3 review file, review attachment, review revision (4, 5,
15); 4 final, copyedited (6, 9); 5 production ready, proof (11, 10).
Dependent (17), query (18) and note (3) files are never listed or served.

```json
{
  "fileApi": 4,
  "files": [
    {
      "id": 42, "name": "manuscript.docx", "fileStage": 2, "stageId": 1,
      "genreId": 1, "genreName": "Article Text", "reviewRoundId": null,
      "chapterId": null, "mimetype": "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
      "updatedAt": "2026-12-13T10:15:00+01:00", "revisions": 2, "uploaderRole": "author"
    }
  ]
}
```

- `uploaderRole`: `author`, `editor`, `reviewer`, `other` or `null`. Names,
  e-mails and user ids of uploaders are never returned; a review file
  (stages 4, 5, 15, 19, 20) a reviewer uploaded says only `reviewer`.
- Uploads and revisions go only to file stages 2, 6, 9, 10, 11: else
  `400 {"error": "stage_not_allowed"}`. The stored MIME type is detected
  from the decoded bytes; a client-sent type is ignored.
  Other errors: `400 invalid_genre | invalid_name | invalid_data`, `413
  file_too_large` (decoded file over 50 MiB), `404` for a submission outside
  the journal or a file of another submission. Both POSTs answer the file's
  row in the list shape.
- A proof (10) uploaded here is not attached to a galley.

## Signed publishing agreement (plugin API version 3)

pubReady files the signed agreement PDF in OJS when an author has signed it
(simple electronic signature with audit trail and tamper-evident PDF). The
audit trail stays in pubReady.

`POST {journal}/api/v1/xmlEditor/submissions/{submissionId}/contracts`

- Needs an API token of a journal manager or section editor of that journal.
- JSON body: `fileName`, `contentBase64` (a PDF, at most 20 MiB), `sha256` of
  the PDF bytes, `signedAt` (ISO 8601), `signerName`, `signerEmail`,
  `provider` (`docuseal`), `providerSubmissionId`, `logMessage` (plain text, at
  most 500 characters).
- Stores the PDF in the submission library as type "Contract", named
  "Publishing agreement (signed)", and writes one entry to the activity log.
  Answers 201 `{libraryFileId, logged: true, alreadyFiled: false}`.
- The same PDF again for the same submission answers 200
  `{libraryFileId, logged: false, alreadyFiled: true}` and stores nothing.
- Errors are JSON `{error, errorMessage}` with 400, 404 or 413.

Editors then see a "Publishing agreement" tab in the workflow with the signing
date. The plugin setting "Tell authors in the submission wizard..." adds a
notice to the review step of the submission wizard. It is off by default.

## Comment e-mails

When pubReady shares comments on a manuscript with its authors, or an author
answers one, OJS sends the e-mail through this plugin. pubReady never sends an
e-mail address: the plugin reads the recipients from the submission.

| Template | To | When |
|---|---|---|
| `XMLEDITOR_COMMENTS_SHARED` | the authors with a stage assignment on the submission (disabled accounts skipped) | pubReady calls `POST submissions/{submissionId}/comment-notice` |
| `XMLEDITOR_COMMENTS_AUTHOR_ACTION` | the managers and section editors assigned to the submission; nobody when none is assigned | an author replied to, resolved or reopened a comment and pubReady answered `notifyEditors: true` |

- The texts (English and German) can be edited under Workflow > Emails. The
  default templates are installed with the plugin, or the first time that
  list is opened.
- Each recipient gets their own e-mail; every e-mail is written to the
  submission's e-mail log.
- The link points to the plugin's comments page,
  `{journal}/xmlEditor/comments/{submissionId}`.
- `POST submissions/{submissionId}/comment-notice`, body
  `{"kind": "shared", "count": 1..500}`: API token of a journal manager,
  section editor or assistant (same rules as the file routes); a submission
  of another journal is 404, no editorial role on it 403, a bad body 400
  (`invalid_json`, `unknown_field`, `invalid_kind`, `invalid_count`).
  Answer: `{"sent": n}`. A failed e-mail is logged (no address) and not
  counted; it never fails the request.

## License

This plugin is licensed under the GNU General Public License v3.0. See [LICENSE](LICENSE) for details.
