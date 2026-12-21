<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/PubreadyCommentsAccess.inc.php';

/**
 * Who may see and answer pubReady comments from OJS (design Q4): authors of
 * the submission, editors assigned to it, and context-wide managers.
 * Role ids are core's ROLE_ID_* values.
 */
class PubreadyCommentsAccessTest extends TestCase
{
    private const MANAGER = 0x10;
    private const SUB_EDITOR = 0x11;
    private const ASSISTANT = 0x1001;
    private const AUTHOR = 0x10000;
    private const REVIEWER = 0x1000;
    private const READER = 0x100000;
    private const SITE_ADMIN = 0x1;

    public function testAnAssignedAuthorActsAsAuthor(): void
    {
        $this->assertSame('author', PubreadyCommentsAccess::roleFor([self::AUTHOR], [self::AUTHOR]));
    }

    public function testAssignedEditorsActAsEditor(): void
    {
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor([self::SUB_EDITOR], [self::SUB_EDITOR]));
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor([self::ASSISTANT], [self::ASSISTANT]));
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor([self::MANAGER], [self::MANAGER]));
    }

    public function testAContextWideManagerActsAsEditorWithoutAnAssignment(): void
    {
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor([self::MANAGER], []));
    }

    public function testAnAuthorOfTheSubmissionWhoIsAlsoManagerActsAsEditor(): void
    {
        // Editorial rights win, as on the 3.4, 3.5 and main lines.
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor([self::MANAGER, self::AUTHOR], [self::AUTHOR]));
    }

    public function testAnEditorialAssignmentWinsOverAnAuthorAssignment(): void
    {
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor([self::SUB_EDITOR, self::AUTHOR], [self::AUTHOR, self::SUB_EDITOR]));
    }

    public function testEveryoneElseIsRefused(): void
    {
        // Context-wide sub-editor or assistant without an assignment: no.
        $this->assertNull(PubreadyCommentsAccess::roleFor([self::SUB_EDITOR], []));
        $this->assertNull(PubreadyCommentsAccess::roleFor([self::ASSISTANT], []));
        // An author of other submissions only.
        $this->assertNull(PubreadyCommentsAccess::roleFor([self::AUTHOR], []));
        // Reviewers and readers never.
        $this->assertNull(PubreadyCommentsAccess::roleFor([self::REVIEWER], [self::REVIEWER]));
        $this->assertNull(PubreadyCommentsAccess::roleFor([self::READER], []));
        // Site admin is not on the Q4 list; fails closed.
        $this->assertNull(PubreadyCommentsAccess::roleFor([self::SITE_ADMIN], []));
        $this->assertNull(PubreadyCommentsAccess::roleFor([], []));
    }

    public function testRoleIdsGivenAsStringsAreRead(): void
    {
        $this->assertSame('author', PubreadyCommentsAccess::roleFor(['65536'], ['65536']));
    }

    public function testTheActorFollowsTheContract(): void
    {
        $this->assertSame(
            ['ojsUserId' => 17, 'name' => 'Jana Novak', 'role' => 'author'],
            PubreadyCommentsAccess::actor(17, '  Jana Novak ', 'jnovak', 'author')
        );
    }

    public function testTheActorNameIsCleanedAndBounded(): void
    {
        $actor = PubreadyCommentsAccess::actor(3, "Zo\u{00EB}\x07 \x00\u{00C5}ngstr\u{00F6}m", 'zoe', 'editor');
        $this->assertSame("Zo\u{00EB} \u{00C5}ngstr\u{00F6}m", $actor['name']);

        $long = PubreadyCommentsAccess::actor(3, str_repeat("\u{00FC}", 300), 'u', 'editor');
        $this->assertSame(255, mb_strlen($long['name'], 'UTF-8'));
    }

    public function testAnEmptyFullNameFallsBackToTheUsername(): void
    {
        $this->assertSame('jnovak', PubreadyCommentsAccess::actor(17, " \t ", 'jnovak', 'author')['name']);
    }

    public function testNoActorWithoutAUsableNameIdOrRole(): void
    {
        $this->assertNull(PubreadyCommentsAccess::actor(17, '', '', 'author'));
        $this->assertNull(PubreadyCommentsAccess::actor(0, 'Jana', 'j', 'author'));
        $this->assertNull(PubreadyCommentsAccess::actor(17, 'Jana', 'j', 'reviewer'));
        $this->assertNull(PubreadyCommentsAccess::actor(17, "bad \xC3\x28", '', 'author'));
    }

    /**
     * ONE rule on every plugin line (3.3, 3.4, 3.5, main; design Q4): an
     * editorial stage assignment, a journal manager or a site admin acts as
     * editor; otherwise an author assignment acts as author; an unassigned
     * section editor or assistant is refused. The same rows are pinned on
     * each line, so one OJS user gets the same answer on every version.
     *
     * @return array<string, array{bool, int[], array<int|string>, ?string}>
     *  [isSiteAdmin, contextRoleIds, stageRoleIds, expected]
     */
    public static function sameRuleOnEveryLine(): array
    {
        $manager = 16; $subEditor = 17; $assistant = 4097; $author = 65536; $reviewer = 4096; $reader = 1048576;
        return [
            'assigned author' => [false, [$author], [$author], 'author'],
            'assigned section editor' => [false, [$subEditor], [$subEditor], 'editor'],
            'assigned assistant' => [false, [$assistant], [$assistant], 'editor'],
            'assigned manager' => [false, [$manager], [$manager], 'editor'],
            'journal manager, unassigned' => [false, [$manager], [], 'editor'],
            'site admin, no journal role' => [true, [], [], 'editor'],
            'journal manager who is the author' => [false, [$manager, $author], [$author], 'editor'],
            'site admin who is the author' => [true, [$author], [$author], 'editor'],
            'author and section editor on it' => [false, [$author, $subEditor], [$author, $subEditor], 'editor'],
            'unassigned section editor' => [false, [$subEditor], [], null],
            'unassigned assistant' => [false, [$assistant], [], null],
            'author of other submissions' => [false, [$author], [], null],
            'reviewer' => [false, [$reviewer], [$reviewer], null],
            'reader' => [false, [$reader], [], null],
            'nobody' => [false, [], [], null],
            'role ids as strings' => [false, [], ['65536'], 'author'],
        ];
    }

    /**
     * The attribute is what PHPUnit 10-12 read (12 ignores the annotation
     * and ran this with no arguments); the annotation is for PHPUnit 9.
     *
     * @dataProvider sameRuleOnEveryLine
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('sameRuleOnEveryLine')]
    public function testTheSameRuleAsEveryOtherLine(bool $isSiteAdmin, array $context, array $stage, ?string $expected): void
    {
        $this->assertSame($expected, PubreadyCommentsAccess::roleFor($context, $stage, $isSiteAdmin));
    }
}
