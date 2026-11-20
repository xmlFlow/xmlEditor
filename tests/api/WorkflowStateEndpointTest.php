<?php

use PHPUnit\Framework\TestCase;

/**
 * GET submissions/workflow-state feeds the pubReady Editorial Office stepper.
 * It reads many submissions in one call, so the access rules must hold per id.
 */
class WorkflowStateEndpointTest extends TestCase
{
    private string $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handler = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php');
    }

    private function methodBody(string $name): string
    {
        preg_match('/function ' . $name . '\(.*?(?=\n    (?:public|private|protected) function |\n}\s*$)/s', $this->handler, $m);
        $this->assertNotEmpty($m, "$name should be defined");
        return $m[0];
    }

    /** The endpoint array that registers the workflow-state route. */
    private function routeEntry(): string
    {
        $pos = strpos($this->handler, "'pattern' => \$this->getEndpointPattern() . '/submissions/workflow-state'");
        $this->assertNotFalse($pos, 'the workflow-state route should be registered');
        $end = strpos($this->handler, '],', strpos($this->handler, "'roles' =>", $pos));
        return substr($this->handler, $pos, $end - $pos);
    }

    public function testRouteIsRegisteredAsGet(): void
    {
        $entry = $this->routeEntry();
        $this->assertStringContainsString("'handler' => [\$this, 'getWorkflowState']", $entry);
        $get = strpos($this->handler, "'GET' => [");
        $put = strpos($this->handler, "'PUT' => [");
        $route = strpos($this->handler, "'/submissions/workflow-state'");
        $this->assertTrue($get < $route && $route < $put, 'the route must be a GET route');
    }

    public function testAuthorsAndReviewersAreNotAdmitted(): void
    {
        $entry = $this->routeEntry();
        $this->assertStringNotContainsString('ROLE_ID_AUTHOR', $entry);
        $this->assertStringNotContainsString('ROLE_ID_REVIEWER', $entry);
        $this->assertStringContainsString('ROLE_ID_MANAGER', $entry);
    }

    public function testIdsAreParsedBeforeAnyLookup(): void
    {
        $body = $this->methodBody('getWorkflowState');
        $parse = strpos($body, 'WorkflowState::parseIds(');
        $this->assertNotFalse($parse);
        $this->assertLessThan(strpos($body, "Services::get('submission')->get("), $parse);
    }

    public function testEverySubmissionPassesTheSubmissionGuard(): void
    {
        $body = $this->methodBody('getWorkflowState');
        $this->assertStringContainsString('$this->authorizeSubmissionAccess($request, $submission)', $body);
    }

    public function testRefusedAndForeignIdsAreReportedTheSameWay(): void
    {
        // Telling "no access" from "not in this journal" would let a key probe ids.
        $body = $this->methodBody('getWorkflowState');
        $this->assertStringContainsString("'notFound'", $body);
        $this->assertStringNotContainsString('withStatus(403)', $body);
        $this->assertStringNotContainsString('withStatus(404)', $body);
    }

    public function testReadsTheLatestReviewRoundAndDecision(): void
    {
        $body = $this->methodBody('getWorkflowState');
        $this->assertStringContainsString('getLastReviewRoundBySubmissionId($id, $reviewStage)', $body);
        $this->assertStringContainsString('foreach ([3] as $reviewStage)', $body, 'OJS has one review stage');
        $this->assertStringContainsString('->getEditorDecisions($id)', $body);
        $this->assertStringContainsString('WorkflowState::latestDecision(', $body);
    }

    public function testHelperIsLoadedByTheHandler(): void
    {
        $this->assertStringContainsString("import('plugins.generic.xmlEditor.classes.WorkflowState')", $this->methodBody('getWorkflowState'));
    }

    public function testRouteIsDocumented(): void
    {
        $readme = file_get_contents(dirname(__FILE__) . '/../../README.md');
        $this->assertStringContainsString('submissions/workflow-state', $readme);
    }
}
