<?php

use APP\plugins\generic\xmlEditor\PubreadyCommentsView;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyCommentsView.php';

/**
 * pubReady's list answer is read defensively before it reaches a template:
 * only contract fields, only the expected types. Escaping is the template's
 * job; this only drops what does not fit.
 */
class PubreadyCommentsViewTest extends TestCase
{
    private static function comment(array $overrides = []): array
    {
        return array_merge([
            'id' => '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11',
            'status' => 'resolved',
            'quotedText' => 'the passage',
            'sectionId' => 'sec-2',
            'content' => 'Please give the unit.',
            'authorName' => 'Dr. Petra Weber',
            'createdAt' => '2026-12-21T09:30:00.000Z',
            'resolved' => ['byName' => 'Jana Novak', 'at' => '2026-12-21T10:00:00.000Z', 'via' => 'ojs', 'note' => 'Done'],
            'replies' => [
                ['id' => 'r1', 'authorName' => 'Jana Novak', 'content' => 'Added µm.', 'createdAt' => '2026-12-21T10:02:11.000Z', 'via' => 'ojs'],
            ],
        ], $overrides);
    }

    public function testKeepsTheContractFields(): void
    {
        $view = PubreadyCommentsView::fromList(['submissionId' => 42, 'openCount' => 0, 'comments' => [self::comment()]]);

        $this->assertSame(0, $view['openCount']);
        $c = $view['comments'][0];
        $this->assertSame('7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11', $c['id']);
        $this->assertSame('resolved', $c['status']);
        $this->assertFalse($c['isOpen']);
        $this->assertSame('the passage', $c['quotedText']);
        $this->assertSame('sec-2', $c['sectionId']);
        $this->assertSame('Please give the unit.', $c['content']);
        $this->assertSame('Dr. Petra Weber', $c['authorName']);
        $this->assertSame('2026-12-21 09:30', $c['createdAt']);
        $this->assertSame(['byName' => 'Jana Novak', 'at' => '2026-12-21 10:00', 'via' => 'ojs', 'note' => 'Done'], $c['resolved']);
        $this->assertSame([['id' => 'r1', 'authorName' => 'Jana Novak', 'content' => 'Added µm.', 'createdAt' => '2026-12-21 10:02', 'via' => 'ojs']], $c['replies']);
    }

    public function testDropsACommentWithABadIdOrStatus(): void
    {
        $view = PubreadyCommentsView::fromList(['openCount' => 1, 'comments' => [
            self::comment(['id' => '../../x']),
            self::comment(['status' => 'deleted']),
            self::comment(['id' => 42]),
            'not an object',
            self::comment(['id' => 'ok-1', 'status' => 'open', 'resolved' => null]),
        ]]);

        $this->assertCount(1, $view['comments']);
        $this->assertSame('ok-1', $view['comments'][0]['id']);
        $this->assertTrue($view['comments'][0]['isOpen']);
        $this->assertNull($view['comments'][0]['resolved']);
    }

    public function testNonStringTextBecomesEmptyAndExtraFieldsAreDropped(): void
    {
        $view = PubreadyCommentsView::fromList(['comments' => [self::comment([
            'content' => ['<b>'],
            'quotedText' => null,
            'sectionId' => '',
            'email' => 'x@example.org',
        ])]]);
        $c = $view['comments'][0];

        $this->assertSame('', $c['content']);
        $this->assertSame('', $c['quotedText']);
        $this->assertNull($c['sectionId']);
        $this->assertArrayNotHasKey('email', $c);
    }

    public function testOpenCountFallsBackToCountingWhenMissingOrWrong(): void
    {
        $comments = [self::comment(['status' => 'open', 'resolved' => null]), self::comment()];

        $this->assertSame(1, PubreadyCommentsView::fromList(['comments' => $comments])['openCount']);
        $this->assertSame(1, PubreadyCommentsView::fromList(['openCount' => -3, 'comments' => $comments])['openCount']);
        $this->assertSame(1, PubreadyCommentsView::fromList(['openCount' => '9', 'comments' => $comments])['openCount']);
    }

    public function testAMissingCommentsListIsEmpty(): void
    {
        $this->assertSame(['openCount' => 0, 'comments' => []], PubreadyCommentsView::fromList([]));
        $this->assertSame(['openCount' => 0, 'comments' => []], PubreadyCommentsView::fromList(['comments' => 'x']));
    }

    public function testAnUnreadableDateIsKeptEmpty(): void
    {
        $view = PubreadyCommentsView::fromList(['comments' => [self::comment(['createdAt' => 'yesterday<script>'])]]);

        $this->assertSame('', $view['comments'][0]['createdAt']);
    }

    public function testUnknownViaReadsAsPubready(): void
    {
        $view = PubreadyCommentsView::fromList(['comments' => [self::comment(['replies' => [
            ['id' => 'r1', 'authorName' => 'A', 'content' => 'B', 'createdAt' => '2026-12-21T10:02:11.000Z', 'via' => 'evil'],
        ]])]]);

        $this->assertSame('pubready', $view['comments'][0]['replies'][0]['via']);
    }

    public function testOpenCountIsReadFromTheListAnswer(): void
    {
        $this->assertSame(4, PubreadyCommentsView::openCount(['openCount' => 4, 'comments' => []]));
        $this->assertSame(0, PubreadyCommentsView::openCount(['comments' => []]));
    }

    public function testAReplyThatIsNotAnObjectIsDropped(): void
    {
        $c = PubreadyCommentsView::fromList(['comments' => [self::comment(['replies' => ['<b>x</b>', null, ['content' => 'kept']]])]])['comments'][0];

        $this->assertSame([['id' => '', 'authorName' => '', 'content' => 'kept', 'createdAt' => '', 'via' => 'pubready']], $c['replies']);
    }

    public function testAResolvedBlockIsReadOnlyForAClosedCommentAndOnlyAsAnObject(): void
    {
        $open = PubreadyCommentsView::fromList(['comments' => [self::comment(['status' => 'open'])]])['comments'][0];
        $notAnObject = PubreadyCommentsView::fromList(['comments' => [self::comment(['status' => 'wont_fix', 'resolved' => 'yes'])]])['comments'][0];
        $emptyName = PubreadyCommentsView::fromList(['comments' => [self::comment(['resolved' => ['byName' => '', 'note' => '', 'at' => 'yesterday']])]])['comments'][0];

        $this->assertNull($open['resolved']);
        $this->assertNull($notAnObject['resolved']);
        $this->assertSame(['byName' => null, 'at' => '', 'via' => 'pubready', 'note' => null], $emptyName['resolved']);
    }

    public function testHtmlFromPubreadyIsKeptAsTextForTheTemplateToEscape(): void
    {
        $c = PubreadyCommentsView::fromList(['comments' => [self::comment([
            'content' => '<script>alert(1)</script>',
            'authorName' => '<img src=x onerror=alert(1)>',
            'quotedText' => '{{ 7*7 }}',
            'sectionId' => '"><svg onload=alert(1)>',
        ])]])['comments'][0];

        // Unchanged, so nothing is double-escaped; pubreadyComments.tpl escapes every value.
        $this->assertSame('<script>alert(1)</script>', $c['content']);
        $this->assertSame('<img src=x onerror=alert(1)>', $c['authorName']);
        $this->assertSame('{{ 7*7 }}', $c['quotedText']);
        $this->assertSame('"><svg onload=alert(1)>', $c['sectionId']);
    }
}
