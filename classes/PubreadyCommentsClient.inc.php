<?php

/**
 * classes/PubreadyCommentsClient.inc.php
 *
 * Signed server-to-server calls to the pubReady comments API
 * (pubReady docs/ojs-author-comments-contract.md, v1).
 *
 * The caller MUST have authorised the OJS user on the submission before any
 * method here is called: pubReady trusts the signed actor as it is.
 *
 * The HTTP client is injected (OJS's Guzzle client in production) so the
 * class is testable without an OJS bootstrap. Neither the secret, the
 * signature nor a body is ever logged.
 */
class PubreadyCommentsClient
{
    public const BASE_PATH = '/api/ojs-plugin/v1';

    public const TIMEOUT_SECONDS = 5;

    public const MAX_CONTENT = 5000;

    public const MAX_NOTE = 2000;

    /** @var object anything with request($method, $url, array $options) */
    private $http;
    private $baseUrl;
    private $journalId;
    private $secret;
    /** @var callable(): int */
    private $clock;
    /** @var callable(): string */
    private $nonceSource;
    /** @var callable(string): void */
    private $log;

    /**
     * @param object $http e.g. Application::get()->getHttpClient()
     * @param string $baseUrl https origin of the pubReady install
     * @param string $journalId pubReady journal id
     * @param string $secret the 43-char base64url secret
     * @param callable|null $clock returns unix seconds; time() by default
     * @param callable|null $nonceSource returns 32 lowercase hex chars
     * @param callable|null $log receives one line per failure; error_log by default
     */
    public function __construct($http, $baseUrl, $journalId, $secret, $clock = null, $nonceSource = null, $log = null)
    {
        $this->http = $http;
        $this->baseUrl = rtrim((string) $baseUrl, '/');
        $this->journalId = (string) $journalId;
        $this->secret = $secret;
        $this->clock = $clock ?: function () {
            return time();
        };
        $this->nonceSource = $nonceSource ?: function () {
            return PubreadyRequestSigner::newNonce();
        };
        $this->log = $log ?: function ($line) {
            error_log($line);
        };
    }

    /**
     * GET …/submissions/{id}/comments/
     *
     * @param array $actor {ojsUserId: int, name: string, role: 'author'|'editor'}
     * @param int|null $timeout seconds; the dashboard count asks for less
     */
    public function listComments($submissionId, array $actor, $timeout = null)
    {
        if (!self::isValidSubmissionId($submissionId)) {
            return self::failure(0, 'invalid_argument');
        }
        return $this->send('GET', '/submissions/' . $submissionId . '/comments/', null, $actor, $submissionId, $timeout);
    }

    /** POST …/comments/{commentId}/replies/ {content} */
    public function reply($submissionId, $commentId, $content, array $actor)
    {
        if (!self::isValidSubmissionId($submissionId) || !self::isValidCommentId($commentId)) {
            return self::failure(0, 'invalid_argument');
        }
        if (!self::isValidText($content, self::MAX_CONTENT)) {
            return self::failure(0, 'invalid_content');
        }
        return $this->send('POST', self::commentPath($submissionId, $commentId, 'replies'), ['content' => $content], $actor, $submissionId);
    }

    /**
     * POST …/comments/{commentId}/resolve/ {note?}
     *
     * @param string|null $note null = no note ({}); '' is sent as is and also means no note
     */
    public function resolve($submissionId, $commentId, $note, array $actor)
    {
        if (!self::isValidSubmissionId($submissionId) || !self::isValidCommentId($commentId)) {
            return self::failure(0, 'invalid_argument');
        }
        if ($note !== null && $note !== '' && !self::isValidText($note, self::MAX_NOTE)) {
            return self::failure(0, 'invalid_note');
        }
        $body = $note === null ? [] : ['note' => $note];
        return $this->send('POST', self::commentPath($submissionId, $commentId, 'resolve'), $body, $actor, $submissionId);
    }

    /** POST …/comments/{commentId}/reopen/ {} */
    public function reopen($submissionId, $commentId, array $actor)
    {
        if (!self::isValidSubmissionId($submissionId) || !self::isValidCommentId($commentId)) {
            return self::failure(0, 'invalid_argument');
        }
        return $this->send('POST', self::commentPath($submissionId, $commentId, 'reopen'), [], $actor, $submissionId);
    }

    /**
     * Contract §3.3: 1..$max code points, at least one non-whitespace
     * character, no control characters other than TAB, LF, CR.
     */
    public static function isValidText($text, $max)
    {
        if (!is_string($text) || $text === '' || !preg_match('//u', $text)) {
            return false;
        }
        if (mb_strlen($text, 'UTF-8') > $max) {
            return false;
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)) {
            return false;
        }
        return (bool) preg_match('/\S/u', $text);
    }

    public static function isValidSubmissionId($id)
    {
        return is_int($id) && $id >= 1 && $id <= 2147483647;
    }

    public static function isValidCommentId($id)
    {
        return is_string($id) && (bool) preg_match('/\A[A-Za-z0-9-]{1,36}\z/', $id);
    }

    private static function commentPath($submissionId, $commentId, $action)
    {
        return '/submissions/' . $submissionId . '/comments/' . $commentId . '/' . $action . '/';
    }

    /**
     * @param array|null $payload null = no body (GET)
     * @return array {ok: bool, status: int, data: array|null, error: string|null}
     */
    private function send($method, $relativePath, $payload, array $actor, $submissionId, $timeout = null)
    {
        $key = PubreadyRequestSigner::decodeSecret($this->secret);
        if ($key === null) {
            $this->logLine($submissionId, 0, 'secret not configured');
            return self::failure(0, 'not_configured');
        }

        $actorHeader = PubreadyRequestSigner::actorHeader(
            isset($actor['ojsUserId']) ? $actor['ojsUserId'] : 0,
            isset($actor['name']) ? $actor['name'] : '',
            isset($actor['role']) ? $actor['role'] : ''
        );
        $body = '';
        if ($payload !== null) {
            // json_encode([]) is "[]"; the contract wants an object.
            $body = $payload === [] ? '{}' : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if ($actorHeader === null || $body === false) {
            return self::failure(0, 'invalid_argument');
        }

        $path = self::BASE_PATH . $relativePath;
        $headers = PubreadyRequestSigner::headers(
            $this->journalId,
            $key,
            $method,
            $path,
            (string) call_user_func($this->clock),
            (string) call_user_func($this->nonceSource),
            $actorHeader,
            $body
        );
        $headers['Accept'] = 'application/json';

        $seconds = $timeout !== null ? (int) $timeout : self::TIMEOUT_SECONDS;
        $options = [
            'headers' => $headers,
            'timeout' => $seconds,
            'connect_timeout' => $seconds,
            'allow_redirects' => false,
            'verify' => true,
            'http_errors' => false,
        ];
        if ($payload !== null) {
            $options['headers']['Content-Type'] = 'application/json';
            // The exact string that was hashed is the one sent.
            $options['body'] = $body;
        }

        try {
            $response = $this->http->request($method, $this->baseUrl . $path, $options);
            $status = (int) $response->getStatusCode();
            $raw = (string) $response->getBody();
        } catch (\Throwable $e) {
            // The exception text can hold the URL, never the secret; keep it short anyway.
            $this->logLine($submissionId, 0, 'unreachable (' . get_class($e) . ')');
            return self::failure(0, null);
        }

        $decoded = json_decode($raw, true);
        if ($status === 200 || $status === 201) {
            if (!is_array($decoded)) {
                $this->logLine($submissionId, $status, 'invalid JSON');
                return self::failure($status, null);
            }
            return ['ok' => true, 'status' => $status, 'data' => $decoded, 'error' => null];
        }

        // Only a contract status carries a stable error code worth reading.
        $code = null;
        if ($status >= 400 && $status < 500 && is_array($decoded) && isset($decoded['error'])
            && is_string($decoded['error']) && preg_match('/\A[a-z_]{1,64}\z/', $decoded['error'])) {
            $code = $decoded['error'];
        }
        $hint = '';
        if ($code === 'timestamp_out_of_window') {
            $hint = ' - check the server clock';
        } elseif ($status === 404 && $method === 'GET') {
            $hint = ' - check the pubReady journal id and secret';
        }
        $this->logLine($submissionId, $status, ($code !== null ? $code : 'unexpected answer') . $hint);
        return self::failure($status, $code);
    }

    private function logLine($submissionId, $status, $what)
    {
        call_user_func($this->log, 'XML Editor pubReady comments: submission ' . (int) $submissionId . ', status ' . (int) $status . ': ' . $what);
    }

    private static function failure($status, $error)
    {
        return ['ok' => false, 'status' => (int) $status, 'data' => null, 'error' => $error];
    }
}
