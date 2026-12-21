<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyActor.php
 *
 * @class PubreadyActor
 *
 * @brief The acting OJS user that a signed request names (pubReady contract
 *  §2.3). The plugin builds it only after it has authorised the user on the
 *  submission; pubReady trusts it because the request is signed.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyActor
{
    public const ROLE_AUTHOR = 'author';
    public const ROLE_EDITOR = 'editor';

    private const MAX_ID = 2147483647;
    private const MAX_NAME_CODE_POINTS = 255;

    private function __construct(private int $ojsUserId, private string $name, private string $role)
    {
    }

    /** Null when the id or role is out of contract or the name is empty after cleaning. */
    public static function create(int $ojsUserId, string $name, string $role): ?self
    {
        if ($ojsUserId < 1 || $ojsUserId > self::MAX_ID) {
            return null;
        }
        if ($role !== self::ROLE_AUTHOR && $role !== self::ROLE_EDITOR) {
            return null;
        }
        $name = self::cleanName($name);
        if ($name === '') {
            return null;
        }
        return new self($ojsUserId, $name, $role);
    }

    public function ojsUserId(): int
    {
        return $this->ojsUserId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function role(): string
    {
        return $this->role;
    }

    /** base64url (no padding) of the compact actor JSON in contract key order. */
    public function header(): string
    {
        $json = json_encode(
            ['ojsUserId' => $this->ojsUserId, 'name' => $this->name, 'role' => $this->role],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /**
     * pubReady refuses control characters and more than 255 code points, so an
     * odd OJS name is repaired here rather than failing every request.
     */
    private static function cleanName(string $name): string
    {
        $name = mb_scrub($name, 'UTF-8');
        $name = (string) preg_replace('/[\t\n\r]/u', ' ', $name);
        $name = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $name);
        $name = trim($name);
        return mb_substr($name, 0, self::MAX_NAME_CODE_POINTS, 'UTF-8');
    }
}
