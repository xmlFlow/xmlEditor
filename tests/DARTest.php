<?php

use APP\plugins\generic\xmlEditor\DAR;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../DAR.php';

class DARTest extends TestCase
{
    private const JATS = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<article xmlns:xlink="http://www.w3.org/1999/xlink"><front><article-meta><title-group>'
        . '<article-title>Kept</article-title></title-group></article-meta></front><body>'
        . '<fig id="f1"><graphic xlink:href="figure1.png"/></fig>'
        . '<fig><graphic xlink:href="figure2.jpg"/></fig>'
        . '<fig id="f3"><caption><p>no graphic</p></caption></fig>'
        . '</body></article>';

    public function testManuscriptIsReturnedUnchanged(): void
    {
        $archive = DAR::build(self::JATS);

        // pubReady reads resources['manuscript.xml'].data; front matter must survive the round trip.
        $this->assertSame(self::JATS, $archive['resources'][DAR::MANUSCRIPT_FILE]['data']);
        $this->assertSame('manuscript.xml', DAR::MANUSCRIPT_FILE);
        $this->assertSame(1, $archive['version']);
    }

    public function testManifestListsFiguresWithGraphics(): void
    {
        $manifest = DAR::build(self::JATS)['resources'][DAR::MANIFEST_FILE]['data'];
        $dar = simplexml_load_string($manifest);

        $this->assertSame('manuscript.xml', (string) $dar->documents->document['path']);
        $this->assertCount(2, $dar->assets->asset);
        $this->assertSame('f1', (string) $dar->assets->asset[0]['id']);
        $this->assertSame('figure1.png', (string) $dar->assets->asset[0]['path']);
        $this->assertSame('image/png', (string) $dar->assets->asset[0]['type']);
        $this->assertSame('ojs-fig-2', (string) $dar->assets->asset[1]['id']);
        $this->assertSame('image/jpeg', (string) $dar->assets->asset[1]['type']);
    }

    public function testMediaUrlsBecomeUrlResources(): void
    {
        $archive = DAR::build(self::JATS, ['figure1.png' => 'https://ojs.test/media/1']);

        $this->assertSame(
            ['encoding' => 'url', 'data' => 'https://ojs.test/media/1'],
            $archive['resources']['figure1.png']
        );
    }

    public function testMediaUrlCannotOverwriteManuscript(): void
    {
        $archive = DAR::build(self::JATS, [DAR::MANUSCRIPT_FILE => 'https://evil.test/x']);

        $this->assertSame(self::JATS, $archive['resources'][DAR::MANUSCRIPT_FILE]['data']);
    }

    public function testInvalidXmlIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DAR::build('<article><body>');
    }

    public function testExternalEntitiesAreNotExpanded(): void
    {
        $xxe = '<?xml version="1.0"?><!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]>'
            . '<article><body><fig><graphic xmlns:xlink="http://www.w3.org/1999/xlink" xlink:href="a.png"/></fig><p>&x;</p></body></article>';

        $archive = DAR::build($xxe);

        $this->assertStringNotContainsString('root:', json_encode($archive));
    }
}
