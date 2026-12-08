<?php

use PHPUnit\Framework\TestCase;

/**
 * GET sections lists the request journal's sections for pubReady. It must
 * never read another journal's sections and must stay read-only.
 */
class SectionsEndpointTest extends TestCase
{
    private string $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handler = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.php');
    }

    private function methodBody(string $name): string
    {
        preg_match('/function ' . $name . '\(.*?(?=\n    (?:public|private|protected) function |\n}\s*$)/s', $this->handler, $m);
        $this->assertNotEmpty($m, "$name should be defined");
        return $m[0];
    }

    private function routeEntry(string $path): string
    {
        $pos = strpos($this->handler, "'pattern' => \$this->getEndpointPattern() . '$path'");
        $this->assertNotFalse($pos, "the $path route should be registered");
        $end = strpos($this->handler, '],', strpos($this->handler, "'roles' =>", $pos));
        return substr($this->handler, $pos, $end - $pos);
    }

    public function testRouteIsRegisteredAsGetOnly(): void
    {
        $entry = $this->routeEntry('/sections');
        $this->assertStringContainsString("'handler' => [\$this, 'listSections']", $entry);
        $get = strpos($this->handler, "'GET' => [");
        $put = strpos($this->handler, "'PUT' => [");
        $route = strpos($this->handler, "'/sections'");
        $this->assertTrue($get < $route && $route < $put, 'the route must be a GET route');
        $this->assertSame(1, substr_count($this->handler, "'/sections'"), 'only one method may serve sections');
    }

    public function testUsesTheJournalMetadataRoleList(): void
    {
        $roles = function (string $entry): string {
            preg_match("/'roles' => \[([^\]]*)/", $entry, $m);
            return $m[1];
        };
        $this->assertSame($roles($this->routeEntry('/journal-metadata')), $roles($this->routeEntry('/sections')));
        $this->assertStringNotContainsString('ROLE_ID_REVIEWER', $this->routeEntry('/sections'));
    }

    public function testReadsOnlyTheRequestContext(): void
    {
        $body = $this->methodBody('listSections');
        $this->assertStringContainsString('$request->getContext()', $body);
        $this->assertStringContainsString('->filterByContextIds([$context->getId()])', $body);
        $this->assertStringNotContainsString('getQueryParams', $body, 'no context or section id may come from the caller');
        $this->assertStringNotContainsString('$args[', $body);
    }

    public function testAnswersTheSectionsEnvelope(): void
    {
        $body = $this->methodBody('listSections');
        $this->assertStringContainsString('use APP\\plugins\\generic\\xmlEditor\\SectionList;', $this->handler);
        $this->assertStringContainsString('->filterByContextIds([$context->getId()])', $body);
        $this->assertStringContainsString("SectionList::row(", $body);
        $this->assertStringContainsString("getData('title')", $body);
        $this->assertStringContainsString("getData('abbrev')", $body);
        $this->assertStringContainsString("['sections' => SectionList::ordered(", $body);
    }

    public function testRouteIsDocumented(): void
    {
        $readme = file_get_contents(dirname(__FILE__) . '/../../README.md');
        $this->assertStringContainsString('api/v1/xmlEditor/sections', $readme);
    }
}
