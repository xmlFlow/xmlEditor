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

## License

This plugin is licensed under the GNU General Public License v3.0. See [LICENSE](LICENSE) for details.
