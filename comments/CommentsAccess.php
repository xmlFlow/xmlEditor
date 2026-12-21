<?php

/**
 * @file plugins/generic/xmlEditor/comments/CommentsAccess.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CommentsAccess
 *
 * @brief Decides whether an OJS user may see a submission's shared pubReady
 *  comments, and as which role (design Q4). Pure: the handler reads the
 *  roles from OJS and passes them in, so the rule is testable without OJS.
 */

namespace APP\plugins\generic\xmlEditor\comments;

class CommentsAccess
{
    // Same values as PKP\security\Role (pinned by CommentsAccessTest).
    public const ROLE_ID_SITE_ADMIN = 1;
    public const ROLE_ID_MANAGER = 16;
    public const ROLE_ID_SUB_EDITOR = 17;
    public const ROLE_ID_ASSISTANT = 4097;
    public const ROLE_ID_AUTHOR = 65536;

    public const ROLE_AUTHOR = 'author';
    public const ROLE_EDITOR = 'editor';

    private const EDITORIAL_STAGE_ROLES = [self::ROLE_ID_MANAGER, self::ROLE_ID_SUB_EDITOR, self::ROLE_ID_ASSISTANT];

    /**
     * @param bool $sameContext the submission belongs to the journal of the request
     * @param bool $isSiteAdmin the user is a site administrator
     * @param bool $isContextManager the user holds the manager role in this journal
     * @param array<int|string> $stageRoleIds role ids of the user's stage assignments on this submission
     * @return ?string 'editor', 'author', or null when the user may not see the comments
     */
    public static function roleFor(bool $sameContext, bool $isSiteAdmin, bool $isContextManager, array $stageRoleIds): ?string
    {
        if (!$sameContext) {
            return null;
        }
        $stageRoleIds = array_map('intval', $stageRoleIds);
        // Editorial rights win: an editor who also co-authored acts as editor.
        if ($isSiteAdmin || $isContextManager || array_intersect(self::EDITORIAL_STAGE_ROLES, $stageRoleIds)) {
            return self::ROLE_EDITOR;
        }
        if (in_array(self::ROLE_ID_AUTHOR, $stageRoleIds, true)) {
            return self::ROLE_AUTHOR;
        }
        return null;
    }

    /**
     * The actor signed into every request (contract §2.3): the OJS user id,
     * a name of 1–255 code points without control characters, and the role
     * roleFor() gave.
     *
     * @return ?array{ojsUserId: int, name: string, role: string}
     */
    public static function actor(int $userId, string $fullName, string $username, string $role): ?array
    {
        if ($userId < 1 || $userId > 2147483647 || !in_array($role, [self::ROLE_AUTHOR, self::ROLE_EDITOR], true)) {
            return null;
        }
        $name = self::cleanName($fullName);
        if ($name === '') {
            $name = self::cleanName($username);
        }
        if ($name === '') {
            return null;
        }
        return ['ojsUserId' => $userId, 'name' => $name, 'role' => $role];
    }

    private static function cleanName(string $name): string
    {
        if (!mb_check_encoding($name, 'UTF-8')) {
            $name = mb_convert_encoding($name, 'UTF-8', 'UTF-8');
        }
        $name = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $name));
        return mb_substr($name, 0, 255, 'UTF-8');
    }
}
