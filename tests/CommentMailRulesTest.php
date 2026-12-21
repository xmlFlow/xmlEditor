<?php

use APP\plugins\generic\xmlEditor\CommentMailRules;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../CommentMailRules.php';

class CommentMailRulesTest extends TestCase
{
    /** Same values as PKP\security\Role on OJS 3.3–3.5 and main. */
    public function testRoleIdsMirrorPkp(): void
    {
        $this->assertSame(0x10, CommentMailRules::ROLE_ID_MANAGER);
        $this->assertSame(0x11, CommentMailRules::ROLE_ID_SUB_EDITOR);
        $this->assertSame(0x10000, CommentMailRules::ROLE_ID_AUTHOR);
        $this->assertSame([0x10000], CommentMailRules::AUTHOR_ROLE_IDS);
        $this->assertSame([0x10, 0x11], CommentMailRules::EDITOR_ROLE_IDS);
    }

    public function testSelectsUsersWithAnAllowedStageRoleDeduplicatedAndSorted(): void
    {
        $rows = [
            ['userId' => 9, 'roleId' => 0x10000],
            ['userId' => 4, 'roleId' => 0x10000],
            ['userId' => 9, 'roleId' => 0x10000],
            ['userId' => 7, 'roleId' => 0x11],
            ['userId' => 3, 'roleId' => 0x1001],
            ['userId' => 0, 'roleId' => 0x10000],
            ['userId' => -2, 'roleId' => 0x10000],
        ];
        $this->assertSame([4, 9], CommentMailRules::selectUserIds($rows, CommentMailRules::AUTHOR_ROLE_IDS));
        $this->assertSame([7], CommentMailRules::selectUserIds($rows, CommentMailRules::EDITOR_ROLE_IDS));
    }

    public function testNoAssignedEditorMeansNobodyNeverAContextWideList(): void
    {
        $rows = [['userId' => 4, 'roleId' => 0x10000]];
        $this->assertSame([], CommentMailRules::selectUserIds($rows, CommentMailRules::EDITOR_ROLE_IDS));
        $this->assertSame([], CommentMailRules::selectUserIds([], CommentMailRules::EDITOR_ROLE_IDS));
    }

    public function testAUserWhoIsAuthorAndEditorOnTheSubmissionIsListedOnce(): void
    {
        $rows = [
            ['userId' => 5, 'roleId' => 0x10],
            ['userId' => 5, 'roleId' => 0x11],
        ];
        $this->assertSame([5], CommentMailRules::selectUserIds($rows, CommentMailRules::EDITOR_ROLE_IDS));
    }

    public function testDropsDisabledUsersUsersWithoutAddressAndDuplicates(): void
    {
        $users = [
            $this->user(1, 'a@example.org', false),
            $this->user(2, 'b@example.org', true),
            $this->user(3, '', false),
            $this->user(1, 'a@example.org', false),
            null,
            $this->user(4, 'not-an-address', false),
        ];
        $active = CommentMailRules::activeRecipients($users);
        $this->assertSame([1], array_map(fn ($u) => $u->getId(), $active));
    }

    public function testNoticeBodyAcceptsSharedWithACountFrom1To500(): void
    {
        foreach ([1, 3, 500] as $count) {
            $parsed = CommentMailRules::parseNoticeBody(['kind' => 'shared', 'count' => $count]);
            $this->assertTrue($parsed['ok'], (string) $count);
            $this->assertSame(['kind' => 'shared', 'count' => $count], $parsed['value']);
        }
    }

    public function testNoticeBodyRefusesEverythingElseWith400(): void
    {
        $bad = [
            null,
            'shared',
            [],
            [['kind' => 'shared', 'count' => 1]],
            ['count' => 1],
            ['kind' => 'other', 'count' => 1],
            ['kind' => 'SHARED', 'count' => 1],
            ['kind' => 'shared'],
            ['kind' => 'shared', 'count' => 0],
            ['kind' => 'shared', 'count' => 501],
            ['kind' => 'shared', 'count' => -1],
            ['kind' => 'shared', 'count' => '3'],
            ['kind' => 'shared', 'count' => 3.0],
            ['kind' => 'shared', 'count' => true],
        ];
        foreach ($bad as $i => $body) {
            $parsed = CommentMailRules::parseNoticeBody($body);
            $this->assertFalse($parsed['ok'], "case $i");
            $this->assertSame(400, $parsed['status'], "case $i");
            $this->assertMatchesRegularExpression('/^invalid_(body|kind|count)$/', $parsed['error'], "case $i");
        }
    }

    public function testActionsAreTheThreeContractValues(): void
    {
        foreach (['replied', 'resolved', 'reopened'] as $action) {
            $this->assertTrue(CommentMailRules::isAction($action));
            $this->assertSame('plugins.generic.xmlEditor.commentMail.action.' . $action, CommentMailRules::actionLocaleKey($action));
        }
        foreach (['', 'deleted', 'Replied', 'replied '] as $action) {
            $this->assertFalse(CommentMailRules::isAction($action));
        }
    }

    public function testSharedVariablesAreEscapedForHtml(): void
    {
        $vars = CommentMailRules::sharedVariables(3, 'https://ojs.example/j/xmlEditor/comments/12?a=1&b="x"');
        $this->assertSame('3', $vars['commentCount']);
        $this->assertSame('https://ojs.example/j/xmlEditor/comments/12?a=1&amp;b=&quot;x&quot;', $vars['commentsUrl']);
    }

    public function testAuthorActionVariablesEscapeTheNameAndLabel(): void
    {
        $vars = CommentMailRules::authorActionVariables(
            '<b>Jana</b> & "Co"',
            'replied to',
            'https://ojs.example/j/xmlEditor/comments/12',
            'An author'
        );
        $this->assertSame('&lt;b&gt;Jana&lt;/b&gt; &amp; &quot;Co&quot;', $vars['commentActorName']);
        $this->assertSame('replied to', $vars['commentAction']);
        $this->assertSame('https://ojs.example/j/xmlEditor/comments/12', $vars['commentsUrl']);
    }

    public function testActorNameIsOnePlainLineAndFallsBackWhenEmpty(): void
    {
        $vars = CommentMailRules::authorActionVariables("  Jana\r\nBcc: x@example.org\x00 ", 'resolved', 'u', 'An author');
        $this->assertSame('Jana Bcc: x@example.org', $vars['commentActorName']);

        $vars = CommentMailRules::authorActionVariables(" \t\n", 'resolved', 'u', 'An author');
        $this->assertSame('An author', $vars['commentActorName']);

        $long = str_repeat('é', 300);
        $vars = CommentMailRules::authorActionVariables($long, 'resolved', 'u', 'An author');
        $this->assertSame(255, mb_strlen($vars['commentActorName']));
    }

    public function testVariablesOnlyUseNamesTheTemplatesDeclare(): void
    {
        $this->assertSame(['commentCount', 'commentsUrl'], array_keys(CommentMailRules::sharedVariables(1, 'u')));
        $this->assertSame(
            ['commentActorName', 'commentAction', 'commentsUrl'],
            array_keys(CommentMailRules::authorActionVariables('a', 'b', 'u', 'f'))
        );
    }

    /** Mirrors Mailer::compileParams: the values go into the HTML body unchanged. */
    public function testRenderingASharedBodyKeepsHostileValuesInert(): void
    {
        $body = '<p><a href="{$commentsUrl}">{$commentCount}</a></p>';
        $vars = CommentMailRules::sharedVariables(2, 'javascript:"><script>alert(1)</script>');
        $html = CommentMailRules::render($body, $vars);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&quot;&gt;&lt;script&gt;', $html);
    }

    private function user(int $id, string $email, bool $disabled): object
    {
        return new class ($id, $email, $disabled) {
            public function __construct(private int $id, private string $email, private bool $disabled)
            {
            }
            public function getId(): int
            {
                return $this->id;
            }
            public function getEmail(): string
            {
                return $this->email;
            }
            public function getDisabled(): bool
            {
                return $this->disabled;
            }
        };
    }
}
