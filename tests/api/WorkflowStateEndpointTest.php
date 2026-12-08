<?php

use PHPUnit\Framework\TestCase;

/**
 * GET submissions/workflow-state feeds the pubReady Editorial Office stepper.
 * It reads many submissions in one call, so the access rules must hold per id.
 */
class WorkflowStateEndpointTest extends TestCase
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

    /** The route group that registers the workflow-state route. */
    private function routeGroup(): string
    {
        $pos = strpos($this->source, "Route::get('submissions/workflow-state'");
        $this->assertNotFalse($pos, 'the workflow-state route should be registered');
        $start = strrpos(substr($this->source, 0, $pos), 'Route::middleware([');
        $this->assertNotFalse($start, 'the route must sit in a narrowed group');
        $end = strpos($this->source, '});', $pos);
        return substr($this->source, $start, $end - $start);
    }

    public function testRouteIsRegistered(): void
    {
        $this->assertStringContainsString(
            "Route::get('submissions/workflow-state', \$this->getWorkflowState(...))->name('xmlEditor.workflowState')",
            $this->source
        );
    }

    public function testAuthorsAreNotAdmitted(): void
    {
        $group = $this->routeGroup();
        $this->assertStringNotContainsString('ROLE_ID_AUTHOR', $group);
        $this->assertStringNotContainsString('ROLE_ID_REVIEWER', $group);
        $this->assertStringContainsString('Role::ROLE_ID_MANAGER', $group);
    }

    public function testIdsAreParsedBeforeAnyLookup(): void
    {
        $body = $this->methodBody('getWorkflowState');
        $parse = strpos($body, 'WorkflowState::parseIds(');
        $this->assertNotFalse($parse);
        $this->assertLessThan(strpos($body, 'Repo::submission()->get('), $parse);
    }

    public function testEverySubmissionPassesTheReadGuard(): void
    {
        $body = $this->methodBody('getWorkflowState');
        $this->assertStringContainsString('$this->denySubmissionAccess($submission, false)', $body);
    }

    public function testRefusedAndForeignIdsAreReportedTheSameWay(): void
    {
        // Telling "no access" from "not in this journal" would let a key probe ids.
        $body = $this->methodBody('getWorkflowState');
        $this->assertStringContainsString("'notFound'", $body);
        $this->assertStringNotContainsString('->json([\'error\' => \'You are not allowed', $body);
    }

    public function testReadsTheLatestReviewRoundAndDecision(): void
    {
        $body = $this->methodBody('getWorkflowState');
        $this->assertStringContainsString('getLastReviewRoundBySubmissionId($id, $reviewStage)', $body);
        $this->assertStringContainsString('Repo::decision()->getCollector()', $body);
        $this->assertStringContainsString('ORDER_DIR_DESC', $body);
    }

    public function testRouteIsDocumented(): void
    {
        $readme = file_get_contents(dirname(__FILE__) . '/../../README.md');
        $this->assertStringContainsString('submissions/workflow-state', $readme);
    }
}
