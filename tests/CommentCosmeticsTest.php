<?php

use PHPUnit\Framework\TestCase;

/** Small text defects the end-to-end run found on OJS 3.5. */
class CommentCosmeticsTest extends TestCase
{
    public function testTheSharedMailDoesNotSayCommentS(): void
    {
        foreach (glob(__DIR__ . '/../locale/*/emails.po') as $file) {
            $po = (string) file_get_contents($file);
            $this->assertStringNotContainsString('comment(s)', $po, $file);
            $this->assertStringNotContainsString('Kommentar(e)', $po, $file);
        }
    }

    /** A line break between the name and ", date" printed "Buskins , 2026-…". */
    public function testNoSpaceBeforeTheCommaAfterTheClosersName(): void
    {
        $tpl = (string) file_get_contents(__DIR__ . '/../templates/pubreadyComments.tpl');
        $this->assertDoesNotMatchRegularExpression('/\{\/if\}\s+\{if \$comment\.resolved\.atLabel\}, /', $tpl);
        $this->assertStringContainsString('{/if}{if $comment.resolved.atLabel}, ', $tpl);
    }
}
