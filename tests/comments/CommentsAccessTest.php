<?php

use APP\plugins\generic\xmlEditor\comments\CommentsAccess;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../../comments/CommentsAccess.php';

/**
 * Who may see a submission's shared pubReady comments in OJS (design Q4):
 * its authors and the editors assigned to it, or a context-wide manager.
 * The answer is also the role signed into the actor header, so a wrong
 * "editor" here would misname the person in pubReady.
 */
class CommentsAccessTest extends TestCase
{
    private const MANAGER = 16;
    private const SITE_ADMIN = 1;
    private const SUB_EDITOR = 17;
    private const AUTHOR = 65536;
    private const REVIEWER = 4096;
    private const ASSISTANT = 4097;
    private const READER = 1048576;

    public function testRoleIdsMatchPkpLib(): void
    {
        $this->assertSame(self::MANAGER, CommentsAccess::ROLE_ID_MANAGER);
        $this->assertSame(self::SITE_ADMIN, CommentsAccess::ROLE_ID_SITE_ADMIN);
        $this->assertSame(self::SUB_EDITOR, CommentsAccess::ROLE_ID_SUB_EDITOR);
        $this->assertSame(self::AUTHOR, CommentsAccess::ROLE_ID_AUTHOR);
        $this->assertSame(self::ASSISTANT, CommentsAccess::ROLE_ID_ASSISTANT);

        $role = dirname(__FILE__) . '/../../../../../lib/pkp/classes/security/Role.php';
        if (!is_file($role)) {
            $this->markTestSkipped('pkp-lib is not beside the plugin');
        }
        $source = file_get_contents($role);
        foreach (['MANAGER' => 16, 'SITE_ADMIN' => 1, 'SUB_EDITOR' => 17, 'AUTHOR' => 65536, 'ASSISTANT' => 4097] as $name => $id) {
            $this->assertMatchesRegularExpression("/const ROLE_ID_$name = $id;/", $source);
        }
    }

    public function testAnAuthorAssignedToTheSubmissionIsAnAuthor(): void
    {
        $this->assertSame('author', CommentsAccess::roleFor(true, false, false, [self::AUTHOR]));
    }

    public function testAssignedEditorialRolesAreEditors(): void
    {
        foreach ([self::MANAGER, self::SUB_EDITOR, self::ASSISTANT] as $role) {
            $this->assertSame('editor', CommentsAccess::roleFor(true, false, false, [$role]), "stage role $role");
        }
    }

    public function testAContextManagerOrSiteAdminIsAnEditorWithoutAnAssignment(): void
    {
        $this->assertSame('editor', CommentsAccess::roleFor(true, false, true, []));
        $this->assertSame('editor', CommentsAccess::roleFor(true, true, false, []));
    }

    public function testAnEditorWhoIsAlsoAnAuthorActsAsEditor(): void
    {
        $this->assertSame('editor', CommentsAccess::roleFor(true, false, false, [self::AUTHOR, self::SUB_EDITOR]));
    }

    public function testEveryoneElseIsRefused(): void
    {
        $this->assertNull(CommentsAccess::roleFor(true, false, false, []), 'no assignment');
        $this->assertNull(CommentsAccess::roleFor(true, false, false, [self::REVIEWER]), 'a reviewer');
        $this->assertNull(CommentsAccess::roleFor(true, false, false, [self::READER]), 'a reader');
    }

    public function testASubmissionOfAnotherJournalIsRefusedWhateverTheRoles(): void
    {
        $this->assertNull(CommentsAccess::roleFor(false, true, true, [self::AUTHOR, self::MANAGER]));
    }

    public function testRoleIdsGivenAsStringsFromTheDatabaseCount(): void
    {
        $this->assertSame('author', CommentsAccess::roleFor(true, false, false, ['65536']));
    }

    public function testActorCarriesIdNameAndRole(): void
    {
        $this->assertSame(
            ['ojsUserId' => 17, 'name' => 'Jana Novak', 'role' => 'author'],
            CommentsAccess::actor(17, '  Jana Novak ', 'jnovak', 'author')
        );
    }

    public function testActorNameFallsBackToTheUsernameAndLosesControlCharacters(): void
    {
        $this->assertSame('jnovak', CommentsAccess::actor(17, "  \t ", 'jnovak', 'editor')['name']);
        $this->assertSame('Jana Novak', CommentsAccess::actor(17, "Jana\x00 Novak\x7F", 'jnovak', 'editor')['name']);
        $this->assertSame('Jana Novak', CommentsAccess::actor(17, "Jana\n Novak", 'jnovak', 'editor')['name']);
    }

    public function testActorNameIsCutAt255CodePoints(): void
    {
        $name = CommentsAccess::actor(17, str_repeat('ü', 300), 'u', 'author')['name'];
        $this->assertSame(255, mb_strlen($name, 'UTF-8'));
    }

    public function testNoActorWithoutAUsableIdOrRole(): void
    {
        $this->assertNull(CommentsAccess::actor(0, 'A', 'a', 'author'));
        $this->assertNull(CommentsAccess::actor(17, 'A', 'a', 'reviewer'));
        $this->assertNull(CommentsAccess::actor(17, '', '', 'author'));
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

    /** @dataProvider sameRuleOnEveryLine */
    public function testTheSameRuleAsEveryOtherLine(bool $isSiteAdmin, array $context, array $stage, ?string $expected): void
    {
        $this->assertSame($expected, CommentsAccess::roleFor(true, $isSiteAdmin, in_array(16, $context, true), $stage));
    }
}
