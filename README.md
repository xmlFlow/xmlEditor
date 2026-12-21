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

## pubReady author comments

Authors and editors of a submission can read and answer the comments that
pubReady editors shared with them ("Share with author" in pubReady), without
a pubReady account. The plugin talks to pubReady server to server; the
browser never does.

**Set up** (Settings > Website > Plugins > XML Editor > *pubReady comments*):

| Field | Value |
|-------|-------|
| pubReady address | The `https://` origin of your pubReady install, e.g. `https://www.pubready.app` (no path). Plain `http://` is accepted only for `localhost`. |
| pubReady journal ID | Shown in the journal's OJS settings in pubReady. |
| Secret key | The 43-character key pubReady shows once. It is never shown again in OJS; leave the field empty to keep the stored key, paste a new one after rotating it in pubReady. |

Leave all three empty to turn the feature off. The key is kept in the
plugin settings table of the OJS database; anyone with database access can
read it, so rotate it in pubReady if that access leaks.

**Who sees what**: an author of the submission (stage assignment with the
author role), an editor assigned to it (manager, section editor or
assistant) or a journal manager. Everyone else gets 403 and no request is
sent to pubReady. Only comments shared with the author are listed.

**Where**: the OJS 3.6 workflow window shows *pubReady comments (N open)* in
its header, for authors and editors. It leads to
`{journal}/xmlEditor/comments/{submissionId}`, which lists each comment with
the quoted passage, section, replies and status, with *Send reply*, *Mark as
resolved* (optional note) and *Reopen*. If pubReady is unreachable the page
says so; the count is left out and the OJS page itself is unaffected.

**Protocol**: every request is signed with HMAC-SHA256 (method, path,
timestamp, nonce, acting user, body hash) per the pubReady contract
`docs/ojs-author-comments-contract.md` (v1); `tests/fixtures/ojs-plugin-comments/hmac-vectors.json`
holds its test vectors. Requests time out after 5 s (2 s for the count),
never follow redirects and always verify TLS. A failure is written to the PHP
error log with the submission id, status and pubReady error code only; a
`timestamp_out_of_window` error means the OJS server clock is off.

**Tests**: `../../../lib/pkp/lib/vendor/bin/phpunit tests/comments` and
`node --test tests/js/*.test.mjs` from the plugin folder.

## Branch Compatibility

| Branch | OJS Version |
|--------|-------------|
| stable-3_3_0 | OJS 3.3.x |
| stable-3_4_0 | OJS 3.4.x |
| stable-3_5_0 | OJS 3.5.x |

## License

This plugin is licensed under the GNU General Public License v3.0. See [LICENSE](LICENSE) for details.
