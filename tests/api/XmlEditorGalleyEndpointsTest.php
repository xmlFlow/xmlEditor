<?php

namespace APP\plugins\generic\xmlEditor\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * The galley write endpoints the pubReady editor calls (galleys, htmlGalley,
 * dependentFile, galleyFile) shipped as 501 stubs on 3.5. These pin that they
 * are implemented and carry the access checks the stubs never needed.
 */
class XmlEditorGalleyEndpointsTest extends TestCase
{
    private const GALLEY_METHODS = [
        'createMultipleGalleys',
        'createHtmlGalley',
        'uploadDependentFile',
        'updateGalleyFile',
    ];

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php');
    }

    private function methodBody(string $name): string
    {
        $this->assertMatchesRegularExpression(
            '/function ' . $name . '\(/',
            $this->source,
            "$name should be defined"
        );
        preg_match('/function ' . $name . '\(.*?(?=\n    (?:public|private|protected) function |\n}\s*$)/s', $this->source, $m);
        return $m[0];
    }

    public function testGalleyEndpointsAreImplemented(): void
    {
        foreach (self::GALLEY_METHODS as $method) {
            $body = $this->methodBody($method);
            $this->assertStringNotContainsString('Not implemented', $body, "$method is still a stub");
            $this->assertStringNotContainsString('501', $body, "$method is still a stub");
        }
    }

    public function testGalleyEndpointsOnlyTouchSubmissionsOfTheRequestContext(): void
    {
        foreach (self::GALLEY_METHODS as $method) {
            $this->assertStringContainsString(
                'findSubmissionInContext(',
                $this->methodBody($method),
                "$method must reject submissions of other journals"
            );
        }
        $this->assertMatchesRegularExpression(
            "/getData\('contextId'\)\s*!==?\s*\(int\)\s*\\\$context->getId\(\)/",
            $this->methodBody('findSubmissionInContext')
        );
    }

    public function testGalleyWriteRoutesAreRestrictedToEditorialRoles(): void
    {
        $this->assertSame(
            1,
            preg_match('/\/\/ Galley writes.*?->group\(function \(\) \{(.*?)\}\);/s', $this->source, $m),
            'galley write routes should sit in their own role-narrowed group'
        );
        [$group, $routes] = [$m[0], $m[1]];

        foreach (["'galleys/{submissionId}'", "'htmlGalley/{submissionId}'", "'dependentFile/{submissionId}'", "'galleyFile/{submissionId}/{submissionFileId}'"] as $route) {
            $this->assertStringContainsString($route, $routes);
            $this->assertSame(1, substr_count($this->source, $route), "$route must be registered once, inside the group");
        }
        $this->assertStringNotContainsString('ROLE_ID_AUTHOR', $group);
    }

    public function testDependentImagesAreSniffedAndAllowListed(): void
    {
        $body = $this->methodBody('decodeImage');
        $this->assertStringContainsString('finfo', $body, 'image type must come from the bytes, not the client');
        $this->assertStringContainsString('ALLOWED_IMAGE_TYPES', $body);
        $this->assertStringNotContainsString("'image/svg+xml'", $this->source, 'SVG can carry script; it is not an allowed dependent image');
    }

    public function testPdfGalleyContentMustBeAPdf(): void
    {
        $this->assertStringContainsString("'%PDF-'", $this->methodBody('createMultipleGalleys'));
    }

    public function testGalleyFilesHonourCreateProductionFiles(): void
    {
        $body = $this->methodBody('createMultipleGalleys');
        $this->assertStringContainsString('SUBMISSION_FILE_PRODUCTION_READY', $body);
        $this->assertStringContainsString('SUBMISSION_FILE_PROOF', $body);
    }
}
