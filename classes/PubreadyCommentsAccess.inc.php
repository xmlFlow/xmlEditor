<?php

/**
 * classes/PubreadyCommentsAccess.inc.php
 *
 * Who may see and answer pubReady comments on a submission (design Q4), and
 * the actor the plugin signs for them (contract §2.3).
 *
 * Pure: role ids are core's ROLE_ID_* values, passed in by the caller.
 */
class PubreadyCommentsAccess
{
    /** ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT */
    public const EDITORIAL_ROLES = [0x10, 0x11, 0x1001];

    public const ROLE_MANAGER = 0x10;

    public const ROLE_AUTHOR = 0x10000;

    public const MAX_NAME = 255;

    /**
     * @param array $contextRoleIds the user's roles in the submission's context
     * @param array $stageRoleIds roles of the user's stage assignments on the submission
     * @return string|null 'editor', 'author', or null = no access
     */
    public static function roleFor(array $contextRoleIds, array $stageRoleIds)
    {
        $stage = array_map('intval', $stageRoleIds);
        $context = array_map('intval', $contextRoleIds);

        // The part the user plays on this very submission comes first, so a
        // manager who wrote the submission answers as its author.
        if (array_intersect($stage, self::EDITORIAL_ROLES)) {
            return 'editor';
        }
        if (in_array(self::ROLE_AUTHOR, $stage, true)) {
            return 'author';
        }
        // Context-wide managers see every submission of their journal in OJS.
        // Sub-editors and assistants need an assignment.
        if (in_array(self::ROLE_MANAGER, $context, true)) {
            return 'editor';
        }
        return null;
    }

    /**
     * @param mixed $fullName the user's OJS full name
     * @param mixed $username used when the full name is empty
     * @return array|null {ojsUserId, name, role}
     */
    public static function actor($ojsUserId, $fullName, $username, $role)
    {
        $id = (int) $ojsUserId;
        if ($id < 1 || $id > 2147483647 || !in_array($role, ['author', 'editor'], true)) {
            return null;
        }
        $name = self::cleanName($fullName);
        if ($name === '') {
            $name = self::cleanName($username);
        }
        if ($name === '') {
            return null;
        }
        return ['ojsUserId' => $id, 'name' => $name, 'role' => $role];
    }

    private static function cleanName($value)
    {
        if (!is_string($value) || !preg_match('//u', $value)) {
            return '';
        }
        $value = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $value));
        return mb_substr($value, 0, self::MAX_NAME, 'UTF-8');
    }
}
