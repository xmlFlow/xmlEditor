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
}
