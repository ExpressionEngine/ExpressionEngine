<?php

namespace ExpressionEngine\Tests\Service\Addon\Controllers;

use ExpressionEngine\Core\Application;
use ExpressionEngine\Core\Provider;
use ExpressionEngine\Library\String\Str;
use ExpressionEngine\Service\Addon\Controllers\Mcp\AbstractRoute;
use ExpressionEngine\Service\View\ViewFactory;
use PHPUnit\Framework\TestCase;

class McpRouteBodyTest extends TestCase
{
    /**
     * Register an add-on provider and use EE's file-backed view renderer.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $provider = $this->createMock(Provider::class);
        $provider->method('getPath')->willReturn(SYSPATH . 'ee/ExpressionEngine/Tests/support/mcp-route');
        $app = $this->createMock(Application::class);
        $app->method('has')->willReturnMap([['example', true]]);
        $app->method('get')->with('example')->willReturn($provider);
        $provider->method('make')->willReturn($app);

        ee()->setMock('App', $app);
        ee()->setMock('View', new ViewFactory($provider));
        ee()->setMock('Str', new Str());
        ee()->setMock('input', $this->getMockBuilder(\eeSingletonInputMock::class)->addMethods(['cookie'])->getMock());
    }

    /**
     * Release the route's mock services after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ee()->resetMocks();
        parent::tearDown();
    }

    /**
     * Render a legacy nested view with default and explicitly supplied variables.
     *
     * @return void
     */
    public function testLegacyViewNameRendersWithOrWithoutVariables()
    {
        $route = $this->getMockForAbstractClass(AbstractRoute::class);
        $route->setAddonName('example')->setHeading('Settings');

        $this->assertSame($route, $route->setBody('panels/settings'));
        $this->assertSame('Settings|addons/settings/example', $route->getBody());
        $this->assertSame('Settings|addons/settings/example', $route->setBody('panels/settings', [])->getBody());
        $this->assertSame('Editor|addons/settings/example', $route->setBody('panels/settings', ['cp_page_title' => 'Editor'])->getBody());
        $this->assertSame('Settings|addons/settings/example', $route->setView('example:panels/settings')->getBody());
    }

    /**
     * Preserve the view parameter name used by PHP 8 add-ons.
     *
     * @return void
     */
    public function testPublishedViewParameterName()
    {
        $route = $this->getMockForAbstractClass(AbstractRoute::class);
        $route->setAddonName('example')->setHeading('Settings');
        $method = new \ReflectionMethod(AbstractRoute::class, 'setBody');
        $this->assertSame('view', $method->getParameters()[0]->getName());

        if (PHP_VERSION_ID >= 80000) {
            call_user_func_array([$route, 'setBody'], ['view' => 'panels/settings']);
            $this->assertSame('Settings|addons/settings/example', $route->getBody());
        }
    }

    /**
     * Preserve literal bodies and keep automatic view lookup local to the add-on.
     *
     * @return void
     */
    public function testLiteralBodiesArePreserved()
    {
        $route = $this->getMockForAbstractClass(AbstractRoute::class);
        $route->setAddonName('example');
        $bodies = ['Saved', 'Ready to publish', '<p>Saved</p>', 'example:panels/settings', '', '/panels/settings', '../views/panels/settings'];
        foreach ($bodies as $body) {
            $this->assertSame($body, $route->setBody($body)->getBody());
        }

        $route->setAddonName('unregistered');
        $this->assertSame('panels/settings', $route->setBody('panels/settings')->getBody());
    }
}
