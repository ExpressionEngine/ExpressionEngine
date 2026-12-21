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
use ExpressionEngine\Core\Provider;
use ExpressionEngine\Model\Addon\Extension as Hook;
use ExpressionEngine\Service\Addon\Addon;
use ExpressionEngine\Service\Addon\Extension;
use ExpressionEngine\Service\Addon\Installer;
use ExpressionEngine\Service\Addon\Updater;
use ExpressionEngine\Library\Data\Collection;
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
        $this->addon = $this->getMockBuilder(\stdClass::class)->addMethods([
            'getName', 'getPath', 'getPrefix', 'getVersion', 'updateConsentRequests', 'hasModule',
            'hasInstaller', 'getInstallerClass', 'getFieldtypeNames', 'hasExtension', 'getExtensionClass',
            'hasPlugin', 'updateDashboardWidgets', 'updateProlets',
        ])->getMock();
        $this->addon->method('getPrefix')->willReturn('example');
        $this->addon->method('getVersion')->willReturn('2.0');

        $this->query = $this->createMock(Builder::class);
        $this->query->method('filter')->willReturnSelf();
        $this->query->method('order')->willReturnSelf();
        $this->models = $this->createMock(Facade::class);
        $this->models->method('get')->willReturn($this->query);
        $this->db = $this->createMock(\eeDbArMock::class);
        $this->db->method('where')->willReturnSelf();
        $config = $this->getMockBuilder(\eeSingletonConfigMock::class)->addMethods(['set_item'])->getMock();
        $config->setItem('allow_extensions', 'y');
        $config->method('set_item')->willReturnCallback([$config, 'setItem']);
        ee()->setMock('config', $config);
        $loader = $this->getMockBuilder(\eeSingletonLoadMock::class)->addMethods(['add_package_path', 'remove_package_path'])->getMock();
        ee()->setMock('load', $loader);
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
        ee()->config->resetConfig();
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
     * A new active hook must not hide the original version or disable its siblings.
     *
     * @testWith ["y"]
     *           ["Y"]
     * @param string $enabled
     * @return void
     */
    public function testNewActiveHookDoesNotHideAnOlderDisabledHook($enabled)
    {
        $old = $this->hook()->fill(['enabled' => 'n']);
        $new = $this->hook()->fill(['version' => '2.0', 'enabled' => $enabled]);
        $this->query->method('first')->willReturn($new);
        $this->query->method('all')->willReturn(new Collection([$old, $new]));

        $hook = Hook::getInstalledHook('Example_ext', '2.0');

        $this->assertSame('1.0', $hook->version);
        $this->assertTrue($hook->enabled);
    }

    /**
     * Only a pending step for this release can requeue a current package.
     *
     * @testWith [null, false]
     *           ["1.5", false]
     *           ["2.0", true]
     * @param string|null $target
     * @param bool $expected
     * @return void
     */
    public function testCurrentPackageNeedsAnExplicitRetry($target, $expected)
    {
        $provider = $this->createMock(Provider::class);
        $provider->method('getPrefix')->willReturn('example');
        $provider->method('getVersion')->willReturn('2.0');
        $provider->method('getPath')->willReturn(__DIR__);
        $addon = $this->getMockBuilder(Addon::class)->setConstructorArgs([$provider])
            ->onlyMethods(['getInstalledVersion'])->getMock();
        $addon->method('getInstalledVersion')->willReturn('2.0');
        $this->models->expects($this->never())->method('get');

        if ($target) {
            ee()->config->setItem('pending_addon_update_' . sha1('example'), json_encode([
                'target' => $target, 'step' => 'widgets', 'from' => null,
            ]));
        }

        $this->assertSame($expected, $addon->hasUpdate());
        Updater::clear($addon);
        $this->assertFalse($addon->hasUpdate());
    }

    /**
     * Fail the command without advancing hooks or printing a completion message.
     *
     * @testWith ["throw", true]
     *           ["missing", false]
     * @param string $failure
     * @param bool $all
     * @return void
     */
    public function testCliReportsFailedUpdatesAndLeavesHooksPending($failure, $all)
    {
        $addon = $this->addon;
        $addon->method('getFieldtypeNames')->willReturn([]);
        $addon->method('hasExtension')->willReturn(true);
        $addon->method('getExtensionClass')->willReturn($failure === 'missing' ? 'Missing_ext' : DirectExtension::class);
        $addon->method('hasModule')->willReturn(true);
        $addon->method('hasInstaller')->willReturn(true);
        $addon->expects($this->never())->method('getInstallerClass');

        $module = (object) ['module_version' => '2.0'];
        $this->query->method('first')->willReturn($module);
        $this->query->method('all')->willReturn(new Collection([$this->hook()]));
        ee()->extensions->failure = new \RuntimeException('Migration failed');
        $addons = $this->getMockBuilder(\stdClass::class)->addMethods(['get'])->getMock();
        $addons->method('get')->willReturn($addon);
        ee()->setMock('pro:Addon', $addons);
        ee()->setMock('router', $this->getMockBuilder(\stdClass::class)->addMethods(['set_class'])->getMock());
        ee()->load->expects($this->once())->method('remove_package_path');

        $command = $this->getMockBuilder(CommandAddonsUpdate::class)->disableOriginalConstructor()
            ->onlyMethods(['option', 'getAddonList', 'info', 'error', 'fail'])->getMock();
        $command->method('option')->willReturnMap([['--all', null, $all], ['--addon', null, 'example']]);
        $command->method('getAddonList')->willReturn(['example' => []]);
        $command->method('info')->with($this->logicalNot($this->stringContains('complete')));
        $error = [
            'missing' => 'extension_class_does_not_exist',
            'throw' => 'Migration failed',
        ];
        $command->expects($this->once())->method('error')->with($this->stringContains($error[$failure]));
        $command->expects($this->once())->method('fail');
        $command->handle();

        $this->assertCount($failure === 'throw' ? 1 : 0, ee()->extensions->calls);
        $this->assertSame([], ee()->extensions->version_numbers);
    }

    /**
     * Retry a failed extension even if it wrote a current hook before throwing.
     *
     * @return void
     */
    public function testCliFailureResumesInControlPanelWithOriginalVersion()
    {
        $addon = $this->addon;
        $addon->method('getFieldtypeNames')->willReturn([]);
        $addon->method('hasExtension')->willReturn(true);
        $addon->method('getExtensionClass')->willReturn(DirectExtension::class);
        $addon->expects($this->once())->method('updateConsentRequests');
        $hook = $this->hook();
        $this->query->method('all')->willReturn(new Collection([$hook]));
        ee()->extensions->failure = new \RuntimeException('Migration failed');

        try {
            (new Updater($addon))->run();
            $this->fail('The extension failure was ignored.');
        } catch (\RuntimeException $e) {
            $this->assertSame(ee()->extensions->failure, $e);
        }

        $this->assertSame(['target' => '2.0', 'step' => 'extension', 'from' => '1.0'], Updater::pending($addon));
        $hook->version = '2.0';
        unset(ee()->extensions->failure);

        $this->assertTrue((new Updater($addon))->run(true));
        $this->assertSame(['1.0', '1.0'], array_column(ee()->extensions->calls, 0));
        $this->assertNull(Updater::pending($addon));
    }

    /**
     * A module or fieldtype no-op must allow later components to finish.
     *
     * @return void
     */
    public function testNoOpComponentsDoNotBlockTheExtension()
    {
        $addon = $this->addon;
        $addon->method('hasModule')->willReturn(true);
        $addon->method('hasInstaller')->willReturn(true);
        $addon->method('getInstallerClass')->willReturn(DecliningInstaller::class);
        $addon->method('getFieldtypeNames')->willReturn(['example' => 'Example']);
        $addon->method('hasExtension')->willReturn(true);
        $addon->method('getExtensionClass')->willReturn(DirectExtension::class);
        $addon->expects($this->once())->method('updateProlets');
        $module = (object) ['module_version' => '1.0'];
        $field = (object) ['version' => '1.2'];
        $this->query->method('first')->willReturnOnConsecutiveCalls($module, $field, $field);
        $this->query->method('all')->willReturn(new Collection([$this->hook()]));

        $handler = $this->createMock(DecliningInstaller::class);
        $handler->expects($this->once())->method('update')->with('1.2')->willReturn(false);
        $this->fieldtypeApi($handler);

        $this->assertTrue((new Updater($addon))->run());
        $this->assertSame('1.0', $module->module_version);
        $this->assertSame('1.2', $field->version);
        $this->assertSame(['1.0'], array_column(ee()->extensions->calls, 0));
        $this->assertNull(Updater::pending($addon));
    }

    /**
     * A current or uninstalled fieldtype cannot block an unrelated update.
     *
     * @testWith ["2.0"]
     *           ["2.1"]
     *           [null]
     * @param string|null $version
     * @return void
     */
    public function testSkipFieldtypeBeforeConstruction($version)
    {
        $this->addon->method('getFieldtypeNames')->willReturn(['example' => 'Example']);
        $this->addon->method('hasExtension')->willReturn(true);
        $this->addon->method('getExtensionClass')->willReturn(DirectExtension::class);
        $this->query->method('first')->willReturn($version ? (object) ['version' => $version] : null);
        $this->query->method('all')->willReturn(new Collection([$this->hook()]));
        $this->fieldtypeApi(null)->expects($this->never())->method('include_handler');

        $this->assertTrue((new Updater($this->addon))->run());
        $this->assertSame(['1.0'], array_column(ee()->extensions->calls, 0));
    }

    /**
     * A current extension may intentionally use a different version from its module.
     *
     * @return void
     */
    public function testExtensionNoOpKeepsItsVersionAndClearsTheRetry()
    {
        $this->addon->method('getFieldtypeNames')->willReturn([]);
        $this->addon->method('hasExtension')->willReturn(true);
        $this->addon->method('getExtensionClass')->willReturn(DecliningExtension::class);
        $this->query->method('all')->willReturn(new Collection([$this->hook()]));
        $this->db->method('update')->with('config', $this->anything(), $this->anything());

        $this->assertTrue((new Updater($this->addon))->run());
        $this->assertSame(['1.0'], ee()->extensions->calls);
        $this->assertSame([], ee()->extensions->version_numbers);
        $this->assertNull(Updater::pending($this->addon));
    }

    /**
     * An optional extension without installed hooks must never load its class.
     *
     * @return void
     */
    public function testUninstalledExtensionIsNotLoaded()
    {
        $this->addon->method('getFieldtypeNames')->willReturn([]);
        $this->addon->method('hasExtension')->willReturn(true);
        $this->addon->expects($this->never())->method('getExtensionClass');
        $this->query->method('all')->willReturn(new Collection([]));

        $this->assertTrue((new Updater($this->addon))->run());
    }

    /**
     * Fieldtype constructors can migrate the table and updaters can replace its row.
     *
     * @testWith [true, false]
     *           [true, true]
     *           [false, false]
     * @param bool $constructorUpdated
     * @param bool $retry
     * @return void
     */
    public function testFieldtypeUsesFreshStateAroundMigration($constructorUpdated, $retry)
    {
        $this->addon->method('getFieldtypeNames')->willReturn(['example' => 'Example']);
        $stored = (object) ['version' => '1.0'];
        $this->query->method('first')->willReturnCallback(function () use (&$stored) {
            return $stored;
        });

        $replacement = $this->hook();
        $replacement->expects($constructorUpdated ? $this->never() : $this->once())->method('save');
        $handler = $this->createMock(DecliningInstaller::class);
        $handler->expects($constructorUpdated ? $this->never() : $this->once())->method('update')
            ->with('1.0')->willReturnCallback(function () use (&$stored, $replacement) {
                $stored = $replacement;

                return true;
            });
        $api = $this->fieldtypeApi($handler);
        $api->method('include_handler')->willReturnCallback(function () use (&$stored, $constructorUpdated, &$retry) {
            if ($retry) {
                $retry = false;
                throw new \RuntimeException('Setup failed');
            }

            if ($constructorUpdated) {
                $stored = (object) ['version' => '2.0'];
            }
        });

        if ($retry) {
            try {
                (new Updater($this->addon))->run();
                $this->fail('The setup failure was ignored.');
            } catch (\RuntimeException $e) {
                $this->assertSame('Setup failed', $e->getMessage());
            }
            $this->assertSame('1.0', Updater::pending($this->addon)['from']);
        }

        $this->assertTrue((new Updater($this->addon))->run());
        $this->assertSame('2.0', $stored->version);
        $this->assertNull(Updater::pending($this->addon));
    }

    /**
     * Resume only the failed fieldtype, even if it wrote its version before throwing.
     *
     * @return void
     */
    public function testRetryResumesAtSecondFieldtype()
    {
        $this->addon->method('getFieldtypeNames')->willReturn(['one' => 'First', 'two' => 'Second']);
        $handler = $this->createMock(DecliningInstaller::class);
        $calls = [];
        $handler->method('update')->willReturnCallback(function ($version) use (&$calls) {
            $calls[] = $version;
            if (count($calls) === 2) {
                throw new \RuntimeException('Second migration failed');
            }

            return true;
        });
        $this->fieldtypeApi($handler);
        $current = (object) ['version' => '2.0'];
        $one = (object) ['version' => '1.0'];
        $two = (object) ['version' => '1.5'];
        $this->query->method('first')->willReturnOnConsecutiveCalls(
            $one, $one, $current, $two, $two, $current, $current, $current
        );
        ee()->load->expects($this->exactly(5))->method('remove_package_path');
        try {
            (new Updater($this->addon))->run();
            $this->fail('The second fieldtype failure was ignored.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Second migration failed', $e->getMessage());
        }

        $this->assertSame('fieldtype:two', Updater::pending($this->addon)['step']);
        $this->assertTrue((new Updater($this->addon))->run(true));
        $this->assertSame(['1.0', '1.5', '1.5'], $calls);
        $this->assertNull(Updater::pending($this->addon));
    }

    /**
     * Install a fieldtype handler that must receive its migration call directly.
     *
     * @param object|null $handler
     * @return object
     */
    private function fieldtypeApi($handler)
    {
        $api = $this->getMockBuilder(\stdClass::class)->addMethods(['include_handler', 'setup_handler', 'apply'])->getMock();
        $api->method('setup_handler')->willReturn($handler);
        $api->expects($this->never())->method('apply');
        ee()->setMock('legacy_api', $this->createMock(\Api::class));
        ee()->setMock('api_channel_fields', $api);

        return $api;
    }

    /**
     * An exception during handler construction must also release the package path.
     *
     * @return void
     */
    public function testThrowingFieldtypeConstructorReleasesItsPackagePath()
    {
        require_once SYSPATH . 'ee/legacy/libraries/api/Api_channel_fields.php';

        ee()->load->expects($this->once())->method('remove_package_path');

        $api = new \Api_channel_fields();
        $api->ft_paths['example'] = '/example/';
        $api->field_types['example'] = ThrowingFieldtype::class;

        $this->expectException(\RuntimeException::class);
        $api->_instantiate_handler('example');
    }

    /**
     * A throwing fieldtype must not affect the next add-on in a batch.
     *
     * @return void
     */
    public function testThrowingFieldtypeReleasesItsPackagePath()
    {
        require_once SYSPATH . 'ee/legacy/libraries/api/Api_channel_fields.php';

        $loader = $this->getMockBuilder(\eeSingletonLoadMock::class)->addMethods(['add_package_path', 'remove_package_path'])->getMock();
        $loader->expects($this->once())->method('remove_package_path')->with('/example/');
        ee()->setMock('load', $loader);

        $api = new \Api_channel_fields();
        $api->field_type = 'example';
        $api->ft_paths['example'] = '/example/';
        $fieldtype = $this->getMockBuilder(\stdClass::class)->addMethods(['update'])->getMock();
        $fieldtype->method('update')->willThrowException(new \RuntimeException('Failed fieldtype update'));
        $api->field_types['example'] = $fieldtype;

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed fieldtype update');
        $api->apply('update');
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
        $this->query->method('all')->willReturn(new Collection([$installed]));
        $this->query->method('first')->willReturnOnConsecutiveCalls($installed, null);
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
        $this->query->method('all')->willReturn(new Collection([]));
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
     * @return void
     * @throws \ReflectionException
     */
    private function update($class, $hook)
    {
        $this->addon->method('getExtensionClass')->willReturn($class);
        $this->addon->method('hasExtension')->willReturn(true);
        $this->query->method('all')->willReturn(new Collection([$hook]));
        $command = new Updater($this->addon);
        $method = new \ReflectionMethod($command, 'updateExtension');
        \TestReflectionHelper::makeMethodAccessible($method);
        $method->invoke($command, false);
    }
}

class ThrowingFieldtype
{
    /**
     * Simulate a broken fieldtype constructor.
     *
     * @throws \RuntimeException
     */
    public function __construct()
    {
        throw new \RuntimeException('Failed fieldtype constructor');
    }
}

class DecliningInstaller
{
    /**
     * Report that no component changes are required.
     *
     * @param string $version
     * @return bool
     */
    public function update($version)
    {
        return false;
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

class DecliningExtension extends DirectExtension
{
    /**
     * Report that the extension is already current.
     *
     * @param string $version
     * @return bool
     */
    public function update_extension($version)
    {
        ee()->extensions->calls[] = $version;

        return false;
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
