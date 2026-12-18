<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../classes/SystemInventory.inc.php';

class SystemInventoryTest extends TestCase
{
    public function testApiVersionIsThree(): void
    {
        $this->assertSame(3, SystemInventory::API_VERSION);
    }

    public function testCapabilitiesListTheContractsRoute(): void
    {
        $this->assertSame(['contracts'], SystemInventory::capabilities());
    }

    public function testMapGalleryStatusDistinguishesAvailableFromIncompatible(): void
    {
        // PKP defines AVAILABLE and INCOMPATIBLE both as 0; only the version tells them apart.
        $this->assertSame('incompatible', SystemInventory::mapGalleryStatus(0, null));
        $this->assertSame('available', SystemInventory::mapGalleryStatus(0, '1.2.0.0'));
        $this->assertSame('upgradable', SystemInventory::mapGalleryStatus(1, '1.2.0.0'));
        $this->assertSame('current', SystemInventory::mapGalleryStatus(2, '1.2.0.0'));
        $this->assertSame('newer', SystemInventory::mapGalleryStatus(3, '1.2.0.0'));
        $this->assertSame('unknown', SystemInventory::mapGalleryStatus(99, '1.2.0.0'));
    }

    public function testParseGitHeadReadsSymbolicRef(): void
    {
        $this->assertSame('stable-3_3_0', SystemInventory::parseGitHead("ref: refs/heads/stable-3_3_0\n"));
    }

    public function testParseGitHeadShortensDetachedSha(): void
    {
        $this->assertSame('69ac542a1b2c', SystemInventory::parseGitHead("69ac542a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e\n"));
    }

    public function testParseGitHeadReturnsNullForEmpty(): void
    {
        $this->assertNull(SystemInventory::parseGitHead(null));
        $this->assertNull(SystemInventory::parseGitHead(''));
    }

    public function testCategoryFromProductType(): void
    {
        $this->assertSame('generic', SystemInventory::categoryFromProductType('plugins.generic'));
        $this->assertSame('oaiMetadataFormats', SystemInventory::categoryFromProductType('plugins.oaiMetadataFormats'));
        $this->assertNull(SystemInventory::categoryFromProductType('core'));
    }

    public function testVersionRowToArrayShapesARow(): void
    {
        $base = sys_get_temp_dir() . '/xmleditor-si-' . uniqid();
        mkdir($base . '/plugins/generic/staticPages', 0777, true);
        mkdir($base . '/plugins/generic/staticPages/.git', 0777, true);
        file_put_contents($base . '/plugins/generic/staticPages/.git/HEAD', "ref: refs/heads/stable-3_3_0\n");

        $row = [
            'product_type' => 'plugins.generic',
            'product' => 'staticPages',
            'product_class_name' => 'StaticPagesPlugin',
            'major' => 1, 'minor' => 2, 'revision' => 3, 'build' => 4,
            'date_installed' => '2026-01-02 03:04:05',
            'lazy_load' => 1, 'sitewide' => 0,
        ];
        $out = SystemInventory::versionRowToArray($row, $base);

        $this->assertSame('generic', $out['category']);
        $this->assertSame('staticPages', $out['product']);
        $this->assertSame('StaticPagesPlugin', $out['className']);
        $this->assertSame('1.2.3.4', $out['version']);
        $this->assertSame('2026-01-02 03:04:05', $out['dateInstalled']);
        $this->assertTrue($out['lazyLoad']);
        $this->assertFalse($out['sitewide']);
        $this->assertTrue($out['directoryPresent']);
        $this->assertSame('stable-3_3_0', $out['gitBranch']);
    }

    public function testVersionRowToArrayFlagsMissingDirectory(): void
    {
        $row = [
            'product_type' => 'plugins.generic', 'product' => 'ghost',
            'product_class_name' => 'GhostPlugin',
            'major' => 1, 'minor' => 0, 'revision' => 0, 'build' => 0,
            'date_installed' => null, 'lazy_load' => 0, 'sitewide' => 1,
        ];
        $out = SystemInventory::versionRowToArray($row, sys_get_temp_dir() . '/nope-' . uniqid());
        $this->assertFalse($out['directoryPresent']);
        $this->assertNull($out['gitBranch']);
        $this->assertNull($out['dateInstalled']);
    }
}
