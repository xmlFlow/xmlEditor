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
