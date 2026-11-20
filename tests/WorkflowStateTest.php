<?php

use APP\plugins\generic\xmlEditor\WorkflowState;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../WorkflowState.php';

class WorkflowStateTest extends TestCase
{
    private function assertRefused(mixed $raw): void
    {
        $result = WorkflowState::parseIds($raw);
        $this->assertFalse($result['ok'], 'the ids should be refused');
        $this->assertSame(400, $result['status']);
        $this->assertSame('invalid_ids', $result['error']);
        $this->assertNotSame('', $result['errorMessage']);
    }

    public function testParsesACommaSeparatedList(): void
    {
        $this->assertSame(['ok' => true, 'ids' => [12, 7, 300]], WorkflowState::parseIds('12,7,300'));
    }

    public function testParsesAnArrayAndDropsDuplicatesKeepingFirstOrder(): void
    {
        $this->assertSame(['ok' => true, 'ids' => [5, 9]], WorkflowState::parseIds(['5', '9', '5']));
    }

    public function testToleratesSpacesAroundIds(): void
    {
        $this->assertSame(['ok' => true, 'ids' => [1, 2]], WorkflowState::parseIds(' 1 , 2 '));
    }

    public function testRefusesMissingOrEmptyIds(): void
    {
        $this->assertRefused(null);
        $this->assertRefused('');
        $this->assertRefused([]);
        $this->assertRefused(',');
    }

    public function testRefusesAnythingButPositiveIntegers(): void
    {
        foreach (['0', '-1', '1.5', 'abc', '1e3', '0x10', '12;DROP', '١٢'] as $bad) {
            $this->assertRefused("1,$bad");
        }
        $this->assertRefused([['nested']]);
        $this->assertRefused(['ids' => '1']);
    }

    public function testRefusesAnIdBeyondThe32BitRange(): void
    {
        $this->assertRefused('2147483648');
        $this->assertSame(['ok' => true, 'ids' => [2147483647]], WorkflowState::parseIds('2147483647'));
    }

    public function testRefusesMoreThanTheBatchLimit(): void
    {
        $this->assertSame(100, WorkflowState::MAX_IDS);
        $this->assertTrue(WorkflowState::parseIds(implode(',', range(1, 100)))['ok']);
        $this->assertRefused(implode(',', range(1, 101)));
    }

    public function testRefusesAnOversizedRawValueBeforeSplitting(): void
    {
        $this->assertRefused(str_repeat('1,', 5000));
    }

    public function testMapsSubmissionStatuses(): void
    {
        $this->assertSame('queued', WorkflowState::statusKey(1));
        $this->assertSame('published', WorkflowState::statusKey(3));
        $this->assertSame('declined', WorkflowState::statusKey(4));
        $this->assertSame('scheduled', WorkflowState::statusKey(5));
        $this->assertSame('unknown', WorkflowState::statusKey(2));
        $this->assertSame('unknown', WorkflowState::statusKey(null));
    }

    public function testMapsEveryCoreReviewRoundStatus(): void
    {
        $expected = [
            1 => 'revisionsRequested',
            2 => 'resubmitForReview',
            3 => 'sentToExternal',
            4 => 'accepted',
            5 => 'declined',
            6 => 'pendingReviewers',
            7 => 'pendingReviews',
            8 => 'reviewsReady',
            9 => 'reviewsCompleted',
            10 => 'reviewsOverdue',
            11 => 'revisionsSubmitted',
            12 => 'pendingRecommendations',
            13 => 'recommendationsReady',
            14 => 'recommendationsCompleted',
            15 => 'resubmitForReviewSubmitted',
            16 => 'returnedToReview',
        ];
        foreach ($expected as $code => $key) {
            $this->assertSame($key, WorkflowState::reviewRoundStatusKey($code), "status $code");
        }
        $this->assertSame('unknown', WorkflowState::reviewRoundStatusKey(99));
        $this->assertSame('unknown', WorkflowState::reviewRoundStatusKey(null));
    }

    public function testBuildsARowWithReviewRoundAndLastDecision(): void
    {
        $row = WorkflowState::row(
            submissionId: 12,
            status: 1,
            stageId: 3,
            dateLastActivity: '2026-11-18 10:00:00',
            reviewRounds: [['stageId' => 3, 'round' => 2, 'status' => 7]],
            lastDecision: ['decision' => 8, 'stageId' => 3, 'dateDecided' => '2026-11-10 09:00:00'],
        );

        $this->assertSame([
            'submissionId' => 12,
            'status' => 'queued',
            'stageId' => 3,
            'dateLastActivity' => '2026-11-18 10:00:00',
            'reviewRounds' => [['stageId' => 3, 'round' => 2, 'status' => 'pendingReviews']],
            'lastDecision' => ['decision' => 8, 'stageId' => 3, 'dateDecided' => '2026-11-10 09:00:00'],
        ], $row);
    }

    public function testBuildsARowWithoutReviewOrDecision(): void
    {
        $row = WorkflowState::row(
            submissionId: 4,
            status: 3,
            stageId: 5,
            dateLastActivity: null,
            reviewRounds: [],
            lastDecision: null,
        );

        $this->assertSame('published', $row['status']);
        $this->assertNull($row['dateLastActivity']);
        $this->assertSame([], $row['reviewRounds']);
        $this->assertNull($row['lastDecision']);
    }

    public function testAStageOutsideTheWorkflowIsNull(): void
    {
        foreach ([0, 6, -1, null] as $stage) {
            $row = WorkflowState::row(1, 1, $stage, null, [], null);
            $this->assertNull($row['stageId'], var_export($stage, true));
        }
    }

    public function testDropsARoundOutsideTheWorkflow(): void
    {
        $row = WorkflowState::row(1, 1, 4, null, [['stageId' => 9, 'round' => 1, 'status' => 4]], null);
        $this->assertSame([], $row['reviewRounds']);
    }

    public function testLatestDecisionIsTheNewestOfCoresList(): void
    {
        // the decision Collector orders by date_decided ASC only; two
        // decisions in the same second are told apart by their id.
        $decisions = [
            ['editDecisionId' => 4, 'stageId' => 1, 'decision' => '8', 'dateDecided' => '2026-11-01 09:00:00'],
            ['editDecisionId' => 9, 'stageId' => '3', 'decision' => '11', 'dateDecided' => '2026-11-10 09:00:00'],
            ['editDecisionId' => 7, 'stageId' => 3, 'decision' => '2', 'dateDecided' => '2026-11-10 09:00:00'],
        ];
        $this->assertSame(
            ['decision' => 11, 'stageId' => 3, 'dateDecided' => '2026-11-10 09:00:00'],
            WorkflowState::latestDecision($decisions)
        );
    }

    public function testLatestDecisionIsNullWithoutDecisions(): void
    {
        $this->assertNull(WorkflowState::latestDecision([]));
    }

    public function testLatestDecisionKeepsAMissingDateAsNull(): void
    {
        $this->assertSame(
            ['decision' => 1, 'stageId' => null, 'dateDecided' => null],
            WorkflowState::latestDecision([['editDecisionId' => 1, 'stageId' => null, 'decision' => 1, 'dateDecided' => '']])
        );
    }
}
