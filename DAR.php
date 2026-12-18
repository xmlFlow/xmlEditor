<?php

/**
 * DAR.php — builds the Document Archive JSON served by `GET document/{id}`.
 * No OJS bootstrap needed; unit-tested with plain PHPUnit. Reading the file
 * and resolving media URLs stays in the API controller.
 *
 * The manuscript is returned unchanged: the Texture-era builder rewrote it and
 * dropped the front matter, which pubReady now edits.
 */

namespace APP\plugins\generic\xmlEditor;

use DOMDocument;
use InvalidArgumentException;

class DAR
{
    public const MANIFEST_FILE = 'manifest.xml';
    public const MANUSCRIPT_FILE = 'manuscript.xml';

    private const XLINK_NS = 'http://www.w3.org/1999/xlink';

    private const MIME_TYPES = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
        'tif' => 'image/tiff',
        'tiff' => 'image/tiff',
        'webp' => 'image/webp',
    ];

    /**
     * @param array<string, string> $mediaUrls dependent file name => URL
     */
    public static function build(string $manuscriptXml, array $mediaUrls = []): array
    {
        $manifest = self::createManifest(self::findFigureAssets($manuscriptXml));

        $resources = [];
        foreach ($mediaUrls as $name => $url) {
            $resources[(string) $name] = ['encoding' => 'url', 'data' => $url];
        }

        // Archive files last, so a dependent file named like one cannot replace it.
        $resources[self::MANIFEST_FILE] = self::textResource($manifest);
        $resources[self::MANUSCRIPT_FILE] = self::textResource($manuscriptXml);

        return ['version' => 1, 'resources' => $resources];
    }

    /**
     * @return list<array{id: string, type: string, path: string}>
     */
    private static function findFigureAssets(string $manuscriptXml): array
    {
        $dom = new DOMDocument();
        // No LIBXML_NOENT/LIBXML_DTDLOAD: entities stay unexpanded, so no XXE.
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($manuscriptXml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            throw new InvalidArgumentException('Manuscript is not well-formed XML');
        }

        $assets = [];
        $position = 0;
        foreach ($dom->getElementsByTagName('fig') as $figure) {
            $position++;
            $graphic = $figure->getElementsByTagName('graphic')->item(0);
            if ($graphic === null) {
                continue;
            }

            $path = $graphic->getAttributeNS(self::XLINK_NS, 'href');
            $assets[] = [
                'id' => $figure->getAttribute('id') ?: "ojs-fig-{$position}",
                'type' => self::MIME_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream',
                'path' => $path,
            ];
        }

        return $assets;
    }

    private static function createManifest(array $assets): string
    {
        $dar = simplexml_load_string('<dar><documents><document id="manuscript" type="article" path="manuscript.xml"/></documents><assets/></dar>');
        foreach ($assets as $asset) {
            $node = $dar->assets->addChild('asset');
            foreach ($asset as $attribute => $value) {
                $node->addAttribute($attribute, $value);
            }
        }

        return $dar->asXML();
    }

    private static function textResource(string $data): array
    {
        return [
            'encoding' => 'utf8',
            'data' => $data,
            'size' => strlen($data),
            'createdAt' => 0,
            'updatedAt' => 0,
        ];
    }
}
