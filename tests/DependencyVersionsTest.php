<?php

namespace APP\plugins\generic\xmlEditor\tests;

use PHPUnit\Framework\TestCase;

/**
 * Lockfiles must not pin versions with known advisories (GitHub Dependabot
 * alerts #1-#6): symfony/yaml < 5.4.54 and symfony/config < 5.4.56.
 */
class DependencyVersionsTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';

    private const MINIMUM = [
        'symfony/yaml' => '5.4.54',
        'symfony/config' => '5.4.56',
    ];

    // No data provider: CI spans PHPUnit 9 to 12, which disagree on them.
    public function testRootLockHasNoUnpatchedPackages(): void
    {
        $this->assertLockIsPatched('/composer.lock');
    }

    public function testJatsConverterLockHasNoUnpatchedPackages(): void
    {
        $this->assertLockIsPatched('/lib/jatsConverter/composer.lock');
    }

    private function assertLockIsPatched(string $lockFile): void
    {
        $path = self::ROOT . $lockFile;
        if (!file_exists($path)) {
            $this->addToAssertionCount(1);
            return;
        }

        $lock = json_decode(file_get_contents($path), true);
        $packages = array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []);
        foreach ($packages as $package) {
            $minimum = self::MINIMUM[$package['name']] ?? null;
            if ($minimum === null) {
                continue;
            }
            $version = ltrim($package['version'], 'v');
            $this->assertTrue(
                version_compare($version, $minimum, '>='),
                "{$package['name']} $version in $lockFile is below the patched $minimum"
            );
        }
        $this->addToAssertionCount(1);
    }

    public function testObfuscatorIsNotADependency(): void
    {
        $composerJson = self::ROOT . '/composer.json';
        $this->assertFalse(
            file_exists($composerJson) && strpos(file_get_contents($composerJson), 'naneau/php-obfuscator') !== false,
            'naneau/php-obfuscator pins the unpatched Symfony 2.8 stack'
        );
    }
}
