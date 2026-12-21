<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsClient.php
 *
 * @class PubreadyCommentsClient
 *
 * @brief Calls the pubReady author-comments API (contract §3) with signed
 * requests. Never throws for a pubReady or network failure: every method
 * answers {ok, status, data, error}. The caller has already authorised the
 * OJS user (contract §5) before it builds the actor.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsClient
{
    public const BASE_PATH = '/api/ojs-plugin/v1';
    public const DEFAULT_TIMEOUT = 5.0;

    private const MAX_ID = 2147483647;
    private const ROLES = ['author', 'editor'];

    /** Codes from contract §4; anything else is reported as http_<status>. */
    private const KNOWN_ERRORS = [
        'invalid_actor', 'invalid_json', 'unknown_field', 'invalid_content', 'invalid_note',
        'timestamp_out_of_window', 'nonce_reused', 'not_found', 'submission_ambiguous',
        'comment_not_open', 'comment_not_closed', 'body_too_large', 'rate_limited',
        'ojs_comments_unavailable', 'internal_error',
    ];

    /** @var callable(): int */
    private $clock;

    /** @var callable(): string */
    private $nonce;

    public function __construct(
        private PubreadyCommentsConfig $config,
        private PubreadyHttpTransport $transport,
        ?callable $clock = null,
        ?callable $nonce = null,
    ) {
        $this->clock = $clock ?? 'time';
        $this->nonce = $nonce ?? [PubreadyCommentsSigner::class, 'nonce'];
    }

    /** @param array{ojsUserId: int, name: string, role: string} $actor */
    public function listComments(int $submissionId, array $actor, float $timeout = self::DEFAULT_TIMEOUT): array
    {
        if (!self::validSubmissionId($submissionId)) {
            return self::localFailure('invalid_request');
        }
        return $this->call('GET', "/submissions/{$submissionId}/comments/", $actor, '', $timeout);
    }

    public function reply(int $submissionId, string $commentId, array $actor, string $content): array
    {
        $body = self::encode(['content' => $content]);
        if ($body === null) {
            return self::localFailure('invalid_content');
        }
        return $this->commentAction($submissionId, $commentId, 'replies', $actor, $body);
    }

    public function resolve(int $submissionId, string $commentId, array $actor, ?string $note): array
    {
        $body = ($note === null || $note === '') ? '{}' : self::encode(['note' => $note]);
        if ($body === null) {
            return self::localFailure('invalid_note');
        }
        return $this->commentAction($submissionId, $commentId, 'resolve', $actor, $body);
    }

    public function reopen(int $submissionId, string $commentId, array $actor): array
    {
        return $this->commentAction($submissionId, $commentId, 'reopen', $actor, '{}');
    }

    /**
     * One line for the PHP error log: action, submission id, status, code and
     * a hint. Never the secret, a body or comment text.
     */
    public static function logLine(string $action, int $submissionId, array $result): string
    {
        $hint = match (true) {
            $result['error'] === 'timestamp_out_of_window' => ' (check the server clock)',
            $action === 'list' && $result['status'] === 404 => ' (check the pubReady journal id and secret)',
            $result['error'] === 'unreachable' => ' (pubReady could not be reached)',
            default => '',
        };
        return sprintf(
            'xmlEditor: pubReady comments %s failed for submission %d: status %d, %s%s',
            $action,
            $submissionId,
            (int) $result['status'],
            (string) $result['error'],
            $hint
        );
    }

    private function commentAction(int $submissionId, string $commentId, string $action, array $actor, string $body): array
    {
        if (!self::validSubmissionId($submissionId) || preg_match('/^[A-Za-z0-9-]{1,36}$/D', $commentId) !== 1) {
            return self::localFailure('invalid_request');
        }
        return $this->call('POST', "/submissions/{$submissionId}/comments/{$commentId}/{$action}/", $actor, $body, self::DEFAULT_TIMEOUT);
    }

    private function call(string $method, string $relativePath, array $actor, string $body, float $timeout): array
    {
        if (!self::validActor($actor)) {
            return self::localFailure('invalid_request');
        }
        $path = self::BASE_PATH . $relativePath;
        $headers = PubreadyCommentsSigner::headers(
            $this->config->keyBytes,
            $this->config->journalId,
            $method,
            $path,
            (string) ($this->clock)(),
            ($this->nonce)(),
            $actor,
            $body
        );

        try {
            $response = $this->transport->send($method, $this->config->baseUrl . $path, $headers, $body, $timeout);
        } catch (\RuntimeException) {
            return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'unreachable'];
        }

        $status = (int) $response['status'];
        $decoded = json_decode((string) $response['body'], true);
        $isObject = is_array($decoded) && ($decoded === [] ? false : !array_is_list($decoded));

        if ($status >= 200 && $status < 300) {
            return $isObject
                ? ['ok' => true, 'status' => $status, 'data' => $decoded, 'error' => null]
                : ['ok' => false, 'status' => $status, 'data' => null, 'error' => 'invalid_response'];
        }

        $code = $isObject && in_array($decoded['error'] ?? null, self::KNOWN_ERRORS, true)
            ? $decoded['error']
            : 'http_' . $status;
        return ['ok' => false, 'status' => $status, 'data' => null, 'error' => $code];
    }

    private static function encode(array $payload): ?string
    {
        try {
            return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }

    private static function validSubmissionId(int $id): bool
    {
        return $id >= 1 && $id <= self::MAX_ID;
    }

    private static function validActor(array $actor): bool
    {
        return is_int($actor['ojsUserId'] ?? null)
            && self::validSubmissionId($actor['ojsUserId'])
            && is_string($actor['name'] ?? null)
            && trim($actor['name']) !== ''
            // Invalid UTF-8 would make the actor JSON throw: refuse it here.
            && mb_check_encoding($actor['name'], 'UTF-8')
            && in_array($actor['role'] ?? null, self::ROLES, true);
    }

    private static function localFailure(string $code): array
    {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => $code];
    }
}
