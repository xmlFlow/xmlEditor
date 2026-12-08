# XML Editor Plugin for OJS

A generic plugin for Open Journal Systems (OJS) that enables editing of XML files in JATS format with integrated media management and OJS metadata injection.

## Requirements

- OJS main (the unreleased 3.6 line) on this branch; see Branch Compatibility
- PHP 8.2+ (pkp-lib main requires it)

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

## Branch Compatibility

| Branch | OJS Version |
|--------|-------------|
| stable-3_3_0 | OJS 3.3.x |
| stable-3_4_0 | OJS 3.4.x |
| stable-3_5_0 | OJS 3.5.x |
| main | OJS main (3.6, unreleased) |

`main` follows `stable-3_5_0` and differs only where pkp-lib main changed an
API: no `PKP_STRICT_MODE` class aliases and no global `STATUS_*`/`ROLE_ID_*`/
`CONTEXT_SITE` constants, `canEditPublication(Publication, User)`, and new
contributors get the `PERSON` contributor type and the journal's `AUTHOR`
contributor role instead of an author user group (the contributors response
reports `authorContributorRoleId` in place of `authorUserGroupId`).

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

## License

This plugin is licensed under the GNU General Public License v3.0. See [LICENSE](LICENSE) for details.
