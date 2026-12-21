<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsView.php
 *
 * @class PubreadyCommentsView
 *
 * @brief Turns a pubReady list answer (contract §3.1, §3.2) into the plain
 * values the comments page shows. Only known fields of the expected type are
 * kept; the template still escapes every one of them.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsView
{
    private const STATUSES = ['open', 'resolved', 'wont_fix'];

    /** @return array{openCount: int, comments: list<array>} */
    public static function fromList(array $data): array
    {
        $comments = [];
        foreach (is_array($data['comments'] ?? null) ? $data['comments'] : [] as $raw) {
            $comment = is_array($raw) ? self::comment($raw) : null;
            if ($comment !== null) {
                $comments[] = $comment;
            }
        }
        return ['openCount' => self::openCount($data) ?? 0, 'comments' => $comments];
    }

    /** The open count pubReady reports, else counted from the list, else null. */
    public static function openCount(array $data): ?int
    {
        if (is_int($data['openCount'] ?? null) && $data['openCount'] >= 0) {
            return $data['openCount'];
        }
        if (is_array($data['comments'] ?? null)) {
            return count(array_filter($data['comments'], fn ($c) => is_array($c) && ($c['status'] ?? null) === 'open'));
        }
        return null;
    }

    /**
     * What the comments page shows beyond the list: each comment's number in
     * the whole list, initials for the avatars, display dates and the counts
     * of the Open and Resolved tabs.
     *
     * @param list<array> $comments from fromList()
     * @param \Closure(string): string $formatDate a "Y-m-d H:i UTC" date → the text shown
     * @return array{comments: list<array>, openTotal: int, resolvedTotal: int, total: int, progressPct: int}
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

    private static function comment(array $c): ?array
    {
        if (!is_string($c['id'] ?? null) || preg_match('/^[A-Za-z0-9-]{1,36}$/D', $c['id']) !== 1
            || !in_array($c['status'] ?? null, self::STATUSES, true)
            || !is_string($c['content'] ?? null)) {
            return null;
        }

        $resolved = null;
        if ($c['status'] !== 'open' && is_array($c['resolved'] ?? null)) {
            $r = $c['resolved'];
            $resolved = [
                'byName' => self::text($r['byName'] ?? null) ?: null,
                'at' => self::date($r['at'] ?? null),
                'viaOjs' => ($r['via'] ?? null) === 'ojs',
                'note' => self::text($r['note'] ?? null) ?: null,
            ];
        }

        $replies = [];
        foreach (is_array($c['replies'] ?? null) ? $c['replies'] : [] as $reply) {
            if (!is_array($reply) || !is_string($reply['content'] ?? null)) {
                continue;
            }
            $replies[] = [
                'authorName' => self::text($reply['authorName'] ?? null),
                'content' => $reply['content'],
                'createdAt' => self::date($reply['createdAt'] ?? null),
                'viaOjs' => ($reply['via'] ?? null) === 'ojs',
            ];
        }

        return [
            'id' => $c['id'],
            'status' => $c['status'],
            'isOpen' => $c['status'] === 'open',
            'quotedText' => self::text($c['quotedText'] ?? null),
            'sectionId' => self::text($c['sectionId'] ?? null) ?: null,
            'content' => $c['content'],
            'authorName' => self::text($c['authorName'] ?? null),
            'createdAt' => self::date($c['createdAt'] ?? null),
            'resolved' => $resolved,
            'replies' => $replies,
        ];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** "2026-12-21T09:30:00.000Z" → "2026-12-21 09:30 UTC"; anything else → "". */
    private static function date(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})(:\d{2}(\.\d+)?)?Z$/D', $value, $m) !== 1) {
            return '';
        }
        return $m[1] . ' ' . $m[2] . ' UTC';
    }
}
