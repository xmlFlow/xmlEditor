<?php

namespace APP\plugins\generic\xmlEditor\tests;

use PHPUnit\Framework\TestCase;
use PKP\plugins\GenericPlugin;
use APP\plugins\generic\xmlEditor\JournalMetadataService;

class JournalMetadataServiceTest extends TestCase
{
    private $service;
    private $mockPlugin;
    private $settings = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->mockPlugin = $this->createMock(GenericPlugin::class);

        $this->settings = [];

        $this->mockPlugin->method('getSetting')
            ->willReturnCallback(function ($contextId, $key) {
                return $this->settings[$contextId][$key] ?? null;
            });

        $this->mockPlugin->method('updateSetting')
            ->willReturnCallback(function ($contextId, $key, $value) {
                if (!isset($this->settings[$contextId])) {
                    $this->settings[$contextId] = [];
                }
                $this->settings[$contextId][$key] = $value;
            });

        require_once dirname(__DIR__) . '/classes/JournalMetadataService.php';

        $this->service = new JournalMetadataService($this->mockPlugin);
    }

    public function testGetStoredMetadataReturnsNullWhenNotSynced(): void
    {
        $result = $this->service->getStoredMetadata(1);
        $this->assertNull($result);
    }

    public function testGetLastSyncedAtReturnsNullWhenNeverSynced(): void
    {
        $result = $this->service->getLastSyncedAt(1);
        $this->assertNull($result);
    }

    public function testNeedsSyncReturnsTrueWhenNeverSynced(): void
    {
        $result = $this->service->needsSync(1);
        $this->assertTrue($result);
    }

    public function testNeedsSyncReturnsFalseWhenRecentlySynced(): void
    {
        $this->settings[1] = [
            'lastSyncedTimestamp' => time() - 3600,
        ];

        $result = $this->service->needsSync(1, 24);
        $this->assertFalse($result);
    }

    public function testNeedsSyncReturnsTrueWhenSyncIsOld(): void
    {
        $this->settings[1] = [
            'lastSyncedTimestamp' => time() - (25 * 3600),
        ];

        $result = $this->service->needsSync(1, 24);
        $this->assertTrue($result);
    }

    public function testGetSyncStatusWhenNotSynced(): void
    {
        $status = $this->service->getSyncStatus(1);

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

        $status = $this->service->getSyncStatus(1);

        $this->assertIsArray($status);
        $this->assertTrue($status['isSynced']);
        $this->assertEquals($syncTime, $status['lastSyncedAt']);
        $this->assertEquals($syncTimestamp, $status['lastSyncedTimestamp']);
        $this->assertNotNull($status['formattedDate']);
    }

    public function testGetMetadataValueReturnsDefaultWhenNotSynced(): void
    {
        $result = $this->service->getMetadataValue(1, 'name', 'Default');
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

        $result = $this->service->getMetadataValue(1, 'name');
        $this->assertEquals('Test Journal', $result);

        $result = $this->service->getMetadataValue(1, 'slug');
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

        $result = $this->service->getMetadataValue(1, 'nonexistent', 'default_value');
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

        $result = $this->service->getStoredMetadata(1);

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

        $result = $this->service->getLastSyncedTimestamp(1);

        $this->assertIsInt($result);
        $this->assertEquals($timestamp, $result);
    }
}
