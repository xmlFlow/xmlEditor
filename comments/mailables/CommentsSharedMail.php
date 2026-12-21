<?php

/**
 * @file plugins/generic/xmlEditor/comments/mailables/CommentsSharedMail.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CommentsSharedMail
 *
 * @brief Sent to the authors assigned to a submission when the editors shared comments with them.
 *  Editable under Workflow → Emails; texts in locale/<code>/emails.po.
 */

namespace APP\plugins\generic\xmlEditor\comments\mailables;

use APP\submission\Submission;
use PKP\context\Context;
use PKP\mail\Mailable;
use PKP\mail\traits\Configurable;
use PKP\mail\traits\Recipient;
use PKP\security\Role;

class CommentsSharedMail extends Mailable
{
    use Configurable;
    use Recipient;

    protected static ?string $name = 'plugins.generic.xmlEditor.commentMail.shared.name';
    protected static ?string $description = 'plugins.generic.xmlEditor.commentMail.shared.description';
    protected static ?string $emailTemplateKey = 'XMLEDITOR_COMMENTS_SHARED';
    protected static array $groupIds = [self::GROUP_OTHER];
    protected static array $toRoleIds = [Role::ROLE_ID_AUTHOR];

    /** Values are set by CommentMailer, already escaped (CommentMailRules). */
    private const VARIABLES = ['commentCount', 'commentsUrl'];

    public function __construct(Context $context, Submission $submission)
    {
        parent::__construct(func_get_args());
    }

    public static function getDataDescriptions(): array
    {
        $own = [];
        foreach (self::VARIABLES as $variable) {
            $own[$variable] = __('emailTemplate.variable.xmlEditor.' . $variable);
        }
        return array_merge(parent::getDataDescriptions(), $own);
    }
}
