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

    public function testContextWideManagersAndEditorsNeedNoAssignment(): void
    {
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor(false, [self::MANAGER], []));
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor(false, [self::SUB_EDITOR], []));
        $this->assertSame('editor', PubreadyCommentsAccess::roleFor(true, [], []));
    }

    public function testAnUnassignedAssistantReviewerOrReaderIsRefused(): void
    {
        $this->assertNull(PubreadyCommentsAccess::roleFor(false, [self::ASSISTANT], []));
        $this->assertNull(PubreadyCommentsAccess::roleFor(false, [self::REVIEWER], [self::REVIEWER]));
        $this->assertNull(PubreadyCommentsAccess::roleFor(false, [self::READER], []));
        $this->assertNull(PubreadyCommentsAccess::roleFor(false, [], []));
    }

    public function testAnEditorWhoIsAlsoTheAuthorActsAsAuthorOnTheirOwnSubmission(): void
    {
        $this->assertSame('author', PubreadyCommentsAccess::roleFor(false, [self::MANAGER, self::AUTHOR], [self::AUTHOR]));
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
}
