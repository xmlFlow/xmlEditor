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

    public function testAnAuthorOfTheSubmissionWhoIsAlsoManagerActsAsAuthor(): void
    {
        // The role that matches their part on this submission wins over the context role.
        $this->assertSame('author', PubreadyCommentsAccess::roleFor([self::MANAGER, self::AUTHOR], [self::AUTHOR]));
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
}
