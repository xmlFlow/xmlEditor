<?php

namespace APP\plugins\generic\xmlEditor\tests;

use PHPUnit\Framework\TestCase;
use APP\plugins\generic\xmlEditor\LocaleFilterService;

require_once dirname(__DIR__) . '/classes/LocaleFilterService.php';

class LocaleFilterServiceTest extends TestCase
{
    private LocaleFilterService $service;

    protected function setUp(): void
    {
        $this->service = new LocaleFilterService();
    }

    public function testFilterLocalizedDataRemovesUnsupportedLocales(): void
    {
        $data = [
            'en_US' => 'English Title',
            'de_DE' => 'German Title',
            'fr_CA' => 'French Title',
        ];
        $supportedLocales = ['en_US', 'fr_CA'];

        $result = $this->service->filterLocalizedData($data, $supportedLocales);

        $this->assertArrayHasKey('en_US', $result);
        $this->assertArrayHasKey('fr_CA', $result);
        $this->assertArrayNotHasKey('de_DE', $result);
        $this->assertCount(2, $result);
    }

    public function testFilterLocalizedDataKeepsAllWhenAllSupported(): void
    {
        $data = [
            'en_US' => 'English Title',
            'fr_CA' => 'French Title',
        ];
        $supportedLocales = ['en_US', 'fr_CA', 'de_DE'];

        $result = $this->service->filterLocalizedData($data, $supportedLocales);

        $this->assertEquals($data, $result);
    }

    public function testFilterLocalizedDataReturnsEmptyArrayWhenNoSupported(): void
    {
        $data = [
            'de_DE' => 'German Title',
            'es_ES' => 'Spanish Title',
        ];
        $supportedLocales = ['en_US', 'fr_CA'];

        $result = $this->service->filterLocalizedData($data, $supportedLocales);

        $this->assertEmpty($result);
    }

    public function testFilterLocalizedDataHandlesEmptyInput(): void
    {
        $result = $this->service->filterLocalizedData([], ['en_US']);
        $this->assertEmpty($result);

        $result = $this->service->filterLocalizedData(['en_US' => 'Test'], []);
        $this->assertEquals(['en_US' => 'Test'], $result);
    }

    public function testFilterPublicationMetadataFiltersMultipleFields(): void
    {
        $metadata = [
            'title' => [
                'en_US' => 'English Title',
                'de_DE' => 'German Title',
            ],
            'abstract' => [
                'en_US' => 'English Abstract',
                'de_DE' => 'German Abstract',
            ],
            'nonLocalizedField' => 'some value',
        ];
        $supportedLocales = ['en_US', 'fr_CA'];

        $result = $this->service->filterPublicationMetadata($metadata, $supportedLocales);

        $this->assertEquals(['en_US' => 'English Title'], $result['title']);
        $this->assertEquals(['en_US' => 'English Abstract'], $result['abstract']);
        $this->assertEquals('some value', $result['nonLocalizedField']);
    }

    public function testIsLocaleSupportedReturnsCorrectly(): void
    {
        $supportedLocales = ['en_US', 'fr_CA', 'de_DE'];

        $this->assertTrue($this->service->isLocaleSupported('en_US', $supportedLocales));
        $this->assertTrue($this->service->isLocaleSupported('de_DE', $supportedLocales));
        $this->assertFalse($this->service->isLocaleSupported('es_ES', $supportedLocales));
        $this->assertFalse($this->service->isLocaleSupported('en', $supportedLocales));
    }

    public function testGetUnsupportedLocalesFindsCorrectLocales(): void
    {
        $data = [
            'en_US' => 'English',
            'de_DE' => 'German',
            'es_ES' => 'Spanish',
        ];
        $supportedLocales = ['en_US', 'fr_CA'];

        $unsupported = $this->service->getUnsupportedLocales($data, $supportedLocales);

        $this->assertContains('de_DE', $unsupported);
        $this->assertContains('es_ES', $unsupported);
        $this->assertNotContains('en_US', $unsupported);
        $this->assertCount(2, $unsupported);
    }

    public function testValidateMetadataReturnsCompleteReport(): void
    {
        $metadata = [
            'title' => [
                'en_US' => 'English Title',
                'de_DE' => 'German Title',
            ],
            'abstract' => [
                'en_US' => 'English Abstract',
            ],
        ];
        $supportedLocales = ['en_US', 'fr_CA'];

        $report = $this->service->validateMetadata($metadata, $supportedLocales);

        $this->assertFalse($report['valid']);
        $this->assertContains('de_DE', $report['unsupportedLocalesFound']);
        $this->assertFalse($report['fields']['title']['valid']);
        $this->assertTrue($report['fields']['abstract']['valid']);
    }

    public function testValidateMetadataReturnsTrueWhenAllValid(): void
    {
        $metadata = [
            'title' => [
                'en_US' => 'English Title',
            ],
            'abstract' => [
                'en_US' => 'English Abstract',
                'fr_CA' => 'French Abstract',
            ],
        ];
        $supportedLocales = ['en_US', 'fr_CA'];

        $report = $this->service->validateMetadata($metadata, $supportedLocales);

        $this->assertTrue($report['valid']);
        $this->assertEmpty($report['unsupportedLocalesFound']);
    }

    public function testMapToSupportedLocaleFindsDirectMatch(): void
    {
        $supportedLocales = ['en_US', 'de_DE', 'fr_CA'];

        $result = $this->service->mapToSupportedLocale('de_DE', $supportedLocales);

        $this->assertEquals('de_DE', $result);
    }

    public function testMapToSupportedLocaleFindsSameLanguage(): void
    {
        $supportedLocales = ['en_US', 'de_AT', 'fr_CA'];

        $result = $this->service->mapToSupportedLocale('de_DE', $supportedLocales);

        $this->assertEquals('de_AT', $result);
    }

    public function testMapToSupportedLocaleReturnsNullWhenNoMatch(): void
    {
        $supportedLocales = ['en_US', 'fr_CA'];

        $result = $this->service->mapToSupportedLocale('de_DE', $supportedLocales);

        $this->assertNull($result);
    }

    public function testRemapToSupportedLocalesPreservesDataWithMapping(): void
    {
        $data = [
            'en_US' => 'English',
            'de_DE' => 'German',
        ];
        $supportedLocales = ['en_US', 'de_AT', 'fr_CA'];

        $result = $this->service->remapToSupportedLocales($data, $supportedLocales);

        $this->assertEquals('English', $result['en_US']);
        $this->assertEquals('German', $result['de_AT']);
        $this->assertArrayNotHasKey('de_DE', $result);
    }

    public function testRemapToSupportedLocalesPrefersDirectMatches(): void
    {
        $data = [
            'de_AT' => 'Austrian German',
            'de_DE' => 'German German',
        ];
        $supportedLocales = ['de_AT', 'de_DE'];

        $result = $this->service->remapToSupportedLocales($data, $supportedLocales);

        // Both should be preserved with direct matches
        $this->assertEquals('Austrian German', $result['de_AT']);
        $this->assertEquals('German German', $result['de_DE']);
    }

    public function testFilterPublicationMetadataWithCustomFields(): void
    {
        $metadata = [
            'customField' => [
                'en_US' => 'English Custom',
                'de_DE' => 'German Custom',
            ],
            'title' => [
                'en_US' => 'English Title',
            ],
        ];
        $supportedLocales = ['en_US'];
        $customFields = ['customField'];

        $result = $this->service->filterPublicationMetadata($metadata, $supportedLocales, $customFields);

        $this->assertEquals(['en_US' => 'English Custom'], $result['customField']);
        // title is not in customFields so it should be unchanged
        $this->assertEquals(['en_US' => 'English Title'], $result['title']);
    }

    public function testFilterLocalizedDataPreservesValueTypes(): void
    {
        $data = [
            'en_US' => ['keyword1', 'keyword2'],
            'de_DE' => ['schluesselwort1', 'schluesselwort2'],
        ];
        $supportedLocales = ['en_US'];

        $result = $this->service->filterLocalizedData($data, $supportedLocales);

        $this->assertIsArray($result['en_US']);
        $this->assertEquals(['keyword1', 'keyword2'], $result['en_US']);
    }
}
