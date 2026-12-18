<?php

use PHPUnit\Framework\TestCase;

class SystemEndpointsTest extends TestCase
{
    private string $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handler = file_get_contents(dirname(__FILE__) . '/../../api/v1/xmlEditor/XmlEditorAPIHandler.inc.php');
    }

    public function testSystemRoutesAreRegisteredAsGet(): void
    {
        foreach (['/system/info', '/system/plugins', '/system/plugins/gallery'] as $route) {
            $this->assertStringContainsString("'pattern' => \$this->getEndpointPattern() . '{$route}'", $this->handler, "{$route} must be registered");
        }
        $this->assertStringContainsString("'handler' => [\$this, 'getSystemInfo']", $this->handler);
        $this->assertStringContainsString("'handler' => [\$this, 'listInstalledPlugins']", $this->handler);
        $this->assertStringContainsString("'handler' => [\$this, 'listGalleryVerdicts']", $this->handler);
    }

    public function testSystemRoutesRequireManagerOrSiteAdmin(): void
    {
        // Each system route must carry exactly this role list — authors and assistants must not read plugin state.
        $count = substr_count($this->handler, "'roles' => [ROLE_ID_MANAGER, ROLE_ID_SITE_ADMIN]");
        $this->assertGreaterThanOrEqual(3, $count, 'three system routes gated to manager + site admin');
    }

    public function testSystemMethodsExist(): void
    {
        foreach (['getSystemInfo', 'listInstalledPlugins', 'listGalleryVerdicts'] as $method) {
            $this->assertStringContainsString("public function {$method}(\$slimRequest, \$response, \$args)", $this->handler);
        }
    }

    public function testSystemInfoReportsCapabilities(): void
    {
        $this->assertStringContainsString("'capabilities' => SystemInventory::capabilities()", $this->handler);
    }

    public function testVersionXmlIsBumped(): void
    {
        $xml = file_get_contents(dirname(__FILE__) . '/../../version.xml');
        $this->assertStringContainsString('<release>1.6.0.0</release>', $xml);
    }
}
