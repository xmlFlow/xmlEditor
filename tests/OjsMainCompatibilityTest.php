<?php

use PHPUnit\Framework\TestCase;

/**
 * The main branch targets OJS main (3.6). pkp-lib main dropped the
 * PKP_STRICT_MODE constant, the global STATUS_*, ROLE_ID_* and CONTEXT_SITE
 * constants (ASSOC_TYPE_* only exist outside strict mode), changed
 * canEditPublication() to take the publication and the user, and replaced
 * an author's userGroupId with contributorType + contributorRoles.
 * Each of these fails at runtime only, so it is pinned here at source level.
 */
class OjsMainCompatibilityTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';

    /** @return array<string, string> relative path => source */
    private static function pluginSources(): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = substr($file->getPathname(), strlen(self::ROOT) + 1);
            if ($file->getExtension() !== 'php' || preg_match('#^(tests|vendor|lib)/#', $path)) {
                continue;
            }
            $files[$path] = file_get_contents($file->getPathname());
        }
        ksort($files);
        return $files;
    }

    private static function controller(): string
    {
        return file_get_contents(self::ROOT . '/api/v1/xmlEditor/XmlEditorController.php');
    }

    private static function methodBody(string $source, string $name): string
    {
        preg_match('/function ' . $name . '\(.*?(?=\n    (?:public|private|protected) function |\n}\s*$)/s', $source, $m);
        return $m[0] ?? '';
    }

    public function testNoFileUsesThePkpStrictModeConstant(): void
    {
        foreach (self::pluginSources() as $path => $source) {
            $this->assertStringNotContainsString('PKP_STRICT_MODE', $source, "$path: the constant is undefined on OJS main");
        }
    }

    public function testNoFileUsesRemovedGlobalConstants(): void
    {
        $pattern = '/(?<![\w:$\\\\\'">])(STATUS_[A-Z]+|ROLE_ID_[A-Z_]+|CONTEXT_SITE|ASSOC_TYPE_[A-Z_]+)\b(?!\s*=)/';
        foreach (self::pluginSources() as $path => $source) {
            // Ignore comments and the plugin's own class constants (self::/static:: are excluded by the lookbehind).
            $code = preg_replace('#(?<!:)//[^\n]*|/\*.*?\*/#s', '', $source);
            $code = preg_replace('/\bconst\s+[A-Z_]+/', '', $code);
            preg_match_all($pattern, $code, $m);
            $this->assertSame([], array_values(array_unique($m[1])), "$path uses global constants OJS main does not define");
        }
    }

    public function testCanEditPublicationTakesPublicationAndUser(): void
    {
        foreach (self::pluginSources() as $path => $source) {
            $this->assertDoesNotMatchRegularExpression(
                '/canEditPublication\(\s*\$\w+->getId\(\)/',
                $source,
                "$path: canEditPublication(Publication, User) on OJS main"
            );
        }
    }

    public function testNewContributorsGetATypeAndTheAuthorRole(): void
    {
        $body = self::methodBody(self::controller(), 'updateContributors');
        $this->assertNotSame('', $body);
        $this->assertStringNotContainsString("'userGroupId'", $body, 'authors carry no user group on OJS main');
        $this->assertStringContainsString("\$params['contributorType'] = ContributorType::PERSON->getName()", $body);
        $this->assertStringContainsString("\$params['contributorRoles'] = ", $body);
        $this->assertStringContainsString('ContributorRoleIdentifier::AUTHOR->getName()', $body);
    }
}
