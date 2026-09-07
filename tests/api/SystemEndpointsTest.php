<?php

use PHPUnit\Framework\TestCase;

class SystemEndpointsTest extends TestCase
{
    private string $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->controller = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorController.php');
    }

    public function testSystemRoutesAreRegistered(): void
    {
        $this->assertStringContainsString("Route::get('system/info', \$this->getSystemInfo(...))", $this->controller);
        $this->assertStringContainsString("Route::get('system/plugins', \$this->listInstalledPlugins(...))", $this->controller);
        $this->assertStringContainsString("Route::get('system/plugins/gallery', \$this->listGalleryVerdicts(...))", $this->controller);
    }

    public function testSystemRoutesAreNarrowedToManagerAndSiteAdmin(): void
    {
        // The controller-wide authorizer includes authors; the system group must re-narrow.
        $this->assertMatchesRegularExpression(
            '/Route::middleware\(\[\s*self::roleAuthorizer\(\[\s*Role::ROLE_ID_MANAGER,\s*Role::ROLE_ID_SITE_ADMIN,?\s*\]\),?\s*\]\)->group/s',
            $this->controller
        );
    }

    public function testSiteAdminCanEnterTheController(): void
    {
        $this->assertStringContainsString('Role::ROLE_ID_SITE_ADMIN', substr($this->controller, 0, strpos($this->controller, 'getGroupRoutes')));
    }

    public function testVersionXmlIsBumped(): void
    {
        $this->assertStringContainsString('<release>1.1.0.0</release>', file_get_contents(dirname(__FILE__) . '/../../version.xml'));
    }
}
