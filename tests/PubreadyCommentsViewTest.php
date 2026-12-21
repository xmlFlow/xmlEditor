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

    public function testBadRepliesAreSkippedAndGoodOnesKeptInOrder(): void
    {
        $c = PubreadyCommentsView::fromList(['comments' => [self::comment(['replies' => [
            'not an object',
            ['authorName' => 'A', 'content' => null],
            ['authorName' => 'B', 'content' => ['x']],
            ['authorName' => 'C', 'content' => 'first', 'via' => 'pubready'],
            ['content' => 'second', 'createdAt' => '2026-12-21T10:02:11Z'],
        ]])]])['comments'][0];
        $this->assertSame([
            ['authorName' => 'C', 'content' => 'first', 'createdAt' => '', 'viaOjs' => false],
            ['authorName' => '', 'content' => 'second', 'createdAt' => '2026-12-21 10:02 UTC', 'viaOjs' => false],
        ], $c['replies']);
    }

    /** Escaping is the template's job: the view keeps hostile text verbatim and adds no markup. */
    public function testHostileTextIsKeptVerbatimForTheTemplateToEscape(): void
    {
        $evil = '<script>alert(1)</script> {{ 7*7 }} <a href="javascript:x">x</a>';
        $c = PubreadyCommentsView::fromList(['comments' => [self::comment([
            'status' => 'wont_fix',
            'content' => $evil, 'quotedText' => $evil, 'authorName' => $evil, 'sectionId' => $evil,
            'resolved' => ['byName' => $evil, 'note' => $evil, 'at' => 'x', 'via' => 'javascript'],
            'replies' => [['authorName' => $evil, 'content' => $evil]],
        ])]])['comments'][0];
        foreach ([$c['content'], $c['quotedText'], $c['authorName'], $c['sectionId'], $c['resolved']['byName'], $c['resolved']['note'], $c['replies'][0]['authorName'], $c['replies'][0]['content']] as $value) {
            $this->assertSame($evil, $value);
        }
        $this->assertFalse($c['resolved']['viaOjs']);
        $this->assertSame('', $c['resolved']['at']);
    }

    /** contract §3.1: resolved is null while open; a closed comment without it shows no closer. */
    public function testResolvedOnlyForClosedComments(): void
    {
        $resolved = ['byName' => 'X', 'at' => '2026-12-21T11:00:00.000Z', 'via' => 'pubready', 'note' => ''];
        $open = PubreadyCommentsView::fromList(['comments' => [self::comment(['resolved' => $resolved])]])['comments'][0];
        $this->assertNull($open['resolved']);
        $closed = PubreadyCommentsView::fromList(['comments' => [self::comment(['status' => 'resolved', 'resolved' => 'yes'])]])['comments'][0];
        $this->assertNull($closed['resolved']);
        $empty = PubreadyCommentsView::fromList(['comments' => [self::comment(['status' => 'resolved', 'resolved' => []])]])['comments'][0];
        $this->assertSame(['byName' => null, 'at' => '', 'viaOjs' => false, 'note' => null], $empty['resolved']);
    }

    public function testOnlyUtcIsoDatesAreShown(): void
    {
        $date = fn (mixed $value) => PubreadyCommentsView::fromList(['comments' => [self::comment(['createdAt' => $value])]])['comments'][0]['createdAt'];
        $this->assertSame('2026-12-21 09:30 UTC', $date('2026-12-21T09:30:00.000Z'));
        $this->assertSame('2026-12-21 09:30 UTC', $date('2026-12-21T09:30Z'));
        $this->assertSame('2026-12-21 09:30 UTC', $date('2026-12-21T09:30:59Z'));
        foreach (['2026-12-21T09:30:00+01:00', '2026-12-21 09:30:00Z', "2026-12-21T09:30:00Z\n", '<b>2026-12-21T09:30:00Z', 1766309400, null] as $bad) {
            $this->assertSame('', $date($bad), var_export($bad, true));
        }
    }

    public function testCommentsThatAreNotAListShowNothing(): void
    {
        $this->assertSame(['openCount' => 0, 'comments' => []], PubreadyCommentsView::fromList([]));
        $this->assertSame(['openCount' => 4, 'comments' => []], PubreadyCommentsView::fromList(['openCount' => 4, 'comments' => 'many']));
        $this->assertNull(PubreadyCommentsView::openCount(['comments' => 'many']));
        $this->assertSame(0, PubreadyCommentsView::openCount(['comments' => ['x', ['status' => 'resolved']]]));
    }

    public function testOpenCountFallsBackToCounting(): void
    {
        $this->assertSame(1, PubreadyCommentsView::fromList(['comments' => [self::comment(), self::comment(['status' => 'wont_fix'])]])['openCount']);
        $this->assertSame(1, PubreadyCommentsView::openCount(['openCount' => 1]));
        $this->assertSame(0, PubreadyCommentsView::openCount(['openCount' => -3, 'comments' => []]));
        $this->assertNull(PubreadyCommentsView::openCount(['openCount' => '7']));
    }
}
