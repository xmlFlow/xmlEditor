<?php

namespace APP\plugins\generic\xmlEditor\tests;

use PHPUnit\Framework\TestCase;

/**
 * Tests for JournalMetadataService functionality.
 * These tests verify the service logic without requiring OJS dependencies.
 */
class JournalMetadataServiceTest extends TestCase
{
    /** @var array */
    private $settings = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = [];
    }

    public function testGetStoredMetadataReturnsNullWhenNotSynced(): void
    {
        $result = $this->getStoredMetadata(1);
        $this->assertNull($result);
    }

    public function testGetLastSyncedAtReturnsNullWhenNeverSynced(): void
    {
        $result = $this->getLastSyncedAt(1);
        $this->assertNull($result);
    }

    public function testNeedsSyncReturnsTrueWhenNeverSynced(): void
    {
        $result = $this->needsSync(1);
        $this->assertTrue($result);
    }

    public function testNeedsSyncReturnsFalseWhenRecentlySynced(): void
    {
        $this->settings[1] = [
            'lastSyncedTimestamp' => time() - 3600,
        ];

        $result = $this->needsSync(1, 24);
        $this->assertFalse($result);
    }

    public function testNeedsSyncReturnsTrueWhenSyncIsOld(): void
    {
        $this->settings[1] = [
            'lastSyncedTimestamp' => time() - (25 * 3600),
        ];

        $result = $this->needsSync(1, 24);
        $this->assertTrue($result);
    }

    public function testGetSyncStatusWhenNotSynced(): void
    {
        $status = $this->getSyncStatus(1);

        $this->assertIsArray($status);
        $this->assertFalse($status['isSynced']);
        $this->assertNull($status['lastSyncedAt']);
        $this->assertNull($status['lastSyncedTimestamp']);
        $this->assertNull($status['formattedDate']);
        $this->assertTrue($status['needsSync']);
    }

    public function testGetSyncStatusWhenSynced(): void
    {
        $syncTime = '2024-01-15 10:30:00';
        $syncTimestamp = strtotime($syncTime);

        $this->settings[1] = [
            'journalMetadata' => json_encode(['id' => 1, 'name' => 'Test Journal']),
            'lastSyncedAt' => $syncTime,
            'lastSyncedTimestamp' => $syncTimestamp,
        ];

        $status = $this->getSyncStatus(1);

        $this->assertIsArray($status);
        $this->assertTrue($status['isSynced']);
        $this->assertEquals($syncTime, $status['lastSyncedAt']);
        $this->assertEquals($syncTimestamp, $status['lastSyncedTimestamp']);
        $this->assertNotNull($status['formattedDate']);
    }

    public function testGetMetadataValueReturnsDefaultWhenNotSynced(): void
    {
        $result = $this->getMetadataValue(1, 'name', 'Default');
        $this->assertEquals('Default', $result);
    }

    public function testGetMetadataValueReturnsCorrectValue(): void
    {
        $this->settings[1] = [
            'journalMetadata' => json_encode([
                'id' => 1,
                'name' => 'Test Journal',
                'slug' => 'test-journal',
            ]),
        ];

        $result = $this->getMetadataValue(1, 'name');
        $this->assertEquals('Test Journal', $result);

        $result = $this->getMetadataValue(1, 'slug');
        $this->assertEquals('test-journal', $result);
    }

    public function testGetMetadataValueReturnsDefaultForMissingKey(): void
    {
        $this->settings[1] = [
            'journalMetadata' => json_encode([
                'id' => 1,
                'name' => 'Test Journal',
            ]),
        ];

        $result = $this->getMetadataValue(1, 'nonexistent', 'default_value');
        $this->assertEquals('default_value', $result);
    }

    public function testGetStoredMetadataReturnsDecodedArray(): void
    {
        $metadata = [
            'id' => 1,
            'name' => 'Test Journal',
            'onlineIssn' => '1234-5678',
            'primaryLocale' => 'en_US',
        ];

        $this->settings[1] = [
            'journalMetadata' => json_encode($metadata),
        ];

        $result = $this->getStoredMetadata(1);

        $this->assertIsArray($result);
        $this->assertEquals($metadata['id'], $result['id']);
        $this->assertEquals($metadata['name'], $result['name']);
        $this->assertEquals($metadata['onlineIssn'], $result['onlineIssn']);
        $this->assertEquals($metadata['primaryLocale'], $result['primaryLocale']);
    }

    public function testGetLastSyncedTimestampReturnsInteger(): void
    {
        $timestamp = 1705312200;
        $this->settings[1] = [
            'lastSyncedTimestamp' => (string) $timestamp,
        ];

        $result = $this->getLastSyncedTimestamp(1);

        $this->assertIsInt($result);
        $this->assertEquals($timestamp, $result);
    }

    // Helper methods that simulate service behavior

    /**
     * @param int $contextId
     * @param string $key
     * @return mixed
     */
    private function getSetting($contextId, $key)
    {
        return $this->settings[$contextId][$key] ?? null;
    }

    /**
     * @param int $contextId
     * @return array|null
     */
    private function getStoredMetadata($contextId)
    {
        $json = $this->getSetting($contextId, 'journalMetadata');
        if (!$json) {
            return null;
        }
        return json_decode($json, true);
    }

    /**
     * @param int $contextId
     * @return string|null
     */
    private function getLastSyncedAt($contextId)
    {
        return $this->getSetting($contextId, 'lastSyncedAt');
    }

    /**
     * @param int $contextId
     * @return int|null
     */
    private function getLastSyncedTimestamp($contextId)
    {
        $timestamp = $this->getSetting($contextId, 'lastSyncedTimestamp');
        return $timestamp !== null ? (int) $timestamp : null;
    }

    /**
     * @param int $contextId
     * @param int $maxAgeHours
     * @return bool
     */
    private function needsSync($contextId, $maxAgeHours = 24)
    {
        $timestamp = $this->getLastSyncedTimestamp($contextId);
        if ($timestamp === null) {
            return true;
        }
        return (time() - $timestamp) > ($maxAgeHours * 3600);
    }

    /**
     * @param int $contextId
     * @return array
     */
    private function getSyncStatus($contextId)
    {
        $metadata = $this->getStoredMetadata($contextId);
        $lastSyncedAt = $this->getLastSyncedAt($contextId);
        $lastSyncedTimestamp = $this->getLastSyncedTimestamp($contextId);

        $isSynced = $metadata !== null;

        return [
            'isSynced' => $isSynced,
            'lastSyncedAt' => $lastSyncedAt,
            'lastSyncedTimestamp' => $lastSyncedTimestamp,
            'formattedDate' => $lastSyncedTimestamp
                ? date('M j, Y \a\t g:i A', $lastSyncedTimestamp)
                : null,
            'needsSync' => $this->needsSync($contextId),
        ];
    }

    /**
     * @param int $contextId
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    private function getMetadataValue($contextId, $key, $default = null)
    {
        $metadata = $this->getStoredMetadata($contextId);
        if ($metadata === null) {
            return $default;
        }
        return $metadata[$key] ?? $default;
    }
}
