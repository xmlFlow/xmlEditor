<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsAccess.php
 *
 * @class PubreadyCommentsAccess
 *
 * @brief Who may read and act on the pubReady comments of one submission,
 * and as which role (pubReady design Q4). Pure: the handler gathers the roles.
 * pubReady trusts this decision, so it must be made before any call.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsAccess
{
    // Core's Role::ROLE_ID_* values, kept here so this class needs no bootstrap.
    private const ROLE_MANAGER = 16;
    private const ROLE_SUB_EDITOR = 17;
    private const ROLE_ASSISTANT = 4097;
    private const ROLE_AUTHOR = 65536;

    private const MAX_NAME = 255;

    /**
     * @param int[] $contextRoleIds Roles the user holds in the submission's journal.
     * @param int[] $assignedRoleIds Roles of the user's stage assignments on this submission.
     *
     * @return 'author'|'editor'|null null = refuse, call nothing.
     */
    public static function roleFor(bool $isSiteAdmin, array $contextRoleIds, array $assignedRoleIds): ?string
    {
        $contextRoleIds = array_map('intval', $contextRoleIds);
        $assignedRoleIds = array_map('intval', $assignedRoleIds);
        // Same rule on every plugin line (3.3, 3.4, 3.5, main): editorial
        // rights win, so a journal manager who co-wrote the submission acts as
        // editor. Section editors and assistants need an assignment.
        if ($isSiteAdmin
            || in_array(self::ROLE_MANAGER, $contextRoleIds, true)
            || array_intersect([self::ROLE_MANAGER, self::ROLE_SUB_EDITOR, self::ROLE_ASSISTANT], $assignedRoleIds) !== []) {
            return 'editor';
        }
        if (in_array(self::ROLE_AUTHOR, $assignedRoleIds, true)) {
            return 'author';
        }
        return null;
    }

    /**
     * The actor sent to pubReady (contract §2.3): no control characters,
     * trimmed, at most 255 code points, never empty. U+2028/U+2029 become
     * spaces too: json_encode writes each as a six-byte escape, and 255 of
     * them would push the actor header past the contract's 2048 characters.
     *
     * @return array{ojsUserId: int, name: string, role: string}
     */
    public static function actor(int $ojsUserId, string $fullName, string $role): array
    {
        $name = preg_replace('/[\x00-\x1F\x7F\x{2028}\x{2029}]+/u', ' ', $fullName) ?? '';
        $name = trim(preg_replace('/ {2,}/', ' ', $name) ?? '');
        $name = mb_substr($name, 0, self::MAX_NAME, 'UTF-8');
        if ($name === '') {
            $name = 'OJS user ' . $ojsUserId;
        }
        return ['ojsUserId' => $ojsUserId, 'name' => $name, 'role' => $role];
    }
}
