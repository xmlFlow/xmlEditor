<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsView.php
 *
 * @class PubreadyCommentsView
 *
 * @brief Reads pubReady's comment list (contract §3.1/§3.2) into the plain
 *  arrays the comments template shows. The answer comes from another server,
 *  so only contract fields of the expected type pass; a comment with an id
 *  that could not be posted back is dropped. Escaping stays in the template.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsView
{
    private const STATUSES = ['open', 'resolved', 'wont_fix'];

    /** @return array{openCount: int, comments: list<array<string, mixed>>} */
    public static function fromList(array $data): array
    {
        $comments = [];
        foreach (is_array($data['comments'] ?? null) ? $data['comments'] : [] as $raw) {
            $comment = is_array($raw) ? self::comment($raw) : null;
            if ($comment !== null) {
                $comments[] = $comment;
            }
        }
        $counted = count(array_filter($comments, fn (array $c) => $c['isOpen']));
        $given = $data['openCount'] ?? null;
        return [
            'openCount' => is_int($given) && $given >= 0 ? $given : $counted,
            'comments' => $comments,
        ];
    }

    /** The dashboard count only; 0 when pubReady sent nothing usable. */
    public static function openCount(array $data): int
    {
        return self::fromList($data)['openCount'];
    }

    /**
     * What the comments page shows beyond the list: each comment's number in
     * the whole list, initials for the avatars, display dates and the counts
     * of the Open and Resolved tabs.
     *
     * @param list<array<string, mixed>> $comments from fromList()
     * @param \Closure(string): string $formatDate a "Y-m-d H:i" UTC date → the text shown
     * @return array{comments: list<array<string, mixed>>, openTotal: int, resolvedTotal: int, total: int, progressPct: int}
     */
    public static function forPage(array $comments, \Closure $formatDate): array
    {
        $label = fn (string $date): string => $date === '' ? '' : $formatDate($date);
        $shown = [];
        foreach (array_values($comments) as $i => $comment) {
            $comment['number'] = $i + 1;
            $comment['initials'] = self::initials($comment['authorName']);
            $comment['createdAtLabel'] = $label($comment['createdAt']);
            if ($comment['resolved'] !== null) {
                $comment['resolved']['atLabel'] = $label($comment['resolved']['at']);
            }
            foreach ($comment['replies'] as $r => $reply) {
                $comment['replies'][$r]['initials'] = self::initials($reply['authorName']);
                $comment['replies'][$r]['createdAtLabel'] = $label($reply['createdAt']);
            }
            $shown[] = $comment;
        }
        $total = count($shown);
        $open = count(array_filter($shown, fn (array $c) => $c['isOpen']));
        return [
            'comments' => $shown,
            'openTotal' => $open,
            'resolvedTotal' => $total - $open,
            'total' => $total,
            'progressPct' => $total === 0 ? 0 : (int) round(($total - $open) / $total * 100),
        ];
    }

    /** "Valentina Arros" → "VA"; one name → its first letter; no name → "?". */
    public static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return '?';
        }
        $first = mb_substr($words[0], 0, 1);
        $last = count($words) > 1 ? mb_substr($words[count($words) - 1], 0, 1) : '';
        return mb_strtoupper($first . $last);
    }

    private static function comment(array $raw): ?array
    {
        $id = $raw['id'] ?? null;
        $status = $raw['status'] ?? null;
        if (!is_string($id) || !preg_match('/^[A-Za-z0-9-]{1,36}$/D', $id) || !in_array($status, self::STATUSES, true)) {
            return null;
        }
        $resolved = $raw['resolved'] ?? null;
        $sectionId = self::text($raw['sectionId'] ?? null);
        $replies = [];
        foreach (is_array($raw['replies'] ?? null) ? $raw['replies'] : [] as $reply) {
            if (is_array($reply)) {
                $replies[] = [
                    'id' => self::text($reply['id'] ?? null),
                    'authorName' => self::text($reply['authorName'] ?? null),
                    'content' => self::text($reply['content'] ?? null),
                    'createdAt' => self::date($reply['createdAt'] ?? null),
                    'via' => self::via($reply['via'] ?? null),
                ];
            }
        }
        return [
            'id' => $id,
            'status' => $status,
            'isOpen' => $status === 'open',
            'quotedText' => self::text($raw['quotedText'] ?? null),
            'sectionId' => $sectionId === '' ? null : $sectionId,
            'content' => self::text($raw['content'] ?? null),
            'authorName' => self::text($raw['authorName'] ?? null),
            'createdAt' => self::date($raw['createdAt'] ?? null),
            'resolved' => $status === 'open' || !is_array($resolved) ? null : [
                'byName' => is_string($resolved['byName'] ?? null) && $resolved['byName'] !== '' ? $resolved['byName'] : null,
                'at' => self::date($resolved['at'] ?? null),
                'via' => self::via($resolved['via'] ?? null),
                'note' => is_string($resolved['note'] ?? null) && $resolved['note'] !== '' ? $resolved['note'] : null,
            ],
            'replies' => $replies,
        ];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function via(mixed $value): string
    {
        return $value === 'ojs' ? 'ojs' : 'pubready';
    }

    /** ISO 8601 UTC from pubReady → "Y-m-d H:i" (UTC); '' when it is not one. */
    private static function date(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}):\d{2}(\.\d{1,3})?Z$/D', $value, $m)) {
            return '';
        }
        return $m[1] . ' ' . $m[2];
    }
}
