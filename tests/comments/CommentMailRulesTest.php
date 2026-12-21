<?php

/**
 * @file plugins/generic/xmlEditor/tests/comments/CommentMailRulesTest.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Pure rules behind the comment e-mails: who gets them, what the
 * comment-notice route accepts, and how template values are escaped.
 */

use APP\plugins\generic\xmlEditor\comments\CommentMailRules;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../comments/CommentMailRules.php';

final class CommentMailRulesTest extends TestCase
{
    private static function user(int $id, bool $disabled = false): object
    {
        return new class ($id, $disabled) {
            public function __construct(private int $id, private bool $disabled)
            {
            }
            public function getId(): int
            {
                return $this->id;
            }
            public function getDisabled(): bool
            {
                return $this->disabled;
            }
        };
    }

    public function testRoleIdsMatchOjsMain(): void
    {
        // PKP\security\Role on OJS main (lib/pkp/classes/security/Role.php).
        $this->assertSame([65536], CommentMailRules::AUTHOR_RECIPIENT_ROLES);
        $this->assertSame([16, 17], CommentMailRules::EDITOR_RECIPIENT_ROLES);
        $this->assertSame([16, 17, 4097], CommentMailRules::NOTICE_CALLER_ROLES);
    }

    public function testUniqueActiveUsersDropsDuplicatesDisabledAndMissing(): void
    {
        $users = [self::user(3), self::user(5, true), null, self::user(3), self::user(7)];
        $ids = array_map(fn ($u) => $u->getId(), CommentMailRules::uniqueActiveUsers($users));
        $this->assertSame([3, 7], $ids);
    }

    public function testUniqueActiveUsersKeepsFirstOrderAndIsEmptyForNone(): void
    {
        $this->assertSame([], CommentMailRules::uniqueActiveUsers([]));
        $ids = array_map(fn ($u) => $u->getId(), CommentMailRules::uniqueActiveUsers([self::user(9), self::user(2)]));
        $this->assertSame([9, 2], $ids);
    }

    public function testActions(): void
    {
        foreach (['replied', 'resolved', 'reopened'] as $action) {
            $this->assertTrue(CommentMailRules::isAction($action), $action);
        }
        foreach (['', 'Replied', 'deleted', 'resolved '] as $action) {
            $this->assertFalse(CommentMailRules::isAction($action), $action);
        }
    }

    /** @return array<string, array{string, int}> */
    public static function validBodies(): array
    {
        return [
            'one' => ['{"kind":"shared","count":1}', 1],
            'max' => ['{"kind":"shared","count":500}', 500],
            'whitespace and key order' => ["  {\"count\": 12, \"kind\": \"shared\"}\n", 12],
        ];
    }

    /** @dataProvider validBodies */
    #[\PHPUnit\Framework\Attributes\DataProvider('validBodies')]
    public function testParseNoticeBodyAccepts(string $raw, int $count): void
    {
        $this->assertSame(['ok' => true, 'kind' => 'shared', 'count' => $count], CommentMailRules::parseNoticeBody($raw));
    }

    /** @return array<string, array{string, string}> */
    public static function invalidBodies(): array
    {
        return [
            'empty' => ['', 'invalid_json'],
            'not json' => ['kind=shared', 'invalid_json'],
            'array' => ['[1,2]', 'invalid_json'],
            'scalar' => ['5', 'invalid_json'],
            'unknown key' => ['{"kind":"shared","count":1,"to":"x@example.org"}', 'unknown_field'],
            'missing kind' => ['{"count":1}', 'invalid_kind'],
            'wrong kind' => ['{"kind":"editors","count":1}', 'invalid_kind'],
            'missing count' => ['{"kind":"shared"}', 'invalid_count'],
            'zero' => ['{"kind":"shared","count":0}', 'invalid_count'],
            'too many' => ['{"kind":"shared","count":501}', 'invalid_count'],
            'negative' => ['{"kind":"shared","count":-3}', 'invalid_count'],
            'float' => ['{"kind":"shared","count":2.5}', 'invalid_count'],
            'string count' => ['{"kind":"shared","count":"3"}', 'invalid_count'],
            'bool count' => ['{"kind":"shared","count":true}', 'invalid_count'],
        ];
    }

    /** @dataProvider invalidBodies */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidBodies')]
    public function testParseNoticeBodyRefuses(string $raw, string $error): void
    {
        $this->assertSame(['ok' => false, 'status' => 400, 'error' => $error], CommentMailRules::parseNoticeBody($raw));
    }

    public function testParseNoticeBodyRefusesOversizedBodyBeforeDecoding(): void
    {
        $raw = '{"kind":"shared","count":1,"pad":"' . str_repeat('a', 5000) . '"}';
        $this->assertSame(['ok' => false, 'status' => 413, 'error' => 'body_too_large'], CommentMailRules::parseNoticeBody($raw));
    }

    public function testDecideNoticeOrderRoleThenSubmissionThenBody(): void
    {
        $good = '{"kind":"shared","count":2}';

        // No editorial role in the context: 403, even for a foreign submission.
        $this->assertSame(['status' => 403, 'error' => 'forbidden'], CommentMailRules::decideNotice(false, 9, 1, $good));
        // Missing submission or one in another journal: the same 404.
        $this->assertSame(['status' => 404, 'error' => 'submission_not_found'], CommentMailRules::decideNotice(true, null, 1, $good));
        $this->assertSame(['status' => 404, 'error' => 'submission_not_found'], CommentMailRules::decideNotice(true, 2, 1, $good));
        // Then the body.
        $this->assertSame(['status' => 400, 'error' => 'invalid_count'], CommentMailRules::decideNotice(true, 1, 1, '{"kind":"shared","count":0}'));
        // All good.
        $this->assertSame(['status' => 200, 'count' => 2], CommentMailRules::decideNotice(true, 1, 1, $good));
    }

    public function testSharedVariablesEscapeTheLink(): void
    {
        $vars = CommentMailRules::sharedMailVariables(3, 'https://journal.example/index.php/j/xmlEditor/comments/42?a=1&b="2"');
        $this->assertSame('3', $vars['commentCount']);
        $this->assertSame('https://journal.example/index.php/j/xmlEditor/comments/42?a=1&amp;b=&quot;2&quot;', $vars['commentsUrl']);
    }

    public function testNonHttpLinkIsDropped(): void
    {
        foreach (['javascript:alert(1)', 'ftp://x/y', '', '//evil.example/x', 'data:text/html,x'] as $url) {
            $this->assertSame('', CommentMailRules::sharedMailVariables(1, $url)['commentsUrl'], $url);
        }
    }

    public function testAuthorActionVariablesEscapeNameAndLabel(): void
    {
        $vars = CommentMailRules::authorActionMailVariables('Anna "Ann" O\'Brien <b>', 'replied to', 'https://j.example/c/1');
        $this->assertSame('Anna &quot;Ann&quot; O&apos;Brien &lt;b&gt;', $vars['commentActorName']);
        $this->assertSame('replied to', $vars['commentAction']);
        $this->assertSame('https://j.example/c/1', $vars['commentsUrl']);
    }

    public function testAuthorActionNameIsCleanedAndCapped(): void
    {
        $vars = CommentMailRules::authorActionMailVariables("  Jana\x00\x1F Novák\x7F ", 'resolved', 'https://j.example/');
        $this->assertSame('Jana Novák', $vars['commentActorName']);

        $long = CommentMailRules::authorActionMailVariables(str_repeat('ü', 300), 'resolved', 'https://j.example/');
        $this->assertSame(255, mb_strlen($long['commentActorName'], 'UTF-8'));

        $empty = CommentMailRules::authorActionMailVariables(" \t ", 'resolved', 'https://j.example/');
        $this->assertSame('An author', $empty['commentActorName']);
    }

    public function testValuesCannotInjectRegexBackReferencesOrTemplateVariables(): void
    {
        // OJS compiles templates with preg_replace: a raw "$1" or "\0" in a value
        // would be expanded, and "{$x}" must not survive as a variable.
        $vars = CommentMailRules::authorActionMailVariables('Eve $0 \\1 {$contextName}', 'replied to', 'https://j.example/');
        $this->assertStringNotContainsString('$', $vars['commentActorName']);
        $this->assertStringNotContainsString('\\', $vars['commentActorName']);
        $this->assertStringNotContainsString('{', $vars['commentActorName']);

        $compiled = preg_replace('/\{\$commentActorName\}/', $vars['commentActorName'], 'Hello {$commentActorName}!');
        $this->assertSame('Hello Eve &#36;0 &#92;1 &#123;&#36;contextName&#125;!', $compiled);
    }
}
