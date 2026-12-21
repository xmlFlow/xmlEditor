<?php

use APP\plugins\generic\xmlEditor\PubreadyCommentsAccess;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyActor.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsAccess.php';

/**
 * Who may work on the pubReady comments of a submission in OJS (design Q4):
 * its authors and its editors. Role ids are core's (PKP\security\Role).
 */
class PubreadyCommentsAccessTest extends TestCase
{
    private const SITE_ADMIN = 1;
    private const MANAGER = 16;
    private const SUB_EDITOR = 17;
    private const REVIEWER = 4096;
    private const ASSISTANT = 4097;
    private const AUTHOR = 65536;
    private const READER = 1048576;

    public function testAnAuthorAssignedToTheSubmissionIsAnAuthor(): void
    {
        $this->assertSame('author', PubreadyCommentsAccess::roleFor([self::AUTHOR], [self::AUTHOR], false));
    }

    public function testAssignedEditorsManagersAndAssistantsAreEditors(): void
    {
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor([self::SUB_EDITOR], [self::SUB_EDITOR], false));
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor([self::MANAGER], [], false));
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor([self::ASSISTANT], [self::ASSISTANT], false));
    }

    public function testAnEditorialAssignmentWinsOverAnAuthorAssignment(): void
    {
        // Same order as FileApi::uploaderRole: the editorial assignment names the user.
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor([self::AUTHOR, self::SUB_EDITOR], [], false));
    }

    public function testAJournalManagerOrSiteAdminWithoutAssignmentIsAnEditor(): void
    {
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor([], [self::MANAGER], false));
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor([], [], true));
    }

    public function testUnassignedSectionEditorsAndAssistantsAreRefused(): void
    {
        $this->assertNull(PubreadyCommentsAccess::roleFor([], [self::SUB_EDITOR], false));
        $this->assertNull(PubreadyCommentsAccess::roleFor([], [self::ASSISTANT], false));
    }

    public function testAuthorsOfOtherSubmissionsReviewersAndReadersAreRefused(): void
    {
        $this->assertNull(PubreadyCommentsAccess::roleFor([], [self::AUTHOR], false));
        $this->assertNull(PubreadyCommentsAccess::roleFor([self::REVIEWER], [self::REVIEWER], false));
        $this->assertNull(PubreadyCommentsAccess::roleFor([], [self::READER], false));
        $this->assertNull(PubreadyCommentsAccess::roleFor([], [], false));
    }

    public function testRoleIdsGivenAsStringsAreRead(): void
    {
        $this->assertSame('author', PubreadyCommentsAccess::roleFor(['65536'], [], false));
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
        $manager = 16;
        $subEditor = 17;
        $assistant = 4097;
        $author = 65536;
        $reviewer = 4096;
        $reader = 1048576;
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
    #[\PHPUnit\Framework\Attributes\DataProvider('sameRuleOnEveryLine')]
    public function testTheSameRuleAsEveryOtherLine(bool $isSiteAdmin, array $context, array $stage, ?string $expected): void
    {
        $this->assertSame($expected, PubreadyCommentsAccess::roleFor($stage, $context, $isSiteAdmin));
    }
}
