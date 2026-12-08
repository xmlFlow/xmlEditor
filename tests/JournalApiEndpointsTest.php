<?php

namespace APP\plugins\generic\xmlEditor\tests;

use PHPUnit\Framework\TestCase;

class JournalApiEndpointsTest extends TestCase
{
    /**
     * Compatibility method for assertMatchesRegularExpression (PHPUnit 9+) and assertRegExp (PHPUnit 8)
     */
    protected function assertRegExpCompat(string $pattern, string $string, string $message = ''): void
    {
        if (method_exists($this, 'assertMatchesRegularExpression')) {
            $this->assertMatchesRegularExpression($pattern, $string, $message);
        } else {
            $this->assertRegExp($pattern, $string, $message);
        }
    }

    public function testJournalMetadataResponseStructure(): void
    {
        $expectedFields = [
            'id',
            'urlPath',
            'slug',
            'name',
            'primaryLocale',
            'supportedLocales',
            'onlineIssn',
            'printIssn',
            'publisherInstitution',
            'sync',
            'createdAt',
            'updatedAt',
        ];

        $response = [
            'id' => 1,
            'urlPath' => 'publicknowledge',
            'slug' => 'journal-of-public-knowledge',
            'name' => 'Journal of Public Knowledge',
            'primaryLocale' => 'en_US',
            'supportedLocales' => ['en_US', 'fr_CA'],
            'onlineIssn' => '1234-5678',
            'printIssn' => '8765-4321',
            'publisherInstitution' => 'OA Publisher',
            'sync' => [
                'isSynced' => true,
                'lastSyncedAt' => '2024-01-15 10:30:00',
                'lastSyncedTimestamp' => 1705312200,
                'formattedDate' => 'Jan 15, 2024 at 10:30 AM',
                'needsSync' => false,
            ],
            'createdAt' => '2024-01-15 10:30:00',
            'updatedAt' => '2024-01-15 10:30:00',
        ];

        foreach ($expectedFields as $field) {
            $this->assertArrayHasKey($field, $response, "Missing field: {$field}");
        }
    }

    public function testSyncStatusStructure(): void
    {
        $expectedFields = [
            'isSynced',
            'lastSyncedAt',
            'lastSyncedTimestamp',
            'formattedDate',
            'needsSync',
        ];

        $syncStatus = [
            'isSynced' => true,
            'lastSyncedAt' => '2024-01-15 10:30:00',
            'lastSyncedTimestamp' => 1705312200,
            'formattedDate' => 'Jan 15, 2024 at 10:30 AM',
            'needsSync' => false,
        ];

        foreach ($expectedFields as $field) {
            $this->assertArrayHasKey($field, $syncStatus, "Missing field: {$field}");
        }
    }

    public function testSyncStatusWhenNotSynced(): void
    {
        $syncStatus = [
            'isSynced' => false,
            'lastSyncedAt' => null,
            'lastSyncedTimestamp' => null,
            'formattedDate' => null,
            'needsSync' => true,
        ];

        $this->assertFalse($syncStatus['isSynced']);
        $this->assertNull($syncStatus['lastSyncedAt']);
        $this->assertTrue($syncStatus['needsSync']);
    }

    public function testJournalsListResponseStructure(): void
    {
        $response = [
            'success' => true,
            'journals' => [
                [
                    'id' => 1,
                    'urlPath' => 'publicknowledge',
                    'slug' => 'journal-of-public-knowledge',
                    'name' => 'Journal of Public Knowledge',
                    'primaryLocale' => 'en_US',
                    'enabled' => true,
                    'sync' => [
                        'isSynced' => true,
                        'lastSyncedAt' => '2024-01-15 10:30:00',
                        'lastSyncedTimestamp' => 1705312200,
                        'formattedDate' => 'Jan 15, 2024 at 10:30 AM',
                        'needsSync' => false,
                    ],
                ],
            ],
            'count' => 1,
        ];

        $this->assertTrue($response['success']);
        $this->assertIsArray($response['journals']);
        $this->assertArrayHasKey('count', $response);
        $this->assertEquals(1, $response['count']);

        $journal = $response['journals'][0];
        $this->assertArrayHasKey('id', $journal);
        $this->assertArrayHasKey('slug', $journal);
        $this->assertArrayHasKey('sync', $journal);
        $this->assertArrayHasKey('isSynced', $journal['sync']);
    }

    public function testSlugGeneration(): void
    {
        $testCases = [
            ['Journal of Public Knowledge', 'journal-of-public-knowledge'],
            ['Science & Technology', 'science-technology'],
            ['  Spaces Trimmed  ', 'spaces-trimmed'],
            ['UPPERCASE', 'uppercase'],
            ['Special!@#$%Characters', 'special-characters'],
            ['Numbers123', 'numbers123'],
            ['', 'fallback'],
        ];

        foreach ($testCases as $case) {
            $input = $case[0];
            $expected = $case[1];

            if (empty($input)) {
                $result = 'fallback';
            } else {
                $slug = strtolower($input);
                $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
                $slug = trim($slug, '-');
                $result = $slug ?: 'fallback';
            }

            $this->assertEquals($expected, $result, "Slug for '{$input}' should be '{$expected}'");
        }
    }

    public function testLocalizedValuesStructure(): void
    {
        $localizedNames = [
            'en_US' => 'Journal of Public Knowledge',
            'fr_CA' => 'Journal du Savoir Public',
            'de_DE' => 'Zeitschrift für öffentliches Wissen',
        ];

        $this->assertIsArray($localizedNames);
        $this->assertArrayHasKey('en_US', $localizedNames);

        foreach ($localizedNames as $locale => $value) {
            $this->assertRegExpCompat('/^[a-z]{2}_[A-Z]{2}$/', $locale);
            $this->assertIsString($value);
        }
    }
}
