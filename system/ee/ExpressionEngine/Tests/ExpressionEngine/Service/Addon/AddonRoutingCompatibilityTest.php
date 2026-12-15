<?php

namespace ExpressionEngine\Tests\Service\Addon;

use ExpressionEngine\Service\Addon\Exceptions\ControllerException;
use ExpressionEngine\Service\Addon\Mcp;
use ExpressionEngine\Service\Addon\Module;
use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class AddonRoutingCompatibilityTest extends TestCase
{
    /**
     * Load route fixtures with a template parser present for tag fallback.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        require_once SYSPATH . 'ee/ExpressionEngine/Tests/support/addon-routing/routes.php';
    }

    /**
     * Pass each path's own ID through both supported CP route layouts.
     *
     * @return void
     */
    public function testCpRoutesKeepTheirOwnIds()
    {
        $router = (new Mcp())->setAddonName('example')->setRouteNamespace('AddonRouteFixture');
        $this->assertSame('42', $router->route('entries', ['edit', 42])['heading']);
        $this->assertSame('chapter', $router->route('pages', ['chapter'])['heading']);
        $this->assertSame('43', $router->route('pages', [43])['heading']);
        $this->assertSame('', $router->route('pages')['heading']);
    }

    /**
     * Resolve fallback tags from either layout and finish an unsuccessful lookup.
     *
     * @return void
     */
    public function testModuleChecksBothLayoutsBeforeReportingAMissingTag()
    {
        $router = new class extends Module {
            private $attempts = 0;

            /**
             * Resolve a frontend route with the released two-argument signature.
             *
             * @param string $method Tag or action method.
             * @param bool $action Whether an action was requested.
             * @return string
             */
            public function buildObject($method, $action = false)
            {
                if (++$this->attempts > 10) {
                    throw new \LogicException('Module lookup did not terminate.');
                }

                return parent::buildObject($method, $action);
            }

            /**
             * Dispatch a template tag through the module.
             *
             * @param string $method Tag method.
             * @return mixed
             * @throws ControllerException When the tag is unavailable.
             */
            public function routeTag($method)
            {
                return parent::routeTag($method);
            }
        };
        $router->setRouteNamespace('AddonRouteFixture');
        $this->assertSame('\AddonRouteFixture\Module\Tags\Example', $router->buildObject('example', true));
        $this->assertSame('\AddonRouteFixture\Tags\Modern', $router->buildObject('modern', true));
        $this->assertSame('legacy tag', $router->routeTag('example'));
        $this->expectException(ControllerException::class);
        $router->routeTag('missing');
    }
}
