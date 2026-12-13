<?php

use PHPUnit\Framework\TestCase;

/**
 * GET sections lists the request journal's sections for pubReady. It must
 * never read another journal's sections and must stay read-only.
 */
class SectionsEndpointTest extends TestCase
{
    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php');
    }

    private function methodBody(string $name): string
    {
        preg_match('/function ' . $name . '\(.*?(?=\n    (?:public|private|protected) function |\n}\s*$)/s', $this->source, $m);
        $this->assertNotEmpty($m, "$name should be defined");
        return $m[0];
    }

    public function testRouteIsRegisteredAsGetOnly(): void
    {
        $this->assertStringContainsString(
            "Route::get('sections', \$this->listSections(...))->name('xmlEditor.sections')",
            $this->source
        );
        $this->assertSame(1, preg_match_all("/Route::\\w+\\('sections'/", $this->source), 'only one route may serve sections');
    }

    public function testSharesTheJournalMetadataAuthorisation(): void
    {
        // journal-metadata sits outside every narrowed group and so takes the
        // controller-wide role list; sections must sit in that same place.
        $routes = $this->methodBody('getGroupRoutes');
        $firstGroup = strpos($routes, 'Route::middleware([');
        $metadata = strpos($routes, "Route::get('journal-metadata'");
        $sections = strpos($routes, "Route::get('sections'");
        $this->assertNotFalse($sections);
        $this->assertLessThan($firstGroup, $metadata);
        $this->assertLessThan($firstGroup, $sections);
        $this->assertStringNotContainsString('ROLE_ID_REVIEWER', $this->methodBody('getRouteGroupMiddleware'));
    }

    public function testReadsOnlyTheRequestContext(): void
    {
        $body = $this->methodBody('listSections');
        $this->assertStringContainsString('$request->getContext()', $body);
        $this->assertStringContainsString('->filterByContextIds([$context->getId()])', $body);
        $this->assertStringNotContainsString('$illuminateRequest->', $body, 'no context or section id may come from the caller');
    }

    public function testAnswersTheSectionsEnvelope(): void
    {
        $body = $this->methodBody('listSections');
        $this->assertStringContainsString('use APP\\plugins\\generic\\xmlEditor\\SectionList;', $this->source);
        $this->assertStringContainsString('Repo::section()', $body);
        $this->assertStringContainsString('SectionList::row(', $body);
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
