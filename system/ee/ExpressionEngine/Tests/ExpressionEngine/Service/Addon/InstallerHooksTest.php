<?php

namespace {
    if (! class_exists('Example_with_updater_ext')) {
        class Example_with_updater_ext
        {
            public function update_extension($current = '')
            {
                return true;
            }
        }
    }
}

namespace ExpressionEngine\Tests\Service\Addon {

use ExpressionEngine\Library\Data\Collection;
use ExpressionEngine\Model\Addon\Extension;
use ExpressionEngine\Service\Addon\Addon;
use ExpressionEngine\Service\Addon\Factory;
use ExpressionEngine\Service\Addon\Installer;
use ExpressionEngine\Service\Model\Facade;
use ExpressionEngine\Service\Model\Query\Builder;
use PHPUnit\Framework\TestCase;

class InstallerHooksTest extends TestCase
{
    private $rows = [];
    private $savedPriorities = [];
    private $extensionClass = 'Example_ext';
    private $installer;

    /**
     * Exercise the installer with real extension models and an in-memory result set.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->rows = [];
        $this->savedPriorities = [];
        $this->extensionClass = 'Example_ext';
        $query = $this->createMock(Builder::class);
        $query->method('filter')->willReturnCallback(function ($field, $value) use ($query) {
            $this->assertSame('class', $field);
            $this->assertSame($this->extensionClass, $value);

            return $query;
        });
        $query->method('order')->willReturnSelf();
        $query->method('all')->willReturnCallback(function () {
            return new Collection($this->rows);
        });

        $facade = $this->createMock(Facade::class);
        $facade->method('get')->with('Extension')->willReturn($query);
        $facade->method('make')->willReturnCallback(function ($model, $attributes) {
            $this->assertSame('Extension', $model);
            $row = $this->getMockBuilder(Extension::class)->onlyMethods(['save', 'delete'])->getMock();
            $row->expects($this->never())->method('delete');
            $row->setId(count($this->rows) + 1);
            $row->set($attributes);
            $row->method('save')->willReturnCallback(function () use ($row) {
                $this->savedPriorities[$row->extension_id] = $row->priority;

                return $row;
            });
            $this->rows[] = $row;

            return $row;
        });
        ee()->setMock('Model', $facade);

        $addon = $this->getMockBuilder(Addon::class)->disableOriginalConstructor()
            ->onlyMethods(['getExtensionClass', 'getModuleClass', 'hasExtension'])
            ->addMethods(['getVersion'])->getMock();
        $addon->method('hasExtension')->willReturn(true);
        $addon->method('getExtensionClass')->willReturnCallback(function () {
            return $this->extensionClass;
        });
        $addon->method('getVersion')->willReturn('2.0');

        $factory = $this->createMock(Factory::class);
        $factory->method('get')->willReturn($addon);
        ee()->setMock('Addon', $factory);
        $this->installer = new Installer(['mode' => 'compact']);
    }

    /**
     * Restore the test suite's service registry.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ee()->resetMocks();
        parent::tearDown();
    }

    /**
     * Use the declared enabled flag and defaults for a fresh hook registration.
     *
     * @dataProvider freshEnabledFlags
     * @param array $declaration Optional enabled flag in the hook declaration.
     * @param bool $expectedEnabled Expected enabled state for the new registration.
     * @return void
     */
    public function testFreshActivationUsesDeclarationDefaults(array $declaration, bool $expectedEnabled)
    {
        $this->installer->methods = [['hook' => 'example_hook'] + $declaration];

        $this->assertTrue($this->installer->activate_extension());
        $this->assertCount(1, $this->rows);
        $row = $this->rows[0];
        $this->assertSame('example_hook', $row->method);
        $this->assertSame(10, $row->priority);
        $this->assertSame(['mode' => 'compact'], $row->settings);
        $this->assertSame('2.0', $row->version);
        $this->assertSame($expectedEnabled, $row->enabled);
    }

    /**
     * Provide the enabled flag values used by add-on declarations.
     *
     * @return array
     */
    public static function freshEnabledFlags()
    {
        return [
            'omitted' => [[], true],
            'yes' => [['enabled' => 'y'], true],
            'true' => [['enabled' => true], true],
            'no' => [['enabled' => 'n'], false],
            'uppercase no' => [['enabled' => 'N'], false],
            'false' => [['enabled' => false], false],
            'zero' => [['enabled' => 0], false],
            'string zero' => [['enabled' => '0'], false],
            'empty string' => [['enabled' => ''], false],
        ];
    }

    /**
     * Keep saved registrations with their methods when two priorities are swapped,
     * and leave unrelated registrations untouched.
     *
     * @return void
     */
    public function testPrioritySwapPreservesEachRegistrationAndUnrelatedRows()
    {
        $this->declareMethods([5 => 'before', 25 => 'after', 50 => 'before', 30 => 'manual']);
        $this->installer->activate_extension();
        $installed = $this->rows;
        [$before, $after, $unchanged, $manual] = $installed;
        $before->settings = ['first'];
        $before->enabled = false;
        $before->version = '1.0';
        $after->settings = ['second'];
        $after->version = '1.1';
        $unchanged->settings = ['third'];
        $manual->settings = ['manual'];

        $this->declareMethods([25 => 'before', 5 => 'after', 50 => 'before']);
        $this->installer->update('1.0');
        $this->installer->update('1.0');

        $this->assertSame($installed, $this->rows);
        $this->assertSame(['before', 'after', 'before', 'manual'], array_column($installed, 'method'));
        $this->assertSame([25, 5, 50, 30], array_column($installed, 'priority'));
        $this->assertSame([1 => 25, 2 => 5, 3 => 50, 4 => 30], $this->savedPriorities);
        $this->assertSame([1, 2, 3, 4], array_column($installed, 'extension_id'));
        $this->assertSame([['first'], ['second'], ['third'], ['manual']], array_column($installed, 'settings'));
        $this->assertSame([false, true, true, true], array_column($installed, 'enabled'));
        $this->assertSame(['1.0', '1.1', '2.0', '2.0'], array_column($installed, 'version'));
    }

    /**
     * Preserve installed state and register newly declared callbacks while respecting a disabled extension.
     *
     * @return void
     */
    public function testUpdatePreservesDisabledStateSettingsAndPendingVersion()
    {
        $this->installer->methods = [['hook' => 'sessions_end', 'enabled' => false]];
        $this->installer->activate_extension();
        $existing = $this->rows[0];
        $existing->version = '1.0';

        $this->installer->settings = [];
        $this->installer->methods = [
            ['hook' => 'sessions_end'],
            ['hook' => 'member_register_end'],
        ];

        $this->assertTrue($this->installer->update('1.0'));
        $this->assertTrue($this->installer->update('1.0'));

        $this->assertCount(2, $this->rows);
        $this->assertSame($existing, $this->rows[0]);
        $this->assertSame([1, 2], array_column($this->rows, 'extension_id'));
        $this->assertSame(['sessions_end', 'member_register_end'], array_column($this->rows, 'method'));
        foreach ($this->rows as $row) {
            $this->assertSame(['mode' => 'compact'], $row->settings);
            $this->assertFalse($row->enabled);
            $this->assertSame('1.0', $row->version);
        }
    }

    /**
     * Rename an unmatched row on the same (hook, priority) slot in place when the
     * extension has no update_extension() handler, while preserving installed state.
     *
     * @return void
     */
    public function testUpdateRenamesMethodOnOccupiedPriorityWhenExtensionHasNoUpdater()
    {
        $this->declareMethods([75 => 'oldName']);
        $this->installer->activate_extension();
        $old = $this->rows[0];
        $old->settings = ['custom'];
        $old->enabled = false;
        $old->version = '1.0';

        $this->declareMethods([75 => 'newName', 25 => 'added']);
        $this->installer->methods[] = ['hook' => 'member_register_end'];

        $this->assertTrue($this->installer->update('1.0'));
        $this->assertTrue($this->installer->update('1.0'));

        $this->assertCount(3, $this->rows);
        $this->assertSame($old, $this->rows[0]);
        $this->assertSame(['newName', 'added', 'member_register_end'], array_column($this->rows, 'method'));
        $this->assertSame([75, 25, 10], array_column($this->rows, 'priority'));
        foreach ($this->rows as $row) {
            $this->assertSame(['custom'], $row->settings);
            $this->assertFalse($row->enabled);
            $this->assertSame('1.0', $row->version);
        }
    }

    /**
     * Leave an occupied (hook, priority) slot untouched for the extension's updater
     * when update_extension() exists, while registering newly declared hooks on free priorities.
     *
     * @return void
     */
    public function testUpdateLeavesOccupiedPriorityForExtensionUpdaterAndRegistersFreeHooks()
    {
        $this->extensionClass = 'Example_with_updater_ext';
        $this->declareMethods([75 => 'oldName']);
        $this->installer->activate_extension();
        $old = $this->rows[0];
        $old->settings = ['custom'];
        $old->enabled = false;
        $old->version = '1.0';

        $this->declareMethods([75 => 'newName', 25 => 'added']);
        $this->installer->methods[] = ['hook' => 'member_register_end'];

        $this->assertTrue($this->installer->update('1.0'));
        $this->assertTrue($this->installer->update('1.0'));

        $this->assertCount(3, $this->rows);
        $this->assertSame($old, $this->rows[0]);
        $this->assertSame(['oldName', 'added', 'member_register_end'], array_column($this->rows, 'method'));
        $this->assertSame([75, 25, 10], array_column($this->rows, 'priority'));
        foreach ($this->rows as $row) {
            $this->assertSame(['custom'], $row->settings);
            $this->assertFalse($row->enabled);
            $this->assertSame('1.0', $row->version);
        }
    }

    /**
     * Defer priority moves that depend on an occupied slot while applying independent moves.
     *
     * @return void
     */
    public function testMovesDeferWhenTargetSlotIsOccupiedWhileIndependentMovesApply()
    {
        $this->declareMethods([5 => 'first', 10 => 'second', 15 => 'manual', 20 => 'independent']);
        $this->installer->activate_extension();
        $installed = $this->rows;

        $this->declareMethods([10 => 'first', 15 => 'second', 25 => 'independent']);
        $this->assertTrue($this->installer->update('1.0'));
        $this->assertTrue($this->installer->update('1.0'));

        $this->assertSame($installed, $this->rows);
        $this->assertSame(['first', 'second', 'manual', 'independent'], array_column($installed, 'method'));
        $this->assertSame([5, 10, 15, 25], array_column($installed, 'priority'));
    }

    /**
     * Keep invoking a subclass's overridden activate_extension() during update()
     * so subclasses that dynamically populate $this->methods continue to work.
     *
     * @return void
     */
    public function testUpdateInvokesOverriddenActivateExtension()
    {
        $installer = new class(['mode' => 'compact']) extends Installer {
            public $activateCalls = 0;
            public $dynamicMethods = [];

            public function activate_extension()
            {
                $this->activateCalls++;
                $this->methods = $this->dynamicMethods;

                return parent::activate_extension();
            }
        };

        $installer->dynamicMethods = [['hook' => 'sessions_end']];
        $installer->activate_extension();
        $this->assertSame(1, $installer->activateCalls);
        $this->rows[0]->enabled = false;
        $this->rows[0]->version = '1.0';

        $installer->dynamicMethods = [['hook' => 'sessions_end'], ['hook' => 'member_register_end']];
        $this->assertTrue($installer->update('1.0'));

        $this->assertSame(2, $installer->activateCalls);
        $this->assertCount(2, $this->rows);
        $this->assertFalse($this->rows[0]->enabled);
        $this->assertFalse($this->rows[1]->enabled);
        $this->assertSame('1.0', $this->rows[1]->version);
    }

    /**
     * Defer colliding move targets before applying dependent moves so no two rows
     * end up sharing the same (hook, priority) slot.
     *
     * @return void
     */
    public function testMoveToMoveTargetCollisionDefersDependentMoveWithoutOverlapping()
    {
        $this->declareMethods([5 => 'first', 10 => 'second', 15 => 'third']);
        $this->installer->activate_extension();
        $installed = $this->rows;

        $this->installer->methods = [
            ['hook' => 'sessions_end', 'method' => 'first', 'priority' => 20],
            ['hook' => 'sessions_end', 'method' => 'third', 'priority' => 10],
            ['hook' => 'sessions_end', 'method' => 'second', 'priority' => 20],
        ];
        $this->assertTrue($this->installer->update('1.0'));

        $this->assertSame($installed, $this->rows);
        $this->assertSame(['first', 'second', 'third'], array_column($installed, 'method'));
        $this->assertSame([20, 10, 15], array_column($installed, 'priority'));
    }

    /**
     * Prefer saved settings from an enabled row when the first installed row is disabled.
     *
     * @return void
     */
    public function testNewHookPrefersEnabledRowSettingsOverDisabledFirstRow()
    {
        $this->installer->methods = [
            ['hook' => 'sessions_end', 'enabled' => false],
            ['hook' => 'member_register_end', 'enabled' => true],
        ];
        $this->installer->activate_extension();
        $this->rows[0]->settings = ['mode' => 'stale'];
        $this->rows[1]->settings = ['mode' => 'saved'];

        $this->installer->methods[] = ['hook' => 'cp_custom_menu'];
        $this->assertTrue($this->installer->update('1.0'));

        $this->assertCount(3, $this->rows);
        $this->assertSame(['mode' => 'saved'], $this->rows[2]->settings);
    }

    /**
     * Fall back to default settings if an existing legacy row stores an empty string.
     *
     * @return void
     */
    public function testNewHookFallsBackToDefaultSettingsWhenInstalledRowHasEmptyRawSettings()
    {
        $this->installer->methods = [['hook' => 'sessions_end']];
        $this->installer->activate_extension();
        $this->rows[0]->setRawProperty('settings', '');

        $this->installer->settings = ['mode' => 'fallback'];
        $this->installer->methods = [['hook' => 'sessions_end'], ['hook' => 'member_register_end']];
        $this->installer->update('1.0');

        $this->assertCount(2, $this->rows);
        $this->assertSame([], $this->rows[0]->settings);
        $this->assertSame(['mode' => 'fallback'], $this->rows[1]->settings);
    }

    /**
     * Unwrap legacy double-serialized array settings so newly added hooks store
     * cleanly single-serialized settings.
     *
     * @return void
     */
    public function testNewHookUnwrapsLegacyDoubleSerializedSettings()
    {
        $this->installer->methods = [['hook' => 'sessions_end']];
        $this->installer->activate_extension();
        $this->rows[0]->setRawProperty('settings', serialize(serialize(['mode' => 'saved'])));

        $this->installer->settings = ['mode' => 'fallback'];
        $this->installer->methods = [['hook' => 'sessions_end'], ['hook' => 'member_register_end']];
        $this->installer->update('1.0');

        $this->assertCount(2, $this->rows);
        $this->assertSame(['mode' => 'saved'], $this->rows[0]->settings);
        $this->assertSame(['mode' => 'saved'], $this->rows[1]->settings);
        $this->assertSame(serialize(['mode' => 'saved']), $this->rows[1]->getRawProperty('settings'));
    }

    /**
     * Fall back to default settings without warnings when an existing row has corrupt raw settings.
     *
     * @return void
     */
    public function testNewHookFallsBackToDefaultSettingsWhenInstalledRowHasCorruptRawSettings()
    {
        $this->installer->methods = [['hook' => 'sessions_end']];
        $this->installer->activate_extension();
        $this->rows[0]->setRawProperty('settings', 'corrupt-settings');

        $this->installer->settings = ['mode' => 'fallback'];
        $this->installer->methods = [['hook' => 'sessions_end'], ['hook' => 'member_register_end']];
        $this->installer->update('1.0');

        $this->assertCount(2, $this->rows);
        $this->assertFalse($this->rows[0]->settings);
        $this->assertSame(['mode' => 'fallback'], $this->rows[1]->settings);
    }

    /**
     * Declare methods on the same hook in the supplied order.
     *
     * @param array $methods Method names keyed by priority.
     * @return void
     */
    private function declareMethods(array $methods)
    {
        $this->installer->methods = [];
        foreach ($methods as $priority => $method) {
            $this->installer->methods[] = ['hook' => 'sessions_end', 'method' => $method, 'priority' => $priority];
        }
    }
}

}
