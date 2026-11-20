<?php

namespace APP\plugins\generic\xmlEditor\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * Issue galleys on 3.5 went through the legacy page handler, which dies on
 * the unregistered IssueDAO/UserDAO and carries the API key in the URL. These
 * pin the API-controller replacement: header-authenticated, scoped to the
 * request's journal, limited to the roles core OJS lets manage issue galleys.
 */
class XmlEditorIssueGalleyEndpointsTest extends TestCase
{
    private const ISSUE_GALLEY_METHODS = [
        'listIssueGalleys',
        'createIssueGalley',
        'getIssueGalley',
        'deleteIssueGalley',
    ];

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php');
    }

    private function methodBody(string $name): string
    {
        $this->assertMatchesRegularExpression('/function ' . $name . '\(/', $this->source, "$name should be defined");
        preg_match('/function ' . $name . '\(.*?(?=\n    (?:public|private|protected) function |\n}\s*$)/s', $this->source, $m);
        return $m[0];
    }

    public function testIssueGalleyRoutesAreRestrictedToIssueManagers(): void
    {
        $this->assertSame(
            1,
            preg_match('/\/\/ Issue galleys.*?->group\(function \(\) \{(.*?)\}\);/s', $this->source, $m),
            'issue galley routes should sit in their own role-narrowed group'
        );
        [$group, $routes] = [$m[0], $m[1]];

        foreach ([
            "Route::get('issues/{issueId}/galleys'",
            "Route::post('issues/{issueId}/galleys'",
            "Route::get('issues/{issueId}/galleys/{galleyId}'",
            "Route::delete('issues/{issueId}/galleys/{galleyId}'",
        ] as $route) {
            $this->assertStringContainsString($route, $routes);
            $this->assertSame(1, substr_count($this->source, $route), "$route must be registered once, inside the group");
        }
        // IssueGalleyGridHandler: ROLE_ID_MANAGER and ROLE_ID_SITE_ADMIN only.
        $this->assertStringContainsString('ROLE_ID_MANAGER', $group);
        $this->assertStringContainsString('ROLE_ID_SITE_ADMIN', $group);
        foreach (['ROLE_ID_SUB_EDITOR', 'ROLE_ID_ASSISTANT', 'ROLE_ID_AUTHOR'] as $role) {
            $this->assertStringNotContainsString($role, $group);
        }
    }

    public function testIssueGalleyEndpointsOnlyTouchIssuesOfTheRequestContext(): void
    {
        foreach (self::ISSUE_GALLEY_METHODS as $method) {
            $this->assertStringContainsString('findIssueInContext(', $this->methodBody($method), "$method must reject issues of other journals");
        }
        $this->assertMatchesRegularExpression(
            '/Repo::issue\(\)->get\(\s*\(int\) \$illuminateRequest->route\(\'issueId\'\),\s*\(int\) \$context->getId\(\)\s*\)/',
            $this->methodBody('findIssueInContext')
        );
        foreach (['getIssueGalley', 'deleteIssueGalley'] as $method) {
            $this->assertMatchesRegularExpression(
                "/->getById\(\s*\(int\) \\\$illuminateRequest->route\('galleyId'\),\s*\\\$issue->getId\(\)\s*\)/",
                $this->methodBody($method),
                "$method must only find galleys of that issue"
            );
        }
    }

    public function testIssueMetadataUpdateIsNarrowAndValidatedByCore(): void
    {
        preg_match('/\/\/ Issue galleys.*?->group\(function \(\) \{(.*?)\}\);/s', $this->source, $m);
        $this->assertStringContainsString("Route::put('issues/{issueId}'", $m[1], 'issue metadata writes need the issue-manager roles');
        $this->assertSame(1, substr_count($this->source, "Route::put('issues/{issueId}'"));

        $update = $this->methodBody('updateIssueMetadata');
        $this->assertStringContainsString('findIssueInContext(', $update);
        // 3.5 core has no PUT issues/{id}; only what the editor's Issue tab owns.
        $this->assertMatchesRegularExpression("/array_intersect_key\(.*\['volume' => true, 'number' => true, 'title' => true\]/s", $update);
        $this->assertStringContainsString('Repo::issue()->validate(', $update);
        $this->assertStringContainsString('Repo::issue()->edit(', $update);
    }

    public function testIssueMetadataUpdateKeepsTheIssueFormRules(): void
    {
        $update = $this->methodBody('updateIssueMetadata');
        // The schema only says "integer"; IssueForm also refuses negatives.
        $this->assertStringContainsString("'/^[0-9]+$/'", $update);
        // ConvertEmptyStringsToNull turns a cleared title into null, which the
        // schema rejects as "not a valid string"; clearing must still work.
        $this->assertMatchesRegularExpression("/\\\$params\['title'\]\s*=\s*array_map\(/", $update);
    }

    public function testDeleteLeavesTheFileToCore(): void
    {
        // 3.5 IssueGalleyDAO::deleteById removes the file itself, and finds
        // the galley through issue_files: deleting the file first orphans it.
        $delete = $this->methodBody('deleteIssueGalley');
        $this->assertStringContainsString('->deleteObject($galley)', $delete);
        $this->assertStringNotContainsString('IssueFileManager', $delete);
    }

    public function testNoUnregistered35DaosAreUsed(): void
    {
        foreach (['IssueDAO', 'UserDAO', 'ArticleGalleyDAO'] as $dao) {
            $this->assertStringNotContainsString("getDAO('$dao')", $this->source, "$dao is not registered on OJS 3.5");
        }
    }

    public function testUploadedContentIsSniffedAndAllowListed(): void
    {
        $create = $this->methodBody('createIssueGalley');
        $this->assertStringContainsString('finfo', $create, 'the content type must come from the bytes, not the client');
        $this->assertStringContainsString('self::ISSUE_GALLEY_TYPES[', $create);

        preg_match('/ISSUE_GALLEY_TYPES = \[(.*?)\];/s', $this->source, $m);
        $this->assertNotEmpty($m, 'ISSUE_GALLEY_TYPES should be declared');
        foreach (["'application/pdf'", "'text/xml'", "'text/html'"] as $type) {
            $this->assertStringContainsString($type, $m[1]);
        }
        $this->assertStringNotContainsString('svg', $m[1]);

        // The stored name is the file id plus the allow-listed extension; the
        // client's filename is only ever a display name.
        $this->assertMatchesRegularExpression('/\$issueFileId \. \'\.\' \. \$extension/', $create);
        $this->assertStringContainsString("basename(", $create);
    }

    public function testLocaleIsOneTheJournalSupports(): void
    {
        $this->assertStringContainsString('getSupportedFormLocales()', $this->methodBody('createIssueGalley'));
    }
}
