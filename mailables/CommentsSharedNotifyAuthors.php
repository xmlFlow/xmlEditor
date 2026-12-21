<?php

/**
 * @file plugins/generic/xmlEditor/mailables/CommentsSharedNotifyAuthors.php
 *
 * @class CommentsSharedNotifyAuthors
 *
 * @brief Tells a submission's authors that comments were shared with them.
 * Editable under Workflow → Emails.
 */

namespace APP\plugins\generic\xmlEditor\mailables;

use APP\submission\Submission;
use PKP\context\Context;
use PKP\mail\Mailable;
use PKP\mail\traits\Configurable;
use PKP\mail\traits\Recipient;
use PKP\security\Role;

class CommentsSharedNotifyAuthors extends Mailable
{
    use Configurable;
    use Recipient;

    protected static ?string $name = 'emails.xmlEditor.commentsShared.name';
    protected static ?string $description = 'emails.xmlEditor.commentsShared.description';
    protected static ?string $emailTemplateKey = 'XMLEDITOR_COMMENTS_SHARED';
    protected static bool $canDisable = false;
    protected static array $groupIds = [self::GROUP_PRODUCTION];
    protected static array $fromRoleIds = [Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT];
    protected static array $toRoleIds = [Role::ROLE_ID_AUTHOR];

    public function __construct(Context $context, Submission $submission)
    {
        parent::__construct([$context, $submission]);
    }

    public static function getDataDescriptions(): array
    {
        return array_merge(parent::getDataDescriptions(), [
            'commentCount' => __('emailTemplate.variable.xmlEditor.commentCount'),
            'commentsUrl' => __('emailTemplate.variable.xmlEditor.commentsUrl'),
        ]);
    }
}
