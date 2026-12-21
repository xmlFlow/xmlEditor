<?php

/**
 * @file plugins/generic/xmlEditor/mailables/CommentAuthorActionNotifyEditors.php
 *
 * @class CommentAuthorActionNotifyEditors
 *
 * @brief Tells the editors assigned to a submission that an author replied
 * to, resolved or reopened a comment. Editable under Workflow → Emails.
 */

namespace APP\plugins\generic\xmlEditor\mailables;

use APP\submission\Submission;
use PKP\context\Context;
use PKP\mail\Mailable;
use PKP\mail\traits\Configurable;
use PKP\mail\traits\Recipient;
use PKP\security\Role;

class CommentAuthorActionNotifyEditors extends Mailable
{
    use Configurable;
    use Recipient;

    protected static ?string $name = 'emails.xmlEditor.commentsAuthorAction.name';
    protected static ?string $description = 'emails.xmlEditor.commentsAuthorAction.description';
    protected static ?string $emailTemplateKey = 'XMLEDITOR_COMMENTS_AUTHOR_ACTION';
    protected static bool $canDisable = false;
    protected static array $groupIds = [self::GROUP_PRODUCTION];
    protected static array $fromRoleIds = [Role::ROLE_ID_AUTHOR];
    protected static array $toRoleIds = [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR];

    public function __construct(Context $context, Submission $submission)
    {
        parent::__construct([$context, $submission]);
    }

    public static function getDataDescriptions(): array
    {
        return array_merge(parent::getDataDescriptions(), [
            'commentActorName' => __('emailTemplate.variable.xmlEditor.commentActorName'),
            'commentAction' => __('emailTemplate.variable.xmlEditor.commentAction'),
            'commentsUrl' => __('emailTemplate.variable.xmlEditor.commentsUrl'),
        ]);
    }
}
