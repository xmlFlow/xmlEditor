<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsAccess.php
 *
 * @class PubreadyCommentsAccess
 *
 * @brief Who may see and act on the pubReady comments of one submission
 *  (design Q4): an author or an editorial user assigned to it, or a journal
 *  manager / site admin. Pure, so it is tested without OJS; the role ids are
 *  core's (PKP\security\Role::ROLE_ID_*).
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsAccess
{
    private const SITE_ADMIN = 1;
    private const MANAGER = 16;
    private const SUB_EDITOR = 17;
    private const ASSISTANT = 4097;
    private const AUTHOR = 65536;

    private const ASSIGNED_EDITORIAL = [self::MANAGER, self::SUB_EDITOR, self::ASSISTANT];

    /**
     * @param array<int|string> $stageRoleIds roles of the user's stage assignments on this submission
     * @param array<int|string> $contextRoleIds roles of the user in this journal
     *
     * @return 'author'|'editor'|null null = no access, and no call to pubReady
     */
    public static function roleFor(array $stageRoleIds, array $contextRoleIds, bool $isSiteAdmin): ?string
    {
        $stage = array_map('intval', $stageRoleIds);
        $context = array_map('intval', $contextRoleIds);

        // Same order as FileApi::uploaderRole: an editorial assignment names
        // the user before an author assignment does.
        if (array_intersect($stage, self::ASSIGNED_EDITORIAL)) {
            return PubreadyActor::ROLE_EDITOR;
        }
        if (in_array(self::AUTHOR, $stage, true)) {
            return PubreadyActor::ROLE_AUTHOR;
        }
        // Section editors and assistants see only what they are assigned to;
        // a journal manager sees every submission of the journal.
        if ($isSiteAdmin || in_array(self::MANAGER, $context, true) || in_array(self::SITE_ADMIN, $context, true)) {
            return PubreadyActor::ROLE_EDITOR;
        }
        return null;
    }
}
