<?php

/**
 * classes/SystemInventory.inc.php
 *
 * Pure helpers behind the read-only `system/*` API routes. No OJS bootstrap
 * needed: everything that touches the DB or the request stays in the handler so
 * this file can be unit-tested with plain PHPUnit.
 */

class SystemInventory
{
    /**
     * Bumped whenever the plugin API contract changes. pubReady checks it.
     * 3: POST submissions/{submissionId}/contracts.
     */
    public const API_VERSION = 3;

    /**
     * Optional write routes this plugin version offers, by name.
     * `contracts` = POST submissions/{submissionId}/contracts.
     *
     * @return string[]
     */
    public static function capabilities()
    {
        return ['contracts'];
    }

    /**
     * Map GalleryPlugin::getCurrentStatus() to a text state. PKP defines
     * PLUGIN_GALLERY_STATE_AVAILABLE and PLUGIN_GALLERY_STATE_INCOMPATIBLE as the
     * same integer (0); a null version is the only way to tell them apart.
     */
    public static function mapGalleryStatus(int $status, ?string $galleryVersion): string
    {
        switch ($status) {
            case 0:
                return $galleryVersion === null || $galleryVersion === '' ? 'incompatible' : 'available';
            case 1:
                return 'upgradable';
            case 2:
                return 'current';
            case 3:
                return 'newer';
            default:
                return 'unknown';
        }
    }

    /** "ref: refs/heads/x" -> "x"; a detached SHA -> its first 12 characters. */
    public static function parseGitHead(?string $headContents): ?string
    {
        if ($headContents === null) {
            return null;
        }
        $head = trim($headContents);
        if ($head === '') {
            return null;
        }
        if (strpos($head, 'ref:') === 0) {
            $ref = trim(substr($head, 4));
            $prefix = 'refs/heads/';
            return strpos($ref, $prefix) === 0 ? substr($ref, strlen($prefix)) : $ref;
        }
        return substr($head, 0, 12);
    }

    public static function readGitBranch(string $pluginDir): ?string
    {
        $headFile = $pluginDir . '/.git/HEAD';
        if (!is_file($headFile)) {
            return null;
        }
        return self::parseGitHead(@file_get_contents($headFile));
    }

    public static function categoryFromProductType(string $productType): ?string
    {
        $prefix = 'plugins.';
        if (strpos($productType, $prefix) !== 0) {
            return null;
        }
        return substr($productType, strlen($prefix));
    }

    /**
     * Shape one `versions` table row (assoc array) into the API representation.
     * `enabled` is filled in by the handler from `plugin_settings`.
     */
    public static function versionRowToArray(array $row, string $baseDir): array
    {
        $category = self::categoryFromProductType((string) $row['product_type']);
        $product = (string) $row['product'];
        $dir = rtrim($baseDir, '/') . '/plugins/' . $category . '/' . $product;
        $present = $category !== null && is_dir($dir);

        return [
            'category' => $category,
            'product' => $product,
            'className' => isset($row['product_class_name']) && $row['product_class_name'] !== '' ? (string) $row['product_class_name'] : null,
            'version' => sprintf('%d.%d.%d.%d', (int) $row['major'], (int) $row['minor'], (int) $row['revision'], (int) $row['build']),
            'dateInstalled' => isset($row['date_installed']) && $row['date_installed'] !== null ? (string) $row['date_installed'] : null,
            'lazyLoad' => (int) $row['lazy_load'] === 1,
            'sitewide' => (int) $row['sitewide'] === 1,
            'directoryPresent' => $present,
            'gitBranch' => $present ? self::readGitBranch($dir) : null,
        ];
    }

    /** OJS 3.3 installs plugins through the system `tar` via exec(); report whether that can work. */
    public static function isExecAvailable(): bool
    {
        if (!function_exists('exec')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        return !in_array('exec', $disabled, true);
    }
}
