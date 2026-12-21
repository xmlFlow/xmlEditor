# XML Editor Plugin for OJS

A generic plugin for Open Journal Systems (OJS) that enables editing of XML files in JATS format with integrated media management and OJS metadata injection.

## Requirements

- OJS 3.5.x
- PHP 8.1+

## Features

- OJS metadata injection into JATS XML
- Media file management for figures and supplementary files
- Reference handling with configurable options

## Installation

1. Download and extract to `plugins/generic/xmlEditor/`
2. Install dependencies:
   ```bash
   cd plugins/generic/xmlEditor
   composer install
   ```
3. Enable the plugin via Settings > Website > Plugins

## Configuration

Plugin settings available under Settings > Website > Plugins > XML Editor Settings:
- Reorder references
- Split references
- Add brackets to references
- Publishing agreement notice (off by default): tells authors on the last
  step of the submission form that the publishing agreement follows by e-mail
  for electronic signature
- pubReady comments for authors (off until set up): see
  [pubReady comments for authors](#pubready-comments-for-authors)

## Branch Compatibility

| Branch | OJS Version |
|--------|-------------|
| stable-3_3_0 | OJS 3.3.x |
| stable-3_4_0 | OJS 3.4.x |
| stable-3_5_0 | OJS 3.5.x |

## Signed publishing agreements (plugin API version 3, release 1.2.0.0)

`POST {journal}/api/v1/xmlEditor/submissions/{submissionId}/contracts` files a
signed publishing agreement from pubReady (DocuSeal: simple electronic
signature with audit trail and tamper-evident PDF). It needs an API token of a
site administrator, journal manager, section editor or assistant who may edit
the submission. JSON body: `fileName`, `contentBase64` (a PDF, at most 20 MiB),
`sha256`, `signedAt`, `signerName`, `signerEmail`, `provider` (`docuseal`),
`providerSubmissionId`, `logMessage`.

The PDF is stored as a submission library file of type Contract, named
"Publishing agreement (signed)", and one entry is written to the submission's
activity log. Answers `201 {libraryFileId, logged: true, alreadyFiled: false}`.
The same file (same SHA-256) for the same submission answers
`200 {libraryFileId, logged: false, alreadyFiled: true}` and writes nothing.
Errors are `{error, errorMessage}` with 400, 403, 404 or 413.

## Comment e-mails

Two e-mails tell people about comments that pubReady shares with authors.
OJS sends them (pubReady never sends them and never receives an address), they
are logged in the submission's e-mail log, and their texts (English and German)
can be edited under Workflow → Emails:

- **Comments shared with the author** (`XMLEDITOR_COMMENTS_SHARED`) goes to the
  submission's authors who have an author assignment on it. pubReady asks for
  it with `POST {journal}/api/v1/xmlEditor/submissions/{submissionId}/comment-notice`
  and the JSON body `{"kind": "shared", "count": 3}` (`count` 1–500). It needs
  an API token of a site administrator, journal manager, section editor or
  assistant who may edit the submission. Answers `200 {"sent": n}`; errors are
  `{error, errorMessage}` with 400, 403 or 404.
- **Author answered a comment** (`XMLEDITOR_COMMENTS_AUTHOR_ACTION`) goes to the
  journal managers and section editors assigned to the submission when an
  author replies to, resolves or reopens a comment on the comments page (see
  "pubReady comments for authors"). It is sent only when pubReady's answer to
  that action carries `"notifyEditors": true` (its journal setting, at most one
  per submission every 15 minutes) and the person acting is an author; an
  editor acting there never mails the editors. A failed mail never undoes the
  author's action. If nobody is assigned, nobody is mailed.

Each recipient gets their own e-mail. Disabled accounts are skipped. A mail
that cannot be sent is written to the PHP error log without any address.
The link in both e-mails opens the plugin's comments page for the submission,
`{journal}/xmlEditor/pubreadyComments/{submissionId}`.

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
  decision type number; `null` when none was taken.
- `notFound`: ids that do not exist, belong to another journal or the user may
  not read. The three cases are not told apart.
- A missing, malformed or too long `ids` answers `400 {error: "invalid_ids", errorMessage}`.

## System inventory API (read-only, plugin API version 3)

Used by the pubReady plugin dashboard. All routes are `GET`, need an API token
of a journal manager or site administrator, and are context-routed like the
rest of the plugin API:

| Route | Returns |
|---|---|
| `{journal}/api/v1/xmlEditor/system/info` | application, core version, plugin API version, PHP version, install mode (`n/a` before OJS 3.6), `exec`/`tar` availability, gallery URLs, this plugin's version and git branch |
| `{journal}/api/v1/xmlEditor/system/plugins` | every installed plugin from the `versions` table with per-context enabled flags, whether its directory exists, and its git branch if it is a checkout |
| `{journal}/api/v1/xmlEditor/system/plugins/gallery` | OJS's own Plugin Gallery verdict per plugin (`available`, `incompatible`, `upgradable`, `current`, `newer`); `reachable: false` when the gallery could not be fetched. On 3.5 pkp-lib swallows a failed gallery fetch, so an empty list with `reachable: true` can also mean "could not fetch" |

Nothing here installs, upgrades or changes plugin state.

## Sections (read-only)

`GET {journal}/api/v1/xmlEditor/sections` lists the sections of the journal
the request is routed to, ordered by their position (`seq`, then `id`). It
needs an API token of a site administrator, or of a journal manager, section
editor, assistant or author of that journal (the controller-wide roles that
`journal-metadata` uses too); there is no parameter,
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

## Submission files (file API level 4, release 1.4.0.0)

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

## pubReady comments for authors

Comments that pubReady editors share with the authors ("Share with author" in
pubReady) can be read and answered in OJS. Authors of the submission and its
editors can reply, mark a comment as resolved (with an optional note) and
reopen it. Authors cannot start new comments. Everything they send is shown in
pubReady with a "via OJS" mark.

**Setup** (Settings > Website > Plugins > XML Editor > Settings, per journal):

- *pubReady address*: the https address of the pubReady installation, without a
  path, e.g. `https://www.pubready.app`.
- *pubReady journal ID*: shown in pubReady in the journal's OJS settings.
- *pubReady comments key*: created in the same place in pubReady and shown there
  once. Paste it here; it is never shown again. Leaving the field empty keeps the
  saved key; pasting a new one replaces it (pubReady stops accepting the old
  key as soon as it is rotated there).

Leave all three empty to turn the feature off.

**Where it appears**: on OJS 3.5 the workflow (author and editor view) shows
"pubReady comments (N open)" in its header, next to the library button. The
link opens `{journal}/xmlEditor/pubreadyComments/{submissionId}`, which lists
the shared comments (quoted passage, section, comment, replies, status) with
Reply, Resolve and Reopen. The entry is added through the workflow store's
`getHeaderItems` extension point by `js/pubreadyCommentsEntry.js` (no build
step).

**Who**: an author with a stage assignment on the submission, an editor or
assistant assigned to it, or a journal manager / editor of the journal (and the
site administrator). Anyone else gets 403 and nothing is sent to pubReady.

**How it talks to pubReady**: the plugin calls pubReady from the server; the
browser never does. Every request is signed with HMAC-SHA256 over the method,
path, time, a one-time nonce, the acting OJS user and the body (pubReady
`docs/ojs-author-comments-contract.md`), with a 5 s timeout (2 s for the count
in the workflow header), no redirects and TLS verification. If pubReady cannot
be reached, the page says "Comments are not available right now. Please try
again later." and a typed reply stays in the form; the reason goes to the PHP
error log (submission id and status only, never the key or any text). A 404 on
the list is logged as "check the pubReady journal id and secret"; a time error
as "check the server clock".

## License

This plugin is licensed under the GNU General Public License v3.0. See [LICENSE](LICENSE) for details.
