# XML Editor Plugin for OJS

A generic plugin for Open Journal Systems (OJS) that enables editing of XML files in JATS format with integrated media management and OJS metadata injection.

## Requirements

- OJS 3.3.x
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

## System inventory API (read-only, plugin API version 3)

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
submission read (same journal, and for an assistant an assignment to that
submission).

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
  `recommendationsReady`, `recommendationsCompleted`, else `unknown`).
  `returnedToReview` exists only from OJS 3.4.
- `lastDecision`: the newest editorial decision, `decision` being core's
  decision constant (`SUBMISSION_EDITOR_DECISION_*`); `null` when none was taken.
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
      "title": {"en_US": "Articles", "de_DE": "Artikel"},
      "abbrev": {"en_US": "ART"},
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

`system/info` also returns `capabilities`, the optional write routes this
plugin version offers. Version 1.6.0.0 lists `contracts`.

## Signed publishing agreements (plugin API version 3)

`POST {journal}/api/v1/xmlEditor/submissions/{submissionId}/contracts` files a
signed publishing agreement in the submission library as a file of type
"Contract" and writes one entry in the submission's activity log. pubReady calls
it when DocuSeal reports a completed signature (a simple electronic signature
with audit trail and tamper-evident PDF).

- Needs an API token of a journal manager, section editor or assistant. A
  section editor or assistant must be assigned to the submission.
- JSON body: `fileName`, `contentBase64` (a PDF, at most 20 MiB), `sha256` (of
  the PDF), `signedAt` (ISO 8601), `signerName`, `signerEmail`,
  `provider` (`docuseal`), `providerSubmissionId`, `logMessage` (plain text,
  at most 500 characters).
- `201 {libraryFileId, logged: true, alreadyFiled: false}` when filed.
  The same PDF sent again for the same submission answers
  `200 {libraryFileId, logged: false, alreadyFiled: true}` and changes nothing.
- Errors: `{error, errorMessage}` with 400, 401, 403, 404, 413 or 500.

The plugin settings have an option, off by default, that adds one line to the
submission acknowledgement e-mail: "The publisher will send you the publishing
agreement for electronic signature by e-mail." The editorial workflow shows a
read-only line once a signed agreement is filed.

## pubReady comments for authors

Authors and editors can read and answer, in OJS, the pubReady comments that
the editorial office has shared with the author. pubReady stays the only copy:
the plugin calls pubReady from the OJS server (the browser never talks to
pubReady). Authors can reply, resolve (with an optional note) and reopen; they
cannot start new comments.

**Setup** (plugin settings, per journal): the pubReady address (an `https://`
origin such as `https://www.pubready.app`; `http://` only for `localhost`), the
pubReady journal id and the comments secret. Copy all three from the journal's
OJS settings in pubReady. The secret is shown in pubReady once; in OJS it is a
password field that is never filled back, and leaving it empty on save keeps
the stored secret. Clearing the address and the journal id switches the
feature off.

**Who sees it**: authors assigned to the submission (they act as `author`),
journal managers, section editors and assistants assigned to the submission,
and journal managers without an assignment (they act as `editor`). The check
runs in OJS before any call to pubReady; everyone else gets 403 and no call.

**Where**:

- A "pubReady comments (N open)" tab on the author dashboard and on the
  editorial workflow page, linking to the comments page. It is only shown when
  the feature is set up and the user may see the comments. The count call
  times out after 2 seconds; if pubReady does not answer, the tab says
  "Comments are not available right now. Please try again later." The OJS
  page always renders.
- `{journal}/xmlEditor/comments/{submissionId}`: open comments first, each with
  the quoted passage, section, comment, replies and status, and Reply,
  Resolve / Reopen forms. The forms post to
  `{journal}/xmlEditor/commentAction/{submissionId}` with the OJS CSRF token.
  If an action fails, the typed text stays in the form.

**Channel**: every request is signed with HMAC-SHA256 under the per-journal
secret (headers `X-Pubready-Journal`, `-Timestamp`, `-Nonce`, `-Actor`,
`-Signature`; contract v1 in pubReady, `docs/ojs-author-comments-contract.md`).
Requests use OJS's HTTP client with TLS verification, a 5 second timeout and no
redirects. The secret, the signature and request bodies are never logged;
failures are written to the PHP error log with the submission id and status
only. `tests/fixtures/pubready-comments-hmac-vectors.json` holds the shared
test vectors (test-only keys).

## Comment e-mails

OJS sends two e-mails about pubReady author comments. Both are templates under
Settings > Workflow > Emails, in English and German, and every mail sent is
written to the submission's e-mail log. Each recipient gets their own mail.

- `XMLEDITOR_COMMENTS_SHARED` goes to the submission's authors (stage
  assignment in the author role) when the editorial team shares comments with
  them. pubReady triggers it with
  `POST {journal}/api/v1/xmlEditor/submissions/{submissionId}/comment-notice`,
  body `{"kind": "shared", "count": 1..500}`. Same access as the agreements
  route (manager, section editor or assigned assistant). Answers
  `200 {"sent": n}`; errors `{error, errorMessage}` with 400, 401, 403 or 404.
  The recipients are always read by OJS, never taken from the request.
- `XMLEDITOR_COMMENTS_AUTHOR_ACTION` goes to the managers and section editors
  assigned to the submission when an author replies to, resolves or reopens a
  comment and pubReady asks for it. No editor assigned means no mail. The
  comments page sends it after the action succeeded, only when pubReady's
  answer has `"notifyEditors": true` and the user acted as `author`; a mail
  failure is logged and never fails the author's action.

Disabled users and users without an e-mail address are skipped. The mails link
to the plugin's comments page (`xmlEditor/comments/{submissionId}`). A missing
template is installed the first time it is needed, so an existing installation
does not need an upgrade.

## License

This work is licensed under the [Creative Commons Attribution-NonCommercial 4.0 International License (CC BY-NC 4.0)](https://creativecommons.org/licenses/by-nc/4.0/).

You are free to share and adapt this work for non-commercial purposes with appropriate attribution. See [LICENSE](LICENSE) for details.
