<?php

/**
 * @file plugins/generic/xmlEditor/WorkflowState.php
 *
 * @class WorkflowState
 *
 * @brief Pure helpers for GET submissions/workflow-state: the id list it
 * accepts and the row it answers per submission.
 *
 * Kept free of PKP classes so it is testable without an OJS bootstrap. The
 * numeric codes are core's (PKPSubmission::STATUS_*, ReviewRound::
 * REVIEW_ROUND_STATUS_*); they are mapped to names here so pubReady never
 * depends on core's integers. Written for the PHP 8.0 that OJS 3.4 still
 * supports (no array_is_list).
 */

namespace APP\plugins\generic\xmlEditor;

final class WorkflowState
{
    /** Most submissions one call may ask for; each costs a few queries. */
    public const MAX_IDS = 100;

    /** A raw value longer than this is refused before it is split. */
    private const MAX_RAW_CHARS = 1200;

    private const MAX_ID = 2147483647;

    private const FIRST_STAGE = 1;
    private const LAST_STAGE = 5;

    private const STATUS_KEYS = [
        1 => 'queued',
        3 => 'published',
        4 => 'declined',
        5 => 'scheduled',
    ];

    private const REVIEW_ROUND_STATUS_KEYS = [
        1 => 'revisionsRequested',
        2 => 'resubmitForReview',
        3 => 'sentToExternal',
        4 => 'accepted',
        5 => 'declined',
        6 => 'pendingReviewers',
        7 => 'pendingReviews',
        8 => 'reviewsReady',
        9 => 'reviewsCompleted',
        10 => 'reviewsOverdue',
        11 => 'revisionsSubmitted',
        12 => 'pendingRecommendations',
        13 => 'recommendationsReady',
        14 => 'recommendationsCompleted',
        15 => 'resubmitForReviewSubmitted',
        16 => 'returnedToReview',
    ];

    /**
     * @param mixed $raw The `ids` query value: "1,2,3" or a list of strings.
     *
     * @return array{ok: true, ids: list<int>}|array{ok: false, status: int, error: string, errorMessage: string}
     */
    public static function parseIds(mixed $raw): array
    {
        if (is_string($raw)) {
            if (strlen($raw) > self::MAX_RAW_CHARS) {
                return self::refuse('Too many ids; send at most ' . self::MAX_IDS . '.');
            }
            $parts = explode(',', $raw);
        } elseif (is_array($raw) && array_values($raw) === $raw) {
            $parts = $raw;
        } else {
            return self::refuse('ids must be a comma-separated list of submission ids.');
        }

        $ids = [];
        foreach ($parts as $part) {
            if (!is_string($part) && !is_int($part)) {
                return self::refuse('ids must be a comma-separated list of submission ids.');
            }
            $part = trim((string) $part);
            if ($part === '' && count($parts) > 1 && is_string($raw)) {
                continue;
            }
            // ASCII digits only: ctype/is_numeric accept forms (1e3, 0x10, " 1")
            // that would change meaning on the way to an int.
            if (!preg_match('/^[1-9][0-9]{0,9}$/D', $part) || (int) $part > self::MAX_ID) {
                return self::refuse('Every id must be a positive integer.');
            }
            $ids[(int) $part] = true;
        }

        if ($ids === []) {
            return self::refuse('ids is required.');
        }
        if (count($ids) > self::MAX_IDS) {
            return self::refuse('Too many ids; send at most ' . self::MAX_IDS . '.');
        }
        return ['ok' => true, 'ids' => array_keys($ids)];
    }

    public static function statusKey(?int $status): string
    {
        return self::STATUS_KEYS[$status ?? 0] ?? 'unknown';
    }

    public static function reviewRoundStatusKey(?int $status): string
    {
        return self::REVIEW_ROUND_STATUS_KEYS[$status ?? 0] ?? 'unknown';
    }

    /**
     * The newest decision. Core's decision Collector in 3.4 sorts by date only
     * (ascending, no other order), so two decisions in the same second are
     * told apart by id here.
     *
     * @param list<array{editDecisionId: int, stageId: mixed, decision: mixed, dateDecided: ?string}> $decisions
     *
     * @return array{decision: int, stageId: ?int, dateDecided: ?string}|null
     */
    public static function latestDecision(array $decisions): ?array
    {
        $newest = null;
        foreach ($decisions as $d) {
            $key = [(string) ($d['dateDecided'] ?? ''), (int) ($d['editDecisionId'] ?? 0)];
            if ($newest === null || $key > $newest[0]) {
                $newest = [$key, $d];
            }
        }
        if ($newest === null) {
            return null;
        }
        $d = $newest[1];
        return [
            'decision' => (int) $d['decision'],
            'stageId' => isset($d['stageId']) && $d['stageId'] !== '' ? (int) $d['stageId'] : null,
            'dateDecided' => isset($d['dateDecided']) && $d['dateDecided'] !== '' ? (string) $d['dateDecided'] : null,
        ];
    }

    /**
     * @param list<array{stageId: int, round: int, status: ?int}> $reviewRounds The latest round of each review stage that had one.
     * @param array{decision: int, stageId: ?int, dateDecided: ?string}|null $lastDecision The newest decision.
     */
    public static function row(
        int $submissionId,
        ?int $status,
        ?int $stageId,
        ?string $dateLastActivity,
        array $reviewRounds,
        ?array $lastDecision,
    ): array {
        return [
            'submissionId' => $submissionId,
            'status' => self::statusKey($status),
            'stageId' => self::stageOrNull($stageId),
            'dateLastActivity' => $dateLastActivity,
            'reviewRounds' => self::reviewRounds($reviewRounds),
            'lastDecision' => $lastDecision === null ? null : [
                'decision' => (int) $lastDecision['decision'],
                'stageId' => self::stageOrNull($lastDecision['stageId']),
                'dateDecided' => $lastDecision['dateDecided'],
            ],
        ];
    }

    /** One entry per review stage, ordered by stage; a round outside the workflow is dropped. */
    private static function reviewRounds(array $rounds): array
    {
        $out = [];
        foreach ($rounds as $r) {
            $stage = self::stageOrNull($r['stageId']);
            if ($stage === null) {
                continue;
            }
            $out[$stage] = ['stageId' => $stage, 'round' => (int) $r['round'], 'status' => self::reviewRoundStatusKey($r['status'])];
        }
        ksort($out);
        return array_values($out);
    }

    private static function stageOrNull(?int $stageId): ?int
    {
        return $stageId !== null && $stageId >= self::FIRST_STAGE && $stageId <= self::LAST_STAGE ? $stageId : null;
    }

    /** @return array{ok: false, status: int, error: string, errorMessage: string} */
    private static function refuse(string $message): array
    {
        return ['ok' => false, 'status' => 400, 'error' => 'invalid_ids', 'errorMessage' => $message];
    }
}
