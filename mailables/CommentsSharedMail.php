<?php

/**
 * @file plugins/generic/xmlEditor/mailables/CommentsSharedMail.php
 *
 * @class CommentsSharedMail
 *
 * @brief To the authors: the editorial team shared comments on the manuscript.
 *  Listed under Workflow > Emails, so the journal can edit the text.
 */

namespace APP\plugins\generic\xmlEditor\mailables;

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
    protected static array $groupIds = [self::GROUP_PRODUCTION];
    protected static array $fromRoleIds = [self::FROM_SYSTEM];
    protected static array $toRoleIds = [Role::ROLE_ID_AUTHOR];

    /**
     * @param array $variables commentCount, commentsUrl; already escaped
     *  (CommentMailer::sharedVariables)
     */
    public function __construct(Context $context, Submission $submission, array $variables = [])
    {
        parent::__construct([$context, $submission]);
        $this->addData($variables);
    }

    public static function getDataDescriptions(): array
    {
        return array_merge(parent::getDataDescriptions(), [
            'commentCount' => __('plugins.generic.xmlEditor.commentMail.variable.commentCount'),
            'commentsUrl' => __('plugins.generic.xmlEditor.commentMail.variable.commentsUrl'),
        ]);
    }
}
