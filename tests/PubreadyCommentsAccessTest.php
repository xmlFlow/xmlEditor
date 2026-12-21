<?php

use APP\plugins\generic\xmlEditor\PubreadyCommentsAccess;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyCommentsAccess.php';

/** Who may see and act on pubReady comments of one submission (design Q4). */
class PubreadyCommentsAccessTest extends TestCase
{
    private const MANAGER = 16;
    private const SUB_EDITOR = 17;
    private const ASSISTANT = 4097;
    private const REVIEWER = 4096;
    private const AUTHOR = 65536;
    private const READER = 1048576;

    public function testAnAuthorAssignedToTheSubmissionActsAsAuthor(): void
    {
        $this->assertSame('author', PubreadyCommentsAccess::roleFor(false, [self::AUTHOR], [self::AUTHOR]));
    }

    public function testAnAuthorOfAnotherSubmissionIsRefused(): void
    {
        // Author role in the journal but no assignment on this submission.
        $this->assertNull(PubreadyCommentsAccess::roleFor(false, [self::AUTHOR], []));
    }

    public function testAssignedEditorsAndAssistantsActAsEditor(): void
    {
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor(false, [self::SUB_EDITOR], [self::SUB_EDITOR]));
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor(false, [self::ASSISTANT], [self::ASSISTANT]));
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor(false, [self::MANAGER], [self::MANAGER]));
    }

    public function testJournalManagersAndSiteAdminsNeedNoAssignment(): void
    {
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor(false, [self::MANAGER], []));
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor(true, [], []));
    }

    public function testAnUnassignedSectionEditorAssistantReviewerOrReaderIsRefused(): void
    {
        $this->assertNull(PubreadyCommentsAccess::roleFor(false, [self::SUB_EDITOR], []));
        $this->assertNull(PubreadyCommentsAccess::roleFor(false, [self::ASSISTANT], []));
        $this->assertNull(PubreadyCommentsAccess::roleFor(false, [self::REVIEWER], [self::REVIEWER]));
        $this->assertNull(PubreadyCommentsAccess::roleFor(false, [self::READER], []));
        $this->assertNull(PubreadyCommentsAccess::roleFor(false, [], []));
    }

    public function testAnEditorWhoIsAlsoTheAuthorActsAsEditorOnTheirOwnSubmission(): void
    {
        // Editorial rights win, as on the 3.3, 3.4 and main lines.
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor(false, [self::MANAGER, self::AUTHOR], [self::AUTHOR]));
    }

    public function testActorCarriesACleanName(): void
    {
        $this->assertSame(
            ['ojsUserId' => 17, 'name' => 'Jana Novak', 'role' => 'author'],
            PubreadyCommentsAccess::actor(17, "  Jana\tNovak\x00 ", 'author')
        );
        $long = PubreadyCommentsAccess::actor(3, str_repeat('ä', 300), 'editor');
        $this->assertSame(255, mb_strlen($long['name'], 'UTF-8'));
    }

    public function testActorFallsBackWhenTheNameIsEmpty(): void
    {
        $this->assertSame('OJS user 9', PubreadyCommentsAccess::actor(9, " \x01 ", 'editor')['name']);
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
        $this->assertSame($expected, PubreadyCommentsAccess::roleFor($isSiteAdmin, $context, $stage));
    }
}
