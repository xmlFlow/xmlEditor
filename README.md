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

## Branch Compatibility

| Branch | OJS Version |
|--------|-------------|
| stable-3_3_0 | OJS 3.3.x |
| stable-3_4_0 | OJS 3.4.x |
| stable-3_5_0 | OJS 3.5.x |

## Comment e-mails

OJS sends the e-mails about pubReady author comments; pubReady never mails
and never sends e-mail addresses. Needs OJS 3.4 or later (built for OJS main).

| Template | Sent to | When |
|----------|---------|------|
| `XMLEDITOR_COMMENTS_SHARED` | The authors assigned to the submission | pubReady reports that editors shared comments |
| `XMLEDITOR_COMMENTS_AUTHOR_ACTION` | The editors (managers, section editors) assigned to the submission | An author replied to, resolved or reopened a comment. If no editor is assigned, nobody is mailed |

- Both have English and German default texts and a link to the plugin's
  comments page (`xmlEditor/comments/<submissionId>`). Edit them under
  Workflow → Emails. Each mail is logged on the submission.
- Each person gets their own mail. Disabled accounts are skipped.
- pubReady calls
  `POST /<journal>/api/v1/xmlEditor/submissions/<submissionId>/comment-notice`
  with body `{"kind": "shared", "count": 3}`, using an API token of a
  journal manager, section editor or assistant. The answer is
  `{"sent": <number of mails>}`. Errors: 400 (bad body), 403 (role), 404
  (submission not in this journal), 413 (body over 4 KB).
- If a mail cannot be sent, the error goes to the PHP error log, without
  addresses. The comment action still succeeds.

## License

This plugin is licensed under the GNU General Public License v3.0. See [LICENSE](LICENSE) for details.
