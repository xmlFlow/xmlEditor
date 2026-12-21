<?php

/**
 * classes/PubreadyCommentsView.inc.php
 *
 * pubReady's list answer (contract §3.1/§3.2) as plain strings for the
 * comments page, and the HTML of the dashboard entry.
 *
 * pubReady's data is treated as untrusted: anything of the wrong type is
 * dropped. The template escapes every string; entryHtml() escapes itself.
 * Pure: no OJS classes.
 */
class PubreadyCommentsView
{
    private const STATUSES = ['open', 'resolved', 'wont_fix'];

    /**
     * @param mixed $data the decoded list answer
     * @return array {openCount: int, comments: array[]}
     */
    public static function fromList($data)
    {
        $out = ['openCount' => 0, 'comments' => []];
        if (!is_array($data) || !isset($data['comments']) || !is_array($data['comments'])) {
            return $out;
        }
        $count = self::openCount($data);
        $out['openCount'] = $count === null ? 0 : $count;
        foreach ($data['comments'] as $comment) {
            $row = self::comment($comment);
            if ($row !== null) {
                $row['number'] = count($out['comments']) + 1;
                $out['comments'][] = $row;
            }
        }
        return $out;
    }

    /**
     * The comments of one tab of the page and what the progress box needs.
     *
     * @param array $comments fromList()['comments']
     * @param mixed $show 'open' | 'resolved'; anything else is 'open'
     * @return array {show, shown, openTotal, closedTotal, total, percent}
     */
    public static function page(array $comments, $show)
    {
        $show = $show === 'resolved' ? 'resolved' : 'open';
        $open = [];
        $closed = [];
        foreach ($comments as $comment) {
            if (!empty($comment['isOpen'])) {
                $open[] = $comment;
            } else {
                $closed[] = $comment;
            }
        }
        $total = count($comments);
        return [
            'show' => $show,
            'shown' => $show === 'open' ? $open : $closed,
            'openTotal' => count($open),
            'closedTotal' => count($closed),
            'total' => $total,
            'percent' => $total === 0 ? 0 : (int) round(count($closed) * 100 / $total),
        ];
    }

    /** Up to two letters for the avatar; '?' when the name has none. */
    public static function initials($name)
    {
        $letters = [];
        foreach (preg_split('/\s+/u', trim((string) $name)) ?: [] as $word) {
            // Titles like "Dr." or "Prof." are no part of the initials.
            if ($word === '' || substr($word, -1) === '.') {
                continue;
            }
            if (preg_match('/[\p{L}\p{N}]/u', $word, $m)) {
                $letters[] = $m[0];
            }
        }
        if (!$letters) {
            return '?';
        }
        $pick = count($letters) === 1 ? $letters[0] : $letters[0] . $letters[count($letters) - 1];
        return mb_strtoupper($pick, 'UTF-8');
    }

    /** @return int|null the open count, null when the answer has none */
    public static function openCount($data)
    {
        if (!is_array($data) || !isset($data['openCount']) || !is_int($data['openCount']) || $data['openCount'] < 0) {
            return null;
        }
        return $data['openCount'];
    }

    /**
     * The tab added to the author dashboard / workflow page through
     * Template::Workflow.
     *
     * @param string $url the comments page
     * @param mixed $labelWithCount translated, with {$count}
     * @param mixed $labelPlain translated, used when the count is unknown
     * @param mixed $linkText translated
     * @param mixed $unavailableText translated
     * @param int|null $openCount null = pubReady did not answer
     * @return string escaped HTML, or '' when a text is missing
     */
    public static function entryHtml($url, $labelWithCount, $labelPlain, $linkText, $unavailableText, $openCount)
    {
        $label = $openCount === null ? $labelPlain : $labelWithCount;
        if (!self::isText($label) || !self::isText($linkText) || ($openCount === null && !self::isText($unavailableText))) {
            return '';
        }
        if ($openCount !== null) {
            $label = str_replace('{$count}', (string) (int) $openCount, $label);
        }
        $body = '';
        if ($openCount === null) {
            $body .= '<p>' . self::e($unavailableText) . '</p>';
        }
        $body .= '<p><a href="' . self::e($url) . '">' . self::e($linkText) . '</a></p>';
        // v-pre: the page is a Vue template, which would evaluate {{ }}.
        return '<tab id="xmlEditorPubreadyComments" label="' . self::e($label) . '">'
            . '<div class="xmlEditor-pubready-comments" v-pre>' . $body . '</div>'
            . '</tab>';
    }

    private static function comment($c)
    {
        if (!is_array($c) || !isset($c['id'], $c['status'])
            || !is_string($c['id']) || !preg_match('/\A[A-Za-z0-9-]{1,36}\z/', $c['id'])
            || !in_array($c['status'], self::STATUSES, true)) {
            return null;
        }
        $resolved = null;
        if ($c['status'] !== 'open' && isset($c['resolved']) && is_array($c['resolved'])) {
            $r = $c['resolved'];
            $resolved = [
                'byName' => self::str($r, 'byName'),
                'at' => self::date(self::str($r, 'at')),
                'atTs' => self::timestamp(self::str($r, 'at')),
                'viaOjs' => isset($r['via']) && $r['via'] === 'ojs',
                'note' => self::str($r, 'note'),
            ];
        }
        $replies = [];
        if (isset($c['replies']) && is_array($c['replies'])) {
            foreach ($c['replies'] as $reply) {
                if (!is_array($reply) || !isset($reply['content']) || !is_string($reply['content'])) {
                    continue;
                }
                $replies[] = [
                    'authorName' => self::str($reply, 'authorName'),
                    'authorInitials' => self::initials(self::str($reply, 'authorName')),
                    'content' => $reply['content'],
                    'createdAt' => self::date(self::str($reply, 'createdAt')),
                    'createdAtTs' => self::timestamp(self::str($reply, 'createdAt')),
                    'viaOjs' => isset($reply['via']) && $reply['via'] === 'ojs',
                ];
            }
        }
        $sectionId = self::str($c, 'sectionId');
        return [
            'id' => $c['id'],
            'status' => $c['status'],
            'isOpen' => $c['status'] === 'open',
            'quotedText' => self::str($c, 'quotedText'),
            'sectionId' => $sectionId === '' ? null : $sectionId,
            'content' => self::str($c, 'content'),
            'authorName' => self::str($c, 'authorName'),
            'authorInitials' => self::initials(self::str($c, 'authorName')),
            'createdAt' => self::date(self::str($c, 'createdAt')),
            'createdAtTs' => self::timestamp(self::str($c, 'createdAt')),
            'resolved' => $resolved,
            'replies' => $replies,
        ];
    }

    private static function str(array $a, $key)
    {
        return isset($a[$key]) && is_string($a[$key]) ? $a[$key] : '';
    }

    /** ISO 8601 UTC → "YYYY-MM-DD HH:MM UTC"; anything else → ''. */
    private static function date($iso)
    {
        if (!preg_match('/\A(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}):\d{2}(?:\.\d{1,3})?Z\z/', $iso, $m)) {
            return '';
        }
        return $m[1] . ' ' . $m[2] . ' UTC';
    }

    /**
     * ISO 8601 UTC → Unix time, for OJS's own date format in the template;
     * anything else → null (the template then prints the date() string).
     */
    private static function timestamp($iso)
    {
        if (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.\d{1,3})?Z\z/', $iso, $m)) {
            return null;
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59) {
            return null;
        }
        return gmmktime((int) $m[4], (int) $m[5], (int) $m[6], (int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private static function isText($value)
    {
        return is_string($value) && trim($value) !== '' && strncmp($value, '##', 2) !== 0;
    }

    private static function e($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
