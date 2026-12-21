<?php

use APP\plugins\generic\xmlEditor\PubreadyCommentsPage;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyCommentsPage.php';

/**
 * The comments page address is built in ONE place: the e-mail link, the
 * dashboard tab and the handler's redirect must point at the route the
 * plugin registers in callbackLoadHandler.
 */
class PubreadyCommentsPageTest extends TestCase
{
    private static function source(string $file): string
    {
        return (string) file_get_contents(dirname(__FILE__) . '/../' . $file);
    }

    public function testThePageIsXmlEditorCommentsWithTheSubmissionIdAsPath(): void
    {
        $this->assertSame('xmlEditor', PubreadyCommentsPage::PAGE);
        $this->assertSame('comments', PubreadyCommentsPage::OP_COMMENTS);
        $this->assertSame('commentAction', PubreadyCommentsPage::OP_ACTION);
    }

    public function testTheLoadHandlerRoutesTheHelpersOps(): void
    {
        $plugin = self::source('XmlEditorPlugin.php');
        $this->assertStringContainsString("case PubreadyCommentsPage::PAGE . '/' . PubreadyCommentsPage::OP_COMMENTS:", $plugin);
        $this->assertStringContainsString("case PubreadyCommentsPage::PAGE . '/' . PubreadyCommentsPage::OP_ACTION:", $plugin);
    }

    /**
     * OJS 3.4's PKPPageRouter uses a handler set by a LoadHandler hook ONLY
     * when the hook returns true; otherwise it looks for pages/xmlEditor/index.php,
     * which does not exist, and every comments request answered 404.
     */
    public function testTheLoadHandlerClaimsTheCommentsRequest(): void
    {
        $plugin = self::source('XmlEditorPlugin.php');
        $start = strpos($plugin, "case PubreadyCommentsPage::PAGE . '/' . PubreadyCommentsPage::OP_ACTION:");
        $this->assertNotFalse($start);
        $end = strpos($plugin, 'case ', $start + 10);
        $this->assertNotFalse($end);
        $branch = substr($plugin, $start, $end - $start);
        $this->assertStringContainsString('new PubreadyCommentsHandler($this);', $branch);
        $this->assertMatchesRegularExpression('/return (?:Hook::ABORT|true);/', $branch, 'the comments case must return true so OJS uses the handler');
    }

    public function testEveryLinkToTheCommentsPageUsesTheHelper(): void
    {
        $this->assertStringContainsString('PubreadyCommentsPage::url(', self::source('CommentMailer.php'));
        $this->assertStringContainsString('PubreadyCommentsPage::url(', self::source('XmlEditorPlugin.php'));
        $this->assertStringContainsString('PubreadyCommentsPage::url(', self::source('controllers/PubreadyCommentsHandler.php'));
        foreach (['CommentMailer.php', 'XmlEditorPlugin.php', 'controllers/PubreadyCommentsHandler.php'] as $file) {
            $this->assertDoesNotMatchRegularExpression("~'xmlEditor',\s*'comments'~", self::source($file), $file);
        }
    }
}
