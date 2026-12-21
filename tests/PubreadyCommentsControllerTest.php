<?php

use APP\plugins\generic\xmlEditor\PubreadyCommentsClient;
use APP\plugins\generic\xmlEditor\PubreadyCommentsController;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyTransport.php';
require_once dirname(__FILE__) . '/../PubreadyActor.php';
require_once dirname(__FILE__) . '/../PubreadyResult.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsClient.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsView.php';
require_once dirname(__FILE__) . '/../PubreadyCommentsController.php';
require_once dirname(__FILE__) . '/support/RecordingPubreadyTransport.php';

/**
 * The flow behind the comments page, its POST actions and the dashboard
 * count: authorisation first, then at most one call to pubReady.
 */
class PubreadyCommentsControllerTest extends TestCase
{
    private const SECRET = 'B6cNFdr_OOaR9aBoKOvuitQ2e1anaSg8_CpRm5WnaSQ';

    /** @var list<string> */
    private array $logged = [];
    private int $roleLookups = 0;

    private function controller(?RecordingPubreadyTransport $transport, ?string $role, string $secret = self::SECRET): PubreadyCommentsController
    {
        $client = $transport === null ? null : new PubreadyCommentsClient('https://pubready.example', 'jrnl-1', $secret, $transport);
        return new PubreadyCommentsController(
            $client,
            function () use ($role): ?string {
                $this->roleLookups++;
                return $role;
            },
            17,
            'Jana Novak',
            function (string $line): void {
                $this->logged[] = $line;
            }
        );
    }

    private static function listBody(): string
    {
        return json_encode([
            'submissionId' => 42,
            'openCount' => 1,
            'comments' => [[
                'id' => 'c1', 'status' => 'open', 'quotedText' => 'q', 'sectionId' => null, 'content' => 'x',
                'authorName' => 'Ed', 'createdAt' => '2026-12-21T09:30:00.000Z', 'resolved' => null, 'replies' => [],
            ]],
        ]);
    }

    public function testAUserWithoutAccessIsRefusedAndPubreadyIsNeverCalled(): void
    {
        $t = new RecordingPubreadyTransport(200, self::listBody());
        $c = $this->controller($t, null);

        $this->assertSame('forbidden', $c->page(42)['state']);
        $this->assertSame(403, $c->page(42)['status']);
        $this->assertSame('forbidden', $c->act(42, 'reply', 'c1', 'Hi')['state']);
        $this->assertSame('forbidden', $c->act(42, 'resolve', 'c1', '')['state']);
        $this->assertSame('forbidden', $c->act(42, 'reopen', 'c1', '')['state']);
        $this->assertNull($c->openCount(42, 2.0));
        $this->assertSame([], $t->requests);
    }

    public function testMayAccessFollowsTheRoleWithoutCallingPubready(): void
    {
        $t = new RecordingPubreadyTransport();

        $this->assertTrue($this->controller($t, 'author')->mayAccess());
        $this->assertTrue($this->controller($t, 'editor')->mayAccess());
        $this->assertFalse($this->controller($t, null)->mayAccess());
        $this->assertSame([], $t->requests);
    }

    public function testTheRoleIsLookedUpBeforeAnythingElseEvenWhenTheFeatureIsOff(): void
    {
        $c = $this->controller(null, null);

        $this->assertSame('forbidden', $c->page(42)['state']);
        $this->assertSame(1, $this->roleLookups);
    }

    public function testFeatureOffShowsTheOffStateWithoutACall(): void
    {
        $c = $this->controller(null, 'author');

        $page = $c->page(42);
        $this->assertSame('off', $page['state']);
        $this->assertSame([], $page['comments']);
        $this->assertNull($c->openCount(42, 2.0));
        $this->assertSame('off', $c->act(42, 'reply', 'c1', 'Hi')['state']);
    }

    public function testThePageListsTheCommentsWithTheUsersRoleAsActor(): void
    {
        $t = new RecordingPubreadyTransport(200, self::listBody());
        $page = $this->controller($t, 'editor')->page(42);

        $this->assertSame('ok', $page['state']);
        $this->assertSame(200, $page['status']);
        $this->assertSame(1, $page['openCount']);
        $this->assertSame('c1', $page['comments'][0]['id']);
        $actor = json_decode(base64_decode(strtr($t->requests[0]['headers']['X-Pubready-Actor'], '-_', '+/')), true);
        $this->assertSame(['ojsUserId' => 17, 'name' => 'Jana Novak', 'role' => 'editor'], $actor);
    }

    public function testAnUnreachablePubreadyGivesTheUnavailableStateAndALogLine(): void
    {
        $t = new RecordingPubreadyTransport(0, '', new \RuntimeException('down'));
        $page = $this->controller($t, 'author')->page(42);

        $this->assertSame('unavailable', $page['state']);
        $this->assertSame(200, $page['status'], 'the OJS page itself still renders');
        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('submission 42', $this->logged[0]);
        $this->assertStringNotContainsString(self::SECRET, $this->logged[0]);
    }

    public function testTheCountUsesTheGivenTimeoutAndHidesOnFailure(): void
    {
        $t = new RecordingPubreadyTransport(200, self::listBody());
        $this->assertSame(1, $this->controller($t, 'author')->openCount(42, 2.0));
        $this->assertSame(2.0, $t->requests[0]['options']['timeout']);

        $down = new RecordingPubreadyTransport(500, '{"error":"internal_error"}');
        $this->assertNull($this->controller($down, 'author')->openCount(42, 2.0));
    }

    public function testReplySendsTheTextUnchanged(): void
    {
        $t = new RecordingPubreadyTransport(201, '{"comment":{"id":"c1"}}');
        $result = $this->controller($t, 'author')->act(42, 'reply', 'c1', "  Thanks.\n");

        $this->assertSame('done', $result['state']);
        $this->assertSame('{"content":"  Thanks.\n"}', $t->requests[0]['body']);
    }

    public function testResolveWithAnEmptyNoteSendsNoNote(): void
    {
        $t = new RecordingPubreadyTransport(200, '{"comment":{"id":"c1"}}');
        $this->assertSame('done', $this->controller($t, 'author')->act(42, 'resolve', 'c1', '')['state']);
        $this->assertSame('{}', $t->requests[0]['body']);
        $this->assertStringEndsWith('/comments/c1/resolve/', $t->requests[0]['url']);
    }

    public function testReopenIgnoresAnyText(): void
    {
        $t = new RecordingPubreadyTransport(200, '{"comment":{"id":"c1"}}');
        $this->assertSame('done', $this->controller($t, 'editor')->act(42, 'reopen', 'c1', 'ignored')['state']);
        $this->assertSame('{}', $t->requests[0]['body']);
    }

    public function testAnUnknownActionIsInvalidWithoutACall(): void
    {
        $t = new RecordingPubreadyTransport();
        $result = $this->controller($t, 'author')->act(42, 'delete', 'c1', '');

        $this->assertSame('invalid', $result['state']);
        $this->assertSame([], $t->requests);
    }

    public function testEmptyReplyTextIsInvalidWithAMessage(): void
    {
        $t = new RecordingPubreadyTransport();
        $result = $this->controller($t, 'author')->act(42, 'reply', 'c1', '   ');

        $this->assertSame('invalid', $result['state']);
        $this->assertSame('plugins.generic.xmlEditor.comments.error.content', $result['messageKey']);
        $this->assertSame([], $t->requests);
    }

    public function testATooLongNoteIsInvalidWithAMessage(): void
    {
        $result = $this->controller(new RecordingPubreadyTransport(), 'author')->act(42, 'resolve', 'c1', str_repeat('x', 2001));

        $this->assertSame('plugins.generic.xmlEditor.comments.error.note', $result['messageKey']);
    }

    public function testAStateConflictSaysTheCommentChanged(): void
    {
        $t = new RecordingPubreadyTransport(409, '{"error":"comment_not_open"}');
        $result = $this->controller($t, 'author')->act(42, 'resolve', 'c1', '');

        $this->assertSame('failed', $result['state']);
        $this->assertSame('plugins.generic.xmlEditor.comments.error.changed', $result['messageKey']);
    }

    /** A comment the user may not see (private, unshared) is "not found", not "try again later". */
    public function testANotFoundCommentSaysNotFoundAndIsLogged(): void
    {
        $t = new RecordingPubreadyTransport(404, '{"error":"not_found"}');
        $result = $this->controller($t, 'author')->act(42, 'reply', 'c1', 'Hi');

        $this->assertSame('failed', $result['state']);
        $this->assertSame('plugins.generic.xmlEditor.comments.error.notFound', $result['messageKey']);
        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('not_found', $this->logged[0]);
        $this->assertStringNotContainsString('Hi', $this->logged[0]);
    }

    public function testAnyOtherFailureSaysUnavailableAndIsLogged(): void
    {
        $t = new RecordingPubreadyTransport(500, '{"error":"internal"}');
        $result = $this->controller($t, 'author')->act(42, 'reply', 'c1', 'Hi');

        $this->assertSame('failed', $result['state']);
        $this->assertSame('plugins.generic.xmlEditor.comments.unavailable', $result['messageKey']);
        $this->assertCount(1, $this->logged);
        $this->assertStringNotContainsString('Hi', $this->logged[0]);
    }

    public function testAnUnsignableSecretIsLoggedAsASettingsProblem(): void
    {
        $page = $this->controller(new RecordingPubreadyTransport(), 'author', 'nope')->page(42);

        $this->assertSame('unavailable', $page['state']);
        $this->assertStringContainsString('check the plugin settings', $this->logged[0]);
    }

    /** The tab text spoke to editors as "shared with you" (e2e on OJS 3.4). */
    public function testTheEntryTextFollowsTheRole(): void
    {
        $this->assertSame('plugins.generic.xmlEditor.comments.tabText', $this->controller(null, 'author')->entryTextKey());
        $this->assertSame('plugins.generic.xmlEditor.comments.tabTextEditor', $this->controller(null, 'editor')->entryTextKey());
    }
}
