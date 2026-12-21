<?php

use APP\plugins\generic\xmlEditor\PubreadyCommentsView;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyCommentsView.php';

/** What the comments page shows from a pubReady answer (contract §3.1, §3.2). */
class PubreadyCommentsViewTest extends TestCase
{
    private static function comment(array $over = []): array
    {
        return array_merge([
            'id' => '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11',
            'status' => 'open',
            'quotedText' => 'the passage',
            'sectionId' => 'sec-2',
            'content' => 'Please give the unit.',
            'authorName' => 'Dr. Petra Weber',
            'createdAt' => '2026-12-21T09:30:00.000Z',
            'resolved' => null,
            'replies' => [
                ['id' => 'r1', 'authorName' => 'Jana Novak', 'content' => 'Added µm.', 'createdAt' => '2026-12-21T10:02:11.000Z', 'via' => 'ojs'],
            ],
        ], $over);
    }

    public function testListKeepsOnlyTheKnownFields(): void
    {
        $view = PubreadyCommentsView::fromList(['submissionId' => 42, 'openCount' => 1, 'comments' => [self::comment(['email' => 'x@y.z'])]]);
        $this->assertSame(1, $view['openCount']);
        $c = $view['comments'][0];
        $this->assertSame('7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11', $c['id']);
        $this->assertSame('open', $c['status']);
        $this->assertTrue($c['isOpen']);
        $this->assertSame('the passage', $c['quotedText']);
        $this->assertSame('sec-2', $c['sectionId']);
        $this->assertSame('Please give the unit.', $c['content']);
        $this->assertSame('Dr. Petra Weber', $c['authorName']);
        $this->assertSame('2026-12-21 09:30 UTC', $c['createdAt']);
        $this->assertNull($c['resolved']);
        $this->assertSame([['authorName' => 'Jana Novak', 'content' => 'Added µm.', 'createdAt' => '2026-12-21 10:02 UTC', 'viaOjs' => true]], $c['replies']);
        $this->assertArrayNotHasKey('email', $c);
    }

    public function testResolvedComment(): void
    {
        $view = PubreadyCommentsView::fromList(['openCount' => 0, 'comments' => [self::comment([
            'status' => 'resolved',
            'resolved' => ['byName' => 'Jana Novak', 'at' => '2026-12-21T11:00:00.000Z', 'via' => 'ojs', 'note' => 'Done'],
        ])]]);
        $c = $view['comments'][0];
        $this->assertFalse($c['isOpen']);
        $this->assertSame(['byName' => 'Jana Novak', 'at' => '2026-12-21 11:00 UTC', 'viaOjs' => true, 'note' => 'Done'], $c['resolved']);
    }

    public function testUnknownStatusOrBadEntriesAreDropped(): void
    {
        $view = PubreadyCommentsView::fromList(['openCount' => 1, 'comments' => [
            self::comment(['status' => 'deleted']),
            self::comment(['id' => '../x']),
            'not an object',
            self::comment(['content' => ['html' => true]]),
            self::comment(),
        ]]);
        $this->assertCount(1, $view['comments']);
    }

    public function testMissingOrOddOptionalFields(): void
    {
        $c = PubreadyCommentsView::fromList(['comments' => [self::comment([
            'quotedText' => null, 'sectionId' => '', 'replies' => 'x', 'createdAt' => 'yesterday', 'authorName' => 5,
        ])]])['comments'][0];
        $this->assertSame('', $c['quotedText']);
        $this->assertNull($c['sectionId']);
        $this->assertSame([], $c['replies']);
        $this->assertSame('', $c['createdAt']);
        $this->assertSame('', $c['authorName']);
    }

    public function testOpenCountFallsBackToCounting(): void
    {
        $this->assertSame(1, PubreadyCommentsView::fromList(['comments' => [self::comment(), self::comment(['status' => 'wont_fix'])]])['openCount']);
        $this->assertSame(1, PubreadyCommentsView::openCount(['openCount' => 1]));
        $this->assertSame(0, PubreadyCommentsView::openCount(['openCount' => -3, 'comments' => []]));
        $this->assertNull(PubreadyCommentsView::openCount(['openCount' => '7']));
    }
}
