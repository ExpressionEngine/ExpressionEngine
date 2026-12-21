<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Tests\Service\Addon;

use ExpressionEngine\Cli\Commands\CommandAddonsUpdate;
use ExpressionEngine\Model\Addon\Extension as Hook;
use ExpressionEngine\Service\Addon\Extension;
use ExpressionEngine\Service\Addon\Installer;
use ExpressionEngine\Service\Model\Facade;
use ExpressionEngine\Service\Model\Query\Builder;
use PHPUnit\Framework\TestCase;

class ExtensionUpdateTest extends TestCase
{
    private $addon;
    private $models;
    private $query;
    private $db;

    /**
     * Isolate the hook query and writes while exercising the real model accessors.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->addon = $this->getMockBuilder(\stdClass::class)
            ->addMethods(['hasExtension', 'getPrefix', 'getVersion', 'getExtensionClass'])->getMock();
        $this->addon->method('getPrefix')->willReturn('example');
        $this->addon->method('getVersion')->willReturn('2.0');

        $this->query = $this->createMock(Builder::class);
        $this->query->method('filter')->willReturnSelf();
        $this->query->method('order')->with('enabled', 'desc')->willReturnSelf();
        $this->models = $this->createMock(Facade::class);
        $this->models->method('get')->with('Extension')->willReturn($this->query);
        $this->db = $this->createMock(\eeDbArMock::class);
        $this->db->method('where')->willReturnSelf();
        ee()->setMock('Model', $this->models);
        ee()->setMock('db', $this->db);
        ee()->setMock('extensions', (object) ['version_numbers' => [], 'calls' => []]);
    }

    /**
     * Clear the services shared by the test container.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ee()->resetMocks();
    }

    /**
     * Verify CLI dispatch and version writes for each kind of extension.
     *
     * @dataProvider updaters
     * @param string $class
     * @param array $calls
     * @return void
     * @throws \ReflectionException
     */
    public function testCliRunsAvailableUpdatersBeforeAdvancingHooks($class, $calls)
    {
        $this->db->expects($this->once())->method('where')->with('class', 'Example_ext');
        $this->db->expects($this->once())->method('update')->with('extensions', ['version' => '2.0']);

        $this->update($class, $this->hook());

        $this->assertSame($calls, ee()->extensions->calls);
        $this->assertSame(['Example_ext' => '2.0'], ee()->extensions->version_numbers);
    }

    /**
     * Only declared or inherited update_extension methods qualify as updaters.
     *
     * @return array
     */
    public function updaters()
    {
        return [
            'plain' => [\stdClass::class, []],
            'framework extension' => [Extension::class, []],
            'direct' => [DirectExtension::class, [['1.0', ['saved' => true]]]],
            'inherited' => [InheritedExtension::class, [['1.0', ['saved' => true]]]],
            'route only' => [RoutedExtension::class, []],
            'custom dispatcher only' => [CustomExtension::class, []],
        ];
    }

    /**
     * A blank column must not override a typed constructor's default with false.
     *
     * @return void
     * @throws \ReflectionException
     */
    public function testBlankSettingsUseTheUpdaterDefault()
    {
        $this->update(DirectExtension::class, $this->hook()->fill(['settings' => '']));
        $this->assertSame([['1.0', ['default' => true]]], ee()->extensions->calls);
    }

    /**
     * Legacy installers passed already serialized settings to the model setter.
     *
     * @return void
     * @throws \ReflectionException
     */
    public function testLegacyStringSettingsUseTheUpdaterDefault()
    {
        $hook = $this->hook();
        $hook->settings = serialize(['saved' => true]);

        $this->update(DirectExtension::class, $hook);

        $this->assertSame([['1.0', ['default' => true]]], ee()->extensions->calls);
        $this->assertSame(serialize(['saved' => true]), $hook->settings);
    }

    /**
     * A later hook reads the version under the dispatcher's normalized class name.
     *
     * @testWith ["example_ext"]
     *           ["Example_EXT"]
     * @param string $storedClass
     * @return void
     * @throws \ReflectionException
     */
    public function testUpdateRefreshesTheDispatcherVersion($storedClass)
    {
        ee()->extensions->version_numbers = ['Example_ext' => '1.0'];
        $this->db->expects($this->once())->method('where')->with('class', $storedClass);
        $this->db->expects($this->once())->method('update')->with('extensions', ['version' => '2.0']);

        $this->update(DirectExtension::class, $this->hook()->fill(['class' => $storedClass]));

        $this->assertSame(['Example_ext' => '2.0'], ee()->extensions->version_numbers);
    }

    /**
     * An up-to-date hook must not run its migration again.
     *
     * @return void
     * @throws \ReflectionException
     */
    public function testCurrentHookSkipsMigration()
    {
        $this->db->expects($this->never())->method('update');
        $this->update(DirectExtension::class, $this->hook()->fill(['version' => '2.0']));
        $this->assertSame([], ee()->extensions->calls);
    }

    /**
     * A declined component update cannot advance a simple extension.
     *
     * @return void
     * @throws \ReflectionException
     */
    public function testCliLeavesHooksPendingAfterComponentFailure()
    {
        $this->db->expects($this->never())->method('update');
        $this->update(Extension::class, $this->hook(), true);
        $this->assertSame([], ee()->extensions->version_numbers);
    }

    /**
     * An updater exception must propagate and leave the version pending.
     *
     * @return void
     * @throws \ReflectionException
     */
    public function testFailedUpdaterRestoresDisabledStateWithoutAdvancing()
    {
        $hook = $this->hook();
        $hook->disable();
        ee()->extensions->failure = new \RuntimeException('Migration failed');
        $this->db->expects($this->once())->method('where')->with('class', 'Example_ext');
        $this->db->expects($this->once())->method('update')->with('extensions', ['enabled' => 'n']);

        try {
            $this->update(DirectExtension::class, $hook);
            $this->fail('The updater failure was ignored.');
        } catch (\RuntimeException $e) {
            $this->assertSame(ee()->extensions->failure, $e);
        }

        $this->assertSame([], ee()->extensions->version_numbers);
    }

    /**
     * Keep installed state while replacing callbacks and adding a sibling hook.
     *
     * @dataProvider registrations
     * @param string $class
     * @param string $installerClass
     * @param string $expectedVersion
     * @return void
     * @throws \ReflectionException
     */
    public function testRegistrationPreservesStateAndOnlyDefersRealMigrations($class, $installerClass, $expectedVersion)
    {
        $this->addon->method('hasExtension')->willReturn(true);
        $installed = $this->hook();
        $installed->disable();
        $added = $this->getMockBuilder(Hook::class)->onlyMethods(['save'])->getMock();
        $installed->expects($this->once())->method('save');
        $added->expects($this->once())->method('save');
        $this->query->method('first')->willReturnOnConsecutiveCalls($installed, $installed, null);
        $this->models->expects($this->once())->method('make')
            ->willReturnCallback(function ($name, $values) use ($added) {
                return $added->set($values);
            });
        $this->addon->method('getExtensionClass')->willReturn($class);
        $installer = (new \ReflectionClass($installerClass))->newInstanceWithoutConstructor();
        $installer->addon = $this->addon;
        $installer->methods = [
            ['hook' => 'existing', 'method' => 'replacement', 'priority' => 3],
            ['hook' => 'added', 'enabled' => true],
        ];

        $this->assertTrue($installer->activate_extension());
        $this->assertSame('replacement', $installed->method);
        $this->assertSame(3, $installed->priority);
        $this->assertSame('added', $added->method);
        foreach ([$installed, $added] as $hook) {
            $this->assertFalse($hook->enabled);
            $this->assertSame(['saved' => true], $hook->settings);
            $this->assertSame($expectedVersion, $hook->version);
        }
    }

    /**
     * Module registration must leave a migration for the CP or CLI.
     *
     * @return array
     */
    public function registrations()
    {
        return [
            'simple' => [Extension::class, Installer::class, '2.0'],
            'module with updater' => [DirectExtension::class, Installer::class, '1.0'],
            'module with route only' => [RoutedExtension::class, Installer::class, '2.0'],
            'self update' => [DirectExtension::class, DirectExtension::class, '2.0'],
        ];
    }

    /**
     * Skip registration work for add-ons without a hook list.
     *
     * @return void
     * @throws \ReflectionException
     */
    public function testEmptyRegistrationsDoNotLoadTheExtension()
    {
        $this->addon->method('hasExtension')->willReturnOnConsecutiveCalls(false, true);
        $this->addon->expects($this->never())->method('getExtensionClass');
        $installer = (new \ReflectionClass(Installer::class))->newInstanceWithoutConstructor();
        $installer->addon = $this->addon;
        $this->assertFalse($installer->activate_extension());
        $this->assertTrue($installer->activate_extension());
    }

    /**
     * A literal true in the declaration enables a newly installed hook.
     *
     * @return void
     * @throws \ReflectionException
     */
    public function testFreshRegistrationEnablesBooleanTrue()
    {
        $this->addon->method('hasExtension')->willReturn(true);
        $hook = $this->getMockBuilder(Hook::class)->onlyMethods(['save'])->getMock();
        $hook->expects($this->once())->method('save');
        $this->models->method('make')->willReturnCallback(function ($name, $values) use ($hook) {
            return $hook->set($values);
        });
        $this->addon->method('getExtensionClass')->willReturn(DirectExtension::class);
        $installer = (new \ReflectionClass(Installer::class))->newInstanceWithoutConstructor();
        $installer->addon = $this->addon;
        $installer->methods = [['hook' => 'email_send', 'enabled' => true]];
        $installer->activate_extension();

        $this->assertTrue($hook->enabled);
        $this->assertSame('2.0', $hook->version);
    }

    /**
     * Blank settings return false and nonblank values are decoded once.
     *
     * @return void
     */
    public function testSettingsRetainTheirOriginalShape()
    {
        $hook = new Hook();
        $this->assertFalse($hook->settings);
        $hook->fill(['settings' => '']);
        $this->assertFalse($hook->settings);
        $hook->settings = serialize(['saved' => true]);
        $this->assertSame(serialize(['saved' => true]), $hook->settings);
    }

    /**
     * Build an installed hook without connecting to a database.
     *
     * @return Hook
     */
    private function hook()
    {
        $hook = $this->getMockBuilder(Hook::class)->onlyMethods(['save'])->getMock();

        return $hook->fill([
            'class' => 'Example_ext', 'hook' => 'existing', 'method' => 'old', 'priority' => 10,
            'version' => '1.0', 'enabled' => 'y', 'settings' => serialize(['saved' => true]),
        ]);
    }

    /**
     * Run the CLI extension step without booting the command line.
     *
     * @param string $class
     * @param Hook $hook
     * @param bool $failed
     * @return void
     * @throws \ReflectionException
     */
    private function update($class, $hook, $failed = false)
    {
        $this->addon->method('getExtensionClass')->willReturn($class);
        $this->query->method('first')->willReturn($hook);
        $command = (new \ReflectionClass(CommandAddonsUpdate::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod($command, 'updateExtension');
        \TestReflectionHelper::makeMethodAccessible($method);
        $method->invoke($command, $this->addon, '2.0', $failed);
    }
}

class DirectExtension extends Installer
{
    /**
     * Store the settings passed into the updater.
     *
     * @param array $settings
     */
    public function __construct(array $settings = ['default' => true])
    {
        $this->settings = $settings;
    }

    /**
     * Record the migration and its input.
     *
     * @param string $version
     * @return void
     * @throws \RuntimeException
     */
    public function update_extension($version)
    {
        ee()->extensions->calls[] = [$version, $this->settings];
        if (isset(ee()->extensions->failure)) {
            throw ee()->extensions->failure;
        }
    }
}

class InheritedExtension extends DirectExtension
{
}

class RoutedExtension extends Extension
{
    protected $route_namespace = __NAMESPACE__;
}

class CustomExtension
{
    /**
     * Record custom dispatch without a framework route.
     *
     * @param string $method
     * @param array $arguments
     * @return void
     */
    public function __call($method, $arguments)
    {
        ee()->extensions->calls[] = [$method, $arguments];
    }
}

namespace ExpressionEngine\Tests\Service\Addon\Extensions;

class UpdateExtension extends \ExpressionEngine\Service\Addon\Controllers\Extension\AbstractRoute
{
    /**
     * Record any unexpected dispatch to a hook route.
     *
     * @param string $version
     * @return void
     */
    public function process($version)
    {
        ee()->extensions->calls[] = $version;
    }
}
