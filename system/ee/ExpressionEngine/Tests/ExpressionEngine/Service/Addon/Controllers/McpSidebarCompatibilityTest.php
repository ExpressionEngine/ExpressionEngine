<?php

namespace ExpressionEngine\Tests\Service\Addon\Controllers;

use ExpressionEngine\Service\Addon\Controllers\Mcp\AbstractRoute;
use ExpressionEngine\Service\Sidebar\Navigation\NavigationListItem;
use ExpressionEngine\Service\Sidebar\Sidebar;
use ExpressionEngine\Service\View\View;
use ExpressionEngine\Service\View\ViewFactory;
use PHPUnit\Framework\TestCase;

class McpSidebarCompatibilityTest extends TestCase
{
    /**
     * Release the control-panel sidebar fixture.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ee()->resetMocks();
        parent::tearDown();
    }

    /**
     * Initialize a scoped legacy sidebar at construction and preserve it during dispatch.
     *
     * @return void
     */
    public function testExistingLegacySidebarSurvivesDispatch()
    {
        ee()->setMock('CP/Sidebar', new Sidebar($this->createStub(ViewFactory::class)));
        $route = new LegacySidebarFixtureRoute();
        $header = $route->getSidebarItems()[0];
        $items = $header->getList()->getItems();
        $this->assertSame(['Overview', 'Archive'], array_map(function ($item) {
            return $item->getText();
        }, $items));
        $this->assertSame('addons/settings/example/overview', $items[0]->getUrl());
        $this->assertSame($items[0], $route->getCurrentSidebarItem());
        $this->assertSame('active', $items[0]->getClass());
        $this->assertSame('', $items[1]->getClass());
        $this->assertSame($route, $route->processSidebar());
        $this->assertSame([$header], $route->getSidebarItems());
    }

    /**
     * Use the dispatcher's add-on name for a route without a predefined base URL.
     *
     * @return void
     */
    public function testLegacySidebarWaitsForTheDispatcherToSupplyTheAddonName()
    {
        ee()->setMock('CP/Sidebar', new Sidebar($this->createStub(ViewFactory::class)));
        $route = new class extends LegacySidebarFixtureRoute {
            protected $base_url = '';
        };
        $this->assertNull($route->getSidebar());
        $route->setAddonName('dispatched')->processSidebar();
        $this->assertSame('addons/settings/dispatched/overview', $route->getCurrentSidebarItem()->getUrl());
    }

    /**
     * Return empty sidebar selections for add-on routes without a sidebar class.
     *
     * @return void
     */
    public function testRouteWithoutOptionalSidebar()
    {
        $route = $this->getMockForAbstractClass(AbstractRoute::class);
        $route->setRouteNamespace(__NAMESPACE__ . '\\WithoutSidebar')->processSidebar();
        $this->assertNull($route->getCurrentSidebarItem());
        $this->assertNull($route->getSidebar());
        $this->assertSame([], $route->getSidebarItems());
    }

    /**
     * Process a modern sidebar and inspect legacy route metadata without adding headers twice.
     *
     * @return void
     */
    public function testModernSidebarStillSelectsTheActiveItem()
    {
        ee()->setMock('CP/Sidebar', new Sidebar($this->createStub(ViewFactory::class)));
        $route = $this->getMockBuilder(AbstractRoute::class)->onlyMethods(['process', 'url'])->getMock();
        $route->method('url')->willReturn('dashboard');
        $route->setRouteNamespace(__NAMESPACE__ . '\\SidebarCompatibilityFixture')->processSidebar();

        $this->assertCount(1, $route->getSidebar()->getItems());
        $item = $route->getSidebarItems()['dashboard'];
        $this->assertSame($item, $route->getCurrentSidebarItem());
        $this->assertSame('active', $item->getClass());
    }

    /**
     * Keep one-argument overrides loadable and retain optional positional link attributes.
     *
     * @return void
     */
    public function testPublishedNavigationSignatureAndAddLinkAttributes()
    {
        $method = new \ReflectionMethod(NavigationListItem::class, 'withAddLink');
        $this->assertCount(1, $method->getParameters());
        $item = new NavigationListItem('Entries');
        $view = $this->createMock(View::class);
        $view->expects($this->once())->method('render')->with($this->callback(function ($vars) {
            return $vars['addlink'] === 'publish' && $vars['addlinkAttibutes'] === 'new-link';
        }));
        $factory = $this->createStub(ViewFactory::class);
        $factory->method('make')->willReturn($view);
        $item->withAddLink('publish', 'new-link')->render($factory);
    }
}

class LegacySidebarFixtureRoute extends AbstractRoute
{
    protected $route_path = 'archive';
    protected $base_url = 'addons/settings/example';
    protected $active_sidebar = 'overview';
    protected $sidebar_data = [
        'Entries' => ['path' => '', 'list' => ['Overview' => 'overview', 'Archive' => 'archive']]
    ];

    /**
     * Return the configured route to the add-on dispatcher.
     *
     * @param mixed $id Optional route identifier.
     * @return $this
     */
    public function process($id = false)
    {
        return $this;
    }

    /**
     * Supply local test URLs for the legacy sidebar links.
     *
     * @param string $path Route path.
     * @param bool $with_base Whether to prefix the add-on URL.
     * @param array $query Optional query parameters.
     * @return string
     */
    protected function url($path, $with_base = true, $query = [])
    {
        return $this->getBaseUrl() . '/' . $path;
    }
}

namespace ExpressionEngine\Tests\Service\Addon\Controllers\SidebarCompatibilityFixture\ControlPanel;

use ExpressionEngine\Service\Addon\Controllers\Mcp\AbstractSidebar;
use ExpressionEngine\Tests\Service\Addon\Controllers\LegacySidebarFixtureRoute;

class Sidebar extends AbstractSidebar
{
    protected $automatic = false;

    /**
     * Read a legacy route declaration and register the current route item.
     *
     * @return void
     */
    public function process()
    {
        $label = $this->getProperty(LegacySidebarFixtureRoute::class, 'route_path');
        $this->routes['dashboard'] = $this->sidebar->addItem($label, 'dashboard');
    }
}
