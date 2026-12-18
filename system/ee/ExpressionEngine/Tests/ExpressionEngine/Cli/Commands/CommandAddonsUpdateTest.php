<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace {
    if (! class_exists('Cli_simple_fixture_ext')) {
        class Cli_simple_fixture_ext extends \ExpressionEngine\Service\Addon\Extension
        {
            protected $addon_name = 'cli_simple_fixture';

            public function __construct($settings)
            {
            }
        }
    }

    if (! class_exists('Cli_upgrade_fixture_ext')) {
        class Cli_upgrade_fixture_ext
        {
            public static $receivedSettings = [];
            public static $updateCalls = [];
            public $settings;

            public function __construct($settings)
            {
                $this->settings = $settings;
                self::$receivedSettings[] = $settings;
            }

            public function update_extension($current = '')
            {
                self::$updateCalls[] = $current;

                return true;
            }
        }
    }

    if (! class_exists('Cli_typed_settings_fixture_ext')) {
        class Cli_typed_settings_fixture_ext
        {
            public static $receivedSettings = [];
            public static $updateCalls = [];
            public $settings;

            public function __construct(array $settings = [])
            {
                $this->settings = $settings;
                self::$receivedSettings[] = $settings;
            }

            public function update_extension($current = '')
            {
                self::$updateCalls[] = $current;

                return true;
            }
        }
    }
}

namespace ExpressionEngine\Tests\Cli\Commands {

use ExpressionEngine\Cli\Commands\CommandAddonsUpdate;
use ExpressionEngine\Core\Provider;
use ExpressionEngine\Library\Data\Collection;
use ExpressionEngine\Model\Addon\Extension;
use ExpressionEngine\Service\Addon\Addon;
use ExpressionEngine\Service\Model\Facade;
use ExpressionEngine\Service\Model\Query\Builder;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use stdClass;

class CommandAddonsUpdateTest extends TestCase
{
    protected function tearDown(): void
    {
        ee()->resetMocks();
        parent::tearDown();
    }

    /**
     * Advance extension version without error when the extension class does not
     * implement update_extension().
     *
     * @return void
     */
    public function testUpdateExtensionAdvancesVersionWithoutUpdateExtensionMethod()
    {
        $result = $this->runUpdateExtension('cli_simple_fixture', 'Cli_simple_fixture_ext', false);

        $this->assertSame('2.0', $result['savedVersion']);
        $this->assertSame('2.0', $result['versionNumbers']['Cli_simple_fixture_ext']);
        $this->assertSame(0, $result['dbDisableUpdates']);
    }

    /**
     * Pass saved settings to the extension constructor, invoke update_extension(),
     * and restore disabled state in exp_extensions.
     *
     * @return void
     */
    public function testUpdateExtensionRunsUpdaterWithSettingsAndPreservesDisabledState()
    {
        \Cli_upgrade_fixture_ext::$receivedSettings = [];
        \Cli_upgrade_fixture_ext::$updateCalls = [];

        $result = $this->runUpdateExtension('cli_upgrade_fixture', 'Cli_upgrade_fixture_ext', false);

        $this->assertSame(['1.0'], \Cli_upgrade_fixture_ext::$updateCalls);
        $this->assertSame([['mode' => 'saved']], \Cli_upgrade_fixture_ext::$receivedSettings);
        $this->assertSame('2.0', $result['savedVersion']);
        $this->assertSame('2.0', $result['versionNumbers']['Cli_upgrade_fixture_ext']);
        $this->assertSame(1, $result['dbDisableUpdates']);
    }

    /**
     * Skip duplicate update_extension() when a successful migration already reached
     * the target version, while still stamping exp_extensions.
     *
     * @return void
     */
    public function testUpdateExtensionSkipsDuplicateUpdaterWhenAlreadyRunInRequest()
    {
        \Cli_upgrade_fixture_ext::$receivedSettings = [];
        \Cli_upgrade_fixture_ext::$updateCalls = [];

        $result = $this->runUpdateExtension(
            'cli_upgrade_fixture',
            'Cli_upgrade_fixture_ext',
            true,
            ['Cli_upgrade_fixture_ext' => '2.0']
        );

        $this->assertSame([], \Cli_upgrade_fixture_ext::$updateCalls);
        $this->assertSame('2.0', $result['savedVersion']);
        $this->assertSame('2.0', $result['versionNumbers']['Cli_upgrade_fixture_ext']);
        $this->assertSame(0, $result['dbDisableUpdates']);
    }

    /**
     * Keep an extension-only add-on in the CLI update list until every hook is current.
     *
     * @return void
     */
    public function testHasUpdateFindsAnOlderHookAfterACurrentHook()
    {
        $provider = $this->createMock(Provider::class);
        $provider->method('getPrefix')->willReturn('cli_upgrade_fixture');
        $provider->method('getPath')->willReturn(__DIR__);
        $provider->method('getVersion')->willReturn('2.0');
        $addon = $this->getMockBuilder(Addon::class)
            ->setConstructorArgs([$provider])
            ->onlyMethods(['isInstalled', 'hasFieldtype', 'hasExtension'])
            ->getMock();
        $addon->method('isInstalled')->willReturn(true);
        $addon->method('hasFieldtype')->willReturn(false);
        $addon->method('hasExtension')->willReturn(true);

        $current = (new Extension())->fill(['version' => '2.0']);
        $older = (new Extension())->fill(['version' => '1.0']);
        $query = $this->createMock(Builder::class);
        $query->method('fields')->with('version')->willReturnSelf();
        $query->method('filter')->with('class', 'Cli_upgrade_fixture_ext')->willReturnSelf();
        $query->method('first')->willReturn($current);
        $query->method('all')->willReturn(new Collection([$current, $older]));
        $facade = $this->createMock(Facade::class);
        $facade->method('get')->with('Extension')->willReturn($query);
        ee()->setMock('Model', $facade);

        $this->assertTrue($addon->hasUpdate());
        $older->version = '2.0';
        $this->assertFalse($addon->hasUpdate());
    }

    /**
     * Start at the oldest hook version even when another hook is already current.
     *
     * @return void
     */
    public function testUpdateExtensionMigratesOlderHooksWithCurrentVersionLoaded()
    {
        \Cli_upgrade_fixture_ext::$updateCalls = [];
        $result = $this->runUpdateExtension('cli_upgrade_fixture', 'Cli_upgrade_fixture_ext', true, [], null, false, '2.0');

        $this->assertSame(['1.0'], \Cli_upgrade_fixture_ext::$updateCalls);
        $this->assertSame('2.0', $result['savedVersion']);
    }

    /**
     * Updating the older hook must not downgrade a hook from a newer release.
     *
     * @return void
     */
    public function testUpdatePreservesNewerHookVersion()
    {
        $result = $this->runUpdateExtension('cli_simple_fixture', 'Cli_simple_fixture_ext', true, [], null, false, '3.0');

        $this->assertSame(['2.0', '3.0'], $result['hookVersions']);
    }

    /**
     * A disabled first hook may have older settings than the active registration.
     *
     * @return void
     */
    public function testUpdateExtensionPrefersActiveSettings()
    {
        \Cli_upgrade_fixture_ext::$receivedSettings = [];
        $this->runUpdateExtension('cli_upgrade_fixture', 'Cli_upgrade_fixture_ext', false, [], null, false, '1.0');

        $this->assertSame([['mode' => 'active']], \Cli_upgrade_fixture_ext::$receivedSettings);
    }

    /**
     * Unwrap legacy double-serialized array settings before passing them into a typed constructor.
     *
     * @return void
     */
    public function testUpdateExtensionUnwrapsDoubleSerializedSettingsForTypedConstructor()
    {
        \Cli_typed_settings_fixture_ext::$receivedSettings = [];
        \Cli_typed_settings_fixture_ext::$updateCalls = [];

        $result = $this->runUpdateExtension(
            'cli_typed_settings_fixture',
            'Cli_typed_settings_fixture_ext',
            true,
            [],
            serialize(serialize(['mode' => 'saved']))
        );

        $this->assertSame(['1.0'], \Cli_typed_settings_fixture_ext::$updateCalls);
        $this->assertSame([['mode' => 'saved']], \Cli_typed_settings_fixture_ext::$receivedSettings);
        $this->assertSame('2.0', $result['savedVersion']);
    }

    /**
     * Fall back to an empty array when raw settings cannot be unserialized.
     *
     * @return void
     */
    public function testUpdateExtensionNormalizesCorruptRawSettingsToEmptyArray()
    {
        \Cli_typed_settings_fixture_ext::$receivedSettings = [];
        \Cli_typed_settings_fixture_ext::$updateCalls = [];

        $result = $this->runUpdateExtension(
            'cli_typed_settings_fixture',
            'Cli_typed_settings_fixture_ext',
            true,
            [],
            'corrupt-settings'
        );

        $this->assertSame(['1.0'], \Cli_typed_settings_fixture_ext::$updateCalls);
        $this->assertSame([[]], \Cli_typed_settings_fixture_ext::$receivedSettings);
        $this->assertSame('2.0', $result['savedVersion']);
    }

    /**
     * Do not bump a simple extension's version when a companion module/fieldtype update failed.
     *
     * @return void
     */
    public function testUpdateExtensionSkipsSimpleExtensionWhenComponentUpdateFailed()
    {
        $result = $this->runUpdateExtension(
            'cli_simple_fixture',
            'Cli_simple_fixture_ext',
            true,
            [],
            null,
            true
        );

        $this->assertSame('1.0', $result['savedVersion']);
        $this->assertSame([], $result['versionNumbers']);
        $this->assertSame(0, $result['dbDisableUpdates']);
    }

    /**
     * Invoke CommandAddonsUpdate::updateExtension() against an in-memory extension row.
     *
     * @param string $prefix
     * @param string $extensionClass
     * @param bool $enabled
     * @param array $completedUpdates
     * @param string|null $rawSettings
     * @param bool $componentUpdateFailed
     * @param string|null $activeVersion
     * @return array
     */
    private function runUpdateExtension(
        $prefix,
        $extensionClass,
        $enabled,
        array $completedUpdates = [],
        $rawSettings = null,
        $componentUpdateFailed = false,
        $activeVersion = null
    ) {
        $savedVersion = '1.0';
        $row = $this->getMockBuilder(Extension::class)->onlyMethods(['save', 'delete'])->getMock();
        $row->setId(1);
        $row->set([
            'class' => $extensionClass,
            'hook' => 'sessions_end',
            'method' => 'sessions_end',
            'priority' => 10,
            'settings' => ['mode' => 'saved'],
            'version' => '1.0',
            'enabled' => $enabled,
        ]);
        if ($rawSettings !== null) {
            $row->setRawProperty('settings', $rawSettings);
        }
        $row->method('save')->willReturnCallback(function () use ($row, &$savedVersion) {
            $savedVersion = $row->version;

            return $row;
        });

        $hooks = [$row];
        if ($activeVersion !== null) {
            $active = $this->getMockBuilder(Extension::class)->onlyMethods(['save'])->getMock();
            $active->setId(2);
            $active->fill([
                'class' => $extensionClass,
                'hook' => 'template_post_parse',
                'settings' => serialize(['mode' => 'active']),
                'version' => $activeVersion,
                'enabled' => 'y',
            ]);
            $hooks[] = $active;
        }

        $query = $this->createMock(Builder::class);
        $query->method('filter')->with('class', $extensionClass)->willReturnSelf();
        $query->method('order')->willReturnSelf();
        $query->method('all')->willReturn(new Collection($hooks));

        $facade = $this->createMock(Facade::class);
        $facade->method('get')->with('Extension')->willReturn($query);
        ee()->setMock('Model', $facade);

        $dbDisableUpdates = 0;
        $db = $this->getMockBuilder(stdClass::class)->addMethods(['where', 'update'])->getMock();
        $db->method('where')->with('class', $extensionClass)->willReturnSelf();
        $db->method('update')->with('extensions', ['enabled' => 'n'])->willReturnCallback(function () use (&$dbDisableUpdates) {
            $dbDisableUpdates++;

            return true;
        });
        ee()->setMock('db', $db);

        $extensions = new stdClass();
        $extensions->version_numbers = $activeVersion === null ? $completedUpdates : [$extensionClass => $activeVersion];
        $extensions->updated_versions = $completedUpdates;
        ee()->setMock('extensions', $extensions);

        $addon = $this->getMockBuilder(Addon::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getExtensionClass'])
            ->addMethods(['getPrefix'])
            ->getMock();
        $addon->method('getPrefix')->willReturn($prefix);
        $addon->method('getExtensionClass')->willReturn($extensionClass);

        $command = $this->getMockBuilder(CommandAddonsUpdate::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();

        $method = new ReflectionMethod(CommandAddonsUpdate::class, 'updateExtension');
        \TestReflectionHelper::makeMethodAccessible($method);
        $method->invoke($command, $addon, '2.0', $componentUpdateFailed);

        return [
            'savedVersion' => $savedVersion,
            'hookVersions' => array_column($hooks, 'version'),
            'versionNumbers' => $extensions->version_numbers,
            'dbDisableUpdates' => $dbDisableUpdates,
        ];
    }
}

}
