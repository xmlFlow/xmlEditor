<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/PubreadyCommentsView.inc.php';

/**
 * Turns pubReady's list answer (contract §3.1/§3.2) into plain strings for
 * the template, and builds the dashboard entry. pubReady's data is
 * untrusted: wrong types are dropped, every string reaches HTML escaped.
 */
class PubreadyCommentsViewTest extends TestCase
{
    private static function comment(array $over = []): array
    {
        return array_merge([
            'id' => '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11',
            'status' => 'open',
            'quotedText' => 'the passage',
            'sectionId' => 'sec-2',
            'content' => 'Please give the unit for table 2.',
            'authorName' => 'Dr. Petra Weber',
            'createdAt' => '2026-12-21T09:30:00.000Z',
            'resolved' => null,
            'replies' => [[
                'id' => 'r1',
                'authorName' => 'Jana Novak',
                'content' => 'Added µm to the column head.',
                'createdAt' => '2026-12-21T10:02:11.000Z',
                'via' => 'ojs',
            ]],
        ], $over);
    }

    public function testAListAnswerBecomesPlainRows(): void
    {
        $view = PubreadyCommentsView::fromList(['submissionId' => 42, 'openCount' => 1, 'comments' => [self::comment()]]);

        $this->assertSame(1, $view['openCount']);
        $this->assertSame([
            'id' => '7f3c2a10-4b5e-4c8d-9a1f-2e6b8d0c4a11',
            'status' => 'open',
            'isOpen' => true,
            'quotedText' => 'the passage',
            'sectionId' => 'sec-2',
            'content' => 'Please give the unit for table 2.',
            'authorName' => 'Dr. Petra Weber',
            'authorInitials' => 'PW',
            'createdAt' => '2026-12-21 09:30 UTC',
            'createdAtTs' => gmmktime(9, 30, 0, 12, 21, 2026),
            'resolved' => null,
            'replies' => [[
                'authorName' => 'Jana Novak',
                'authorInitials' => 'JN',
                'content' => 'Added µm to the column head.',
                'createdAt' => '2026-12-21 10:02 UTC',
                'createdAtTs' => gmmktime(10, 2, 11, 12, 21, 2026),
                'viaOjs' => true,
            ]],
            'number' => 1,
        ], $view['comments'][0]);
    }

    public function testAResolvedComment(): void
    {
        $view = PubreadyCommentsView::fromList(['openCount' => 0, 'comments' => [self::comment([
            'status' => 'resolved',
            'resolved' => ['byName' => 'Jana Novak', 'at' => '2026-12-21T11:00:00.000Z', 'via' => 'ojs', 'note' => 'Fixed'],
        ])]]);

        $this->assertFalse($view['comments'][0]['isOpen']);
        $this->assertSame(
            ['byName' => 'Jana Novak', 'at' => '2026-12-21 11:00 UTC', 'atTs' => gmmktime(11, 0, 0, 12, 21, 2026), 'viaOjs' => true, 'note' => 'Fixed'],
            $view['comments'][0]['resolved']
        );
    }

    public function testWontFixIsClosedToo(): void
    {
        $view = PubreadyCommentsView::fromList(['openCount' => 0, 'comments' => [self::comment(['status' => 'wont_fix', 'resolved' => [
            'byName' => null, 'at' => '2026-12-21T11:00:00.000Z', 'via' => 'pubready', 'note' => null,
        ]])]]);
        $this->assertSame('wont_fix', $view['comments'][0]['status']);
        $this->assertFalse($view['comments'][0]['isOpen']);
        $this->assertSame('', $view['comments'][0]['resolved']['byName']);
        $this->assertFalse($view['comments'][0]['resolved']['viaOjs']);
    }

    public function testMalformedEntriesAreDropped(): void
    {
        $view = PubreadyCommentsView::fromList(['openCount' => 'x', 'comments' => [
            'not an object',
            self::comment(['id' => '../evil']),
            self::comment(['status' => 'deleted']),
            self::comment(['content' => ['<b>']]),
            self::comment(['replies' => ['bad', ['content' => 5]]]),
        ]]);

        $this->assertSame(0, $view['openCount']);
        $this->assertCount(2, $view['comments']);
        // A bad reply is dropped, the comment stays.
        $this->assertSame([], $view['comments'][1]['replies']);
        $this->assertSame('', $view['comments'][0]['content']);
    }

    public function testAnAnswerThatIsNoListIsEmpty(): void
    {
        $this->assertSame(['openCount' => 0, 'comments' => []], PubreadyCommentsView::fromList(null));
        $this->assertSame(['openCount' => 0, 'comments' => []], PubreadyCommentsView::fromList(['comments' => 'x']));
    }

    public function testOpenCountIsTakenFromTheAnswer(): void
    {
        $this->assertSame(3, PubreadyCommentsView::openCount(['openCount' => 3]));
        $this->assertNull(PubreadyCommentsView::openCount(['openCount' => -1]));
        $this->assertNull(PubreadyCommentsView::openCount(['openCount' => '3']));
        $this->assertNull(PubreadyCommentsView::openCount(null));
    }

    public function testTheDashboardEntryIsATabWithTheCount(): void
    {
        $html = PubreadyCommentsView::entryHtml(
            'https://ojs.example/index.php/j/xmlEditor/comments/42',
            'pubReady comments ({$count} open)',
            'pubReady comments',
            'Open the comments',
            'unavailable',
            2
        );

        $this->assertStringStartsWith('<tab id="xmlEditorPubreadyComments" label="pubReady comments (2 open)">', $html);
        $this->assertStringContainsString('<a href="https://ojs.example/index.php/j/xmlEditor/comments/42">Open the comments</a>', $html);
        $this->assertStringContainsString(' v-pre>', $html);
        $this->assertStringNotContainsString('unavailable', $html);
        $this->assertStringEndsWith('</tab>', $html);
    }

    public function testWithoutACountTheEntrySaysCommentsAreUnavailable(): void
    {
        $html = PubreadyCommentsView::entryHtml('https://ojs.example/x', 'n ({$count})', 'pubReady comments', 'Open', 'Comments are not available right now.', null);

        $this->assertStringContainsString('label="pubReady comments"', $html);
        $this->assertStringContainsString('Comments are not available right now.', $html);
        $this->assertStringContainsString('<a href="https://ojs.example/x">Open</a>', $html);
    }

    public function testTheEntryEscapesEverything(): void
    {
        $html = PubreadyCommentsView::entryHtml('https://x/"><script>', '"><b>{$count}', '<i>', '<script>a</script>', '{{ evil }}', null);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('"><script', $html);
        $this->assertStringContainsString('href="https://x/&quot;&gt;&lt;script&gt;"', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testAnUntranslatedKeyRendersNoEntry(): void
    {
        $this->assertSame('', PubreadyCommentsView::entryHtml('https://x', '##a##', 'b', 'c', 'd', 1));
        $this->assertSame('', PubreadyCommentsView::entryHtml('https://x', 'a {$count}', '##b##', 'c', 'd', null));
        $this->assertSame('', PubreadyCommentsView::entryHtml('https://x', 'a', 'b', '##c##', 'd', 1));
    }
}
