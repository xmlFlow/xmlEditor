<?php

namespace APP\plugins\generic\xmlEditor\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * The editor pushes JATS contributors to POST contributors/{sid}/{pid}. The
 * 3.4 handler had it; the 3.5 controller did not, so every metadata push
 * reported "All authors" as failed. The port follows 3.5 core's own
 * contributor endpoints: affiliations are entities, ORCID iDs are never
 * written unverified, and only users who may edit the publication get in.
 */
class XmlEditorContributorsEndpointTest extends TestCase
{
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

    public function testRouteSitsWithTheEditorialWrites(): void
    {
        preg_match('/authors are admitted by\s+\/\/ the controller-wide authorizer.*?->group\(function \(\) \{(.*?)\}\);/s', $this->source, $m);
        $this->assertNotEmpty($m, 'editorial write group should exist');
        $this->assertStringContainsString("Route::post('contributors/{submissionId}/{publicationId}'", $m[1]);
        $this->assertSame(1, substr_count($this->source, "Route::post('contributors/{submissionId}/{publicationId}'"));
    }

    public function testOnlyDraftPublicationsOfTheContextAreTouched(): void
    {
        $body = $this->methodBody('updateContributors');
        $this->assertStringContainsString('findSubmissionInContext(', $body);
        $this->assertMatchesRegularExpression("/resolveDraftPublication\(\\\$submission, \\\$illuminateRequest->route\('publicationId'\)\)/", $body);
        $this->assertStringContainsString('->canEditPublication(', $body, 'core requires an assignment that may edit the publication');
    }

    public function testAffiliationsAreEntitiesAndOrcidIsNeverWritten(): void
    {
        $body = $this->methodBody('updateContributors');
        $this->assertStringContainsString('Repo::affiliation()->newDataObject(', $body);
        $this->assertStringContainsString('->setAffiliations(', $body);
        $this->assertStringNotContainsString('setAffiliation(', $body);
        $this->assertStringNotContainsString("'orcid'", $body, 'an ORCID iD is only set through verification');
    }

    public function testExistingAffiliationsSurviveAPushWithoutAny(): void
    {
        // Affiliations entered in OJS may carry a ROR; JATS without <aff> must
        // not wipe them.
        $this->assertMatchesRegularExpression(
            '/if \(\$affiliations\) \{\s*\$existing->setAffiliations\(\$affiliations\);/',
            $this->methodBody('updateContributors')
        );
    }

    public function testAuthorsAreValidatedByCoreAndGetTheAuthorContributorRole(): void
    {
        // OJS main replaced an author's user group with a contributor type and roles.
        $body = $this->methodBody('updateContributors');
        $this->assertStringContainsString('Repo::author()->validate(', $body);
        $this->assertStringContainsString('ContributorRole::query()', $body);
        $this->assertStringContainsString('->withIdentifier(ContributorRoleIdentifier::AUTHOR->getName())', $body);
        $this->assertStringNotContainsString('getByRoleIds(', $body);
    }
}
