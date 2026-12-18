<?php

/**
 * FileApi.php — pure helpers behind the `files/*` and `genres` API routes
 * (file API level 4). No OJS bootstrap needed; unit-tested with plain PHPUnit.
 * Everything that touches the DB, the file store or the request stays in the
 * API controller.
 */

namespace APP\plugins\generic\xmlEditor;

class FileApi
{
    /** Reported as `fileApi` by files/* and system/info. pubReady checks it. */
    public const LEVEL = 4;

    /** Largest decoded upload accepted by POST files/* (50 MiB). */
    public const MAX_BYTES = 52428800;

    // Role ids as stored in user_groups.role_id; unchanged from OJS 3.3 to 3.6.
    public const ROLE_SITE_ADMIN = 1;
    public const ROLE_MANAGER = 16;
    public const ROLE_SUB_EDITOR = 17;
    public const ROLE_REVIEWER = 4096;
    public const ROLE_ASSISTANT = 4097;
    public const ROLE_AUTHOR = 65536;

    // SubmissionFile::SUBMISSION_FILE_* ids; unchanged from OJS 3.3 to 3.6.
    public const FILE_STAGE_REVIEW_ATTACHMENT = 5;

    /**
     * Workflow stage => file stages listed for it. Dependent (17), query (18)
     * and note (3) files are left out on purpose: they belong to another file
     * or to a discussion, not to the stage.
     */
    public const STAGE_FILE_STAGES = [
        1 => [2],
        2 => [19, 20],
        3 => [4, 5, 15],
        4 => [6, 9],
        5 => [11, 10],
    ];

    public const UPLOAD_FILE_STAGES = [2, 6, 9, 10, 11];

    /** Review files are versioned by OJS through review rounds, never in place. */
    public const REVIEW_FILE_STAGES = [4, 5, 15, 19, 20];

    private const EDITORIAL_ROLES = [self::ROLE_SITE_ADMIN, self::ROLE_MANAGER, self::ROLE_SUB_EDITOR, self::ROLE_ASSISTANT];

    /** `?stages=1,3` => [1, 3]; absent or empty => all five. Unknown ids are dropped. */
    public static function parseStages(?string $query): array
    {
        if ($query === null || trim($query) === '') {
            return array_keys(self::STAGE_FILE_STAGES);
        }
        $stages = [];
        foreach (explode(',', $query) as $part) {
            $part = trim($part);
            if (ctype_digit($part) && isset(self::STAGE_FILE_STAGES[(int) $part])) {
                $stages[(int) $part] = (int) $part;
            }
        }
        ksort($stages);
        return array_values($stages);
    }

    /** @param int[] $stageIds */
    public static function fileStagesFor(array $stageIds): array
    {
        $fileStages = [];
        foreach ($stageIds as $stageId) {
            foreach (self::STAGE_FILE_STAGES[$stageId] ?? [] as $fileStage) {
                $fileStages[] = $fileStage;
            }
        }
        return array_values(array_unique($fileStages));
    }

    /** Workflow stage of a listed file stage; null for file stages the API never exposes. */
    public static function stageIdFor(int $fileStage): ?int
    {
        foreach (self::STAGE_FILE_STAGES as $stageId => $fileStages) {
            if (in_array($fileStage, $fileStages, true)) {
                return $stageId;
            }
        }
        return null;
    }

    public static function canUploadTo(int $fileStage): bool
    {
        return in_array($fileStage, self::UPLOAD_FILE_STAGES, true);
    }

    public static function canReviseIn(int $fileStage): bool
    {
        return in_array($fileStage, self::UPLOAD_FILE_STAGES, true);
    }

    /**
     * Strict base64 (a `data:…;base64,` prefix is allowed) => bytes, or null
     * with $error = 'invalid_data' | 'file_too_large'. An encoded string that
     * cannot fit the limit is refused before it is decoded.
     */
    public static function decodeData(mixed $data, ?string &$error, int $maxBytes = self::MAX_BYTES): ?string
    {
        $error = null;
        if (!is_string($data) || $data === '') {
            $error = 'invalid_data';
            return null;
        }
        $data = preg_replace('#^data:[^,]*;base64,#i', '', $data);
        $data = preg_replace('/\s+/', '', $data);
        if (strlen($data) > intdiv($maxBytes + 2, 3) * 4) {
            $error = 'file_too_large';
            return null;
        }
        $bytes = base64_decode($data, true);
        if ($bytes === false || $bytes === '') {
            $error = 'invalid_data';
            return null;
        }
        if (strlen($bytes) > $maxBytes) {
            $error = 'file_too_large';
            return null;
        }
        return $bytes;
    }

    /** A client-sent file name reduced to a plain base name (no path, no control characters, ≤ 255 characters). */
    public static function cleanName(mixed $name): ?string
    {
        if (!is_string($name)) {
            return null;
        }
        $name = str_replace('\\', '/', $name);
        $name = substr($name, (int) strrpos('/' . $name, '/'));
        $name = preg_replace('/[\x00-\x1f\x7f]/u', '', $name) ?? '';
        $name = trim($name, " .\t");
        if ($name === '') {
            return null;
        }
        return mb_substr($name, 0, 255);
    }

    /** Lower-case extension for the stored file; `bin` unless it is short and alphanumeric. */
    public static function extension(string $name): string
    {
        $dot = strrpos($name, '.');
        $extension = $dot === false ? '' : strtolower(substr($name, $dot + 1));
        return preg_match('/^[a-z0-9]{1,10}$/', $extension) ? $extension : 'bin';
    }

    /**
     * MIME type of an upload, read from its bytes; the client's type is never
     * used. $ambiguousMap is core's PKPString::getAmbiguousExtensionsMap(),
     * which only refines a detected container type (zip => docx and the like).
     */
    public static function detectMimetype(string $bytes, string $extension, array $ambiguousMap): string
    {
        $detected = class_exists(\finfo::class) ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) : null;
        return self::refineMimetype($detected === false ? null : $detected, $extension, $ambiguousMap);
    }

    public static function refineMimetype(?string $detected, string $extension, array $ambiguousMap): string
    {
        if ($detected === null || $detected === '') {
            return 'application/octet-stream';
        }
        $key = strtolower($extension) . ':' . $detected;
        return isset($ambiguousMap[$key]) && is_string($ambiguousMap[$key]) ? $ambiguousMap[$key] : $detected;
    }

    /** `attachment` header with an ASCII fallback and the RFC 5987 UTF-8 name. */
    public static function contentDisposition(string $name): string
    {
        $ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);
        if ($ascii === null || trim($ascii, '_ ') === '') {
            $ascii = 'file';
        }
        return 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name);
    }

    /** @param int[] $roleIds */
    public static function hasEditorialRole(array $roleIds): bool
    {
        return (bool) array_intersect(array_map('intval', $roleIds), self::EDITORIAL_ROLES);
    }

    /**
     * Role the uploader had on this submission. Names and e-mails are never
     * reported; a review file a reviewer uploaded says only "reviewer".
     *
     * @param int[] $stageRoleIds roles of the uploader's stage assignments on the submission
     * @param int[] $contextRoleIds roles of the uploader in the journal (site admin included)
     */
    public static function uploaderRole(?int $uploaderId, int $fileStage, array $stageRoleIds, bool $isReviewer, array $contextRoleIds): ?string
    {
        if (!$uploaderId) {
            return null;
        }
        if ($isReviewer && in_array($fileStage, self::REVIEW_FILE_STAGES, true)) {
            return 'reviewer';
        }
        if (self::hasEditorialRole($stageRoleIds)) {
            return 'editor';
        }
        if (in_array(self::ROLE_AUTHOR, array_map('intval', $stageRoleIds), true)) {
            return 'author';
        }
        if ($isReviewer) {
            return 'reviewer';
        }
        if (self::hasEditorialRole($contextRoleIds)) {
            return 'editor';
        }
        return 'other';
    }

    /** OJS 'Y-m-d H:i:s' (server time zone) => ISO 8601; null when absent or unparsable. */
    public static function isoDate(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value))->format(DATE_ATOM);
        } catch (\Exception $e) {
            return null;
        }
    }

    public static function listItem(
        mixed $id,
        ?string $name,
        mixed $fileStage,
        mixed $genreId,
        ?string $genreName,
        mixed $reviewRoundId,
        ?string $mimetype,
        mixed $updatedAt,
        mixed $revisions,
        ?string $uploaderRole
    ): array {
        return [
            'id' => (int) $id,
            'name' => (string) $name,
            'fileStage' => (int) $fileStage,
            'stageId' => self::stageIdFor((int) $fileStage),
            'genreId' => $genreId ? (int) $genreId : null,
            'genreName' => $genreId && $genreName !== null && $genreName !== '' ? $genreName : null,
            'reviewRoundId' => $reviewRoundId ? (int) $reviewRoundId : null,
            'chapterId' => null,
            'mimetype' => (string) $mimetype,
            'updatedAt' => self::isoDate($updatedAt),
            'revisions' => (int) $revisions,
            'uploaderRole' => $uploaderRole,
        ];
    }

    public static function genreRow(mixed $id, ?string $name, mixed $category): array
    {
        return ['id' => (int) $id, 'name' => (string) $name, 'category' => (int) $category];
    }
}
