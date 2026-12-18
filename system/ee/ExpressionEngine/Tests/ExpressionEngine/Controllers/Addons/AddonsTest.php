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

    if (! class_exists('Cp_upgrade_fixture_upd')) {
        class Cp_upgrade_fixture_upd extends \ExpressionEngine\Service\Addon\Installer
        {
            public $methods = [
                ['hook' => 'sessions_end'],
                ['hook' => 'member_register_end'],
            ];

            public function __construct($settings = [])
            {
                parent::__construct($settings);
                $this->settings = ['mode' => 'default'];
            }
        }
    }

    if (! class_exists('Cp_upgrade_fixture_ext')) {
        class Cp_upgrade_fixture_ext
        {
            public static $updateCalls = [];
            public static $onUpdate = null;
            public $settings = [];

            public function __construct($settings = [])
            {
                $this->settings = $settings;
            }

            public function update_extension($current = '')
            {
                self::$updateCalls[] = $current;
                if (is_callable(self::$onUpdate)) {
                    (self::$onUpdate)($current);
                }

                return true;
            }
        }
    }

    if (! class_exists('Cp_simple_fixture_upd')) {
        class Cp_simple_fixture_upd extends \ExpressionEngine\Service\Addon\Installer
        {
            public $methods = [
                ['hook' => 'sessions_end'],
                ['hook' => 'member_register_end'],
            ];

            public function __construct($settings = [])
            {
                parent::__construct($settings);
                $this->settings = ['mode' => 'default'];
            }
        }
    }

    if (! class_exists('Cp_simple_fixture_ext')) {
        class Cp_simple_fixture_ext extends \ExpressionEngine\Service\Addon\Extension
        {
            protected $addon_name = 'cp_simple_fixture';

            public function __construct($settings)
            {
            }
        }
    }

    if (! class_exists('Cp_failing_module_fixture_upd')) {
        class Cp_failing_module_fixture_upd extends \ExpressionEngine\Service\Addon\Installer
        {
            public function update($current = '')
            {
                return false;
            }
        }
    }

    if (! class_exists('Cp_failing_module_fixture_ext')) {
        class Cp_failing_module_fixture_ext extends \ExpressionEngine\Service\Addon\Extension
        {
            protected $addon_name = 'cp_failing_module_fixture';

            public function __construct($settings)
            {
            }
        }
    }

    if (! class_exists('Cp_required_settings_fixture_upd')) {
        class Cp_required_settings_fixture_upd extends \ExpressionEngine\Service\Addon\Installer
        {
            public $methods = [
                ['hook' => 'sessions_end'],
                ['hook' => 'member_register_end'],
            ];
        }
    }

    if (! class_exists('Cp_required_settings_fixture_ext')) {
        class Cp_required_settings_fixture_ext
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
}

namespace ExpressionEngine\Controller\Addons {

    /**
     * Raised when the add-ons controller denies the request.
     */
    class AddonsShowErrorException extends \RuntimeException
    {
    }

    if (! function_exists(__NAMESPACE__ . '\show_error')) {
        /**
         * Replace the controller error response with an exception.
         *
         * @param string $message
         * @param int $status
         * @return void
         *
         * @throws AddonsShowErrorException
         */
        function show_error($message, $status = 500)
        {
            throw new AddonsShowErrorException((string) $message, $status);
        }
    }
}

namespace ExpressionEngine\Tests\Controllers\Addons {

use ExpressionEngine\Controller\Addons\Addons;
use ExpressionEngine\Controller\Addons\AddonsShowErrorException;
use ExpressionEngine\Library\Data\Collection;
use ExpressionEngine\Model\Addon\Extension;
use ExpressionEngine\Service\Addon\Addon;
use ExpressionEngine\Service\Addon\Factory;
use ExpressionEngine\Service\Model\Facade;
use ExpressionEngine\Service\Model\Query\Builder;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;

class AddonsTest extends TestCase
{
    /**
     * Load the controller base class used by the add-ons controller.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        require_once(APPPATH . 'core/Controller.php');
    }

    /**
     * Clear EE container mocks between tests.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ee()->resetMocks();
    }

    /**
     * Verify add-on removal rejects non-POST requests before setup work.
     *
     * @return void
     *
     * @throws \ReflectionException
     */
    public function testRemoveRequiresPostRequest()
    {
        $this->mockAdminAddonPermission(true);
        $this->mockRequestMethod('GET');
        $this->mockNoInstallerSetup();

        $this->expectException(AddonsShowErrorException::class);
        $this->expectExceptionMessage('unauthorized_access');
        $this->expectExceptionCode(403);

        $this->makeController()->remove('placeholder');
    }

    /**
     * Create the controller without running its CP constructor.
     *
     * @return Addons
     *
     * @throws \ReflectionException
     */
    private function makeController()
    {
        return (new ReflectionClass(Addons::class))->newInstanceWithoutConstructor();
    }

    /**
     * Mock the permission service response for add-on administration.
     *
     * @param bool $allowed
     * @return void
     */
    private function mockAdminAddonPermission($allowed)
    {
        $permission = $this->getMockBuilder(stdClass::class)
            ->addMethods(['can'])
            ->getMock();
        $permission->method('can')->willReturn($allowed);

        ee()->setMock('Permission', $permission);
    }

    /**
     * Mock the request method seen by the controller guard.
     *
     * @param string $method
     * @return void
     */
    private function mockRequestMethod($method)
    {
        $request = $this->getMockBuilder(stdClass::class)
            ->addMethods(['method'])
            ->getMock();
        $request->expects($this->any())
            ->method('method')
            ->willReturn($method);

        ee()->setMock('Request', $request);
    }

    /**
     * Assert denied requests do not start installer setup.
     *
     * @return void
     */
    private function mockNoInstallerSetup()
    {
        $load = $this->getMockBuilder(stdClass::class)
            ->addMethods(['library'])
            ->getMock();
        $load->expects($this->never())->method('library');

        ee()->setMock('load', $load);
    }

    /**
     * Verify the controller exposes only the expected public routes.
     *
     * @return void
     */
    public function testRoutableMethods()
    {
        $controller_methods = array();

        foreach (get_class_methods('ExpressionEngine\Controller\Addons\Addons') as $method) {
            $method = strtolower($method);
            if (strncmp($method, '_', 1) != 0) {
                $controller_methods[] = $method;
            }
        }

        sort($controller_methods);

        $this->assertEquals(array('confirm', 'index', 'install', 'manual', 'remove', 'settings', 'update'), $controller_methods);
    }

    /**
     * Exercise a 1.0 to 2.0 upgrade through the control-panel update path and verify
     * that extension state is preserved, update_extension() runs once with 1.0, and
     * both extension rows are actually saved at 2.0 afterward.
     *
     * @return void
     */
    public function testUpdateRunsExtensionUpdaterOnceAndSavesNewVersion()
    {
        \Cp_upgrade_fixture_ext::$updateCalls = [];
        $events = [];
        \Cp_upgrade_fixture_ext::$onUpdate = function ($current) use (&$events) {
            $events[] = 'update_extension:' . $current;
        };

        try {
            $result = $this->runControlPanelUpgrade(
                'cp_upgrade_fixture',
                'Cp_upgrade_fixture_upd',
                'Cp_upgrade_fixture_ext',
                $events
            );
        } finally {
            \Cp_upgrade_fixture_ext::$onUpdate = null;
        }

        $this->assertSame(['1.0'], \Cp_upgrade_fixture_ext::$updateCalls);
        $this->assertSame(
            ['save:2:1.0', 'update_extension:1.0', 'save:1:2.0', 'save:2:2.0'],
            $events
        );
        $this->assertSame('2.0', $result['moduleSavedVersion']);
        $this->assertSame('2.0', $result['versionNumbers']['Cp_upgrade_fixture_ext']);
        $this->assertCount(2, $result['rows']);
        $this->assertSame($result['existingRow'], $result['rows'][0]);
        $this->assertSame([
            1 => [
                'method' => 'sessions_end',
                'settings' => ['mode' => 'saved'],
                'enabled' => false,
                'version' => '2.0',
            ],
            2 => [
                'method' => 'member_register_end',
                'settings' => ['mode' => 'saved'],
                'enabled' => false,
                'version' => '2.0',
            ],
        ], $result['savedRows']);
    }

    /**
     * Exercise a 1.0 to 2.0 upgrade when the extension class has no update_extension()
     * method and verify all extension rows are still saved at 2.0 without error.
     *
     * @return void
     */
    public function testUpdateAdvancesExtensionVersionWithoutUpdateExtensionMethod()
    {
        $events = [];
        $result = $this->runControlPanelUpgrade(
            'cp_simple_fixture',
            'Cp_simple_fixture_upd',
            'Cp_simple_fixture_ext',
            $events
        );

        $this->assertSame(['save:2:1.0', 'save:1:2.0', 'save:2:2.0'], $events);
        $this->assertSame('2.0', $result['moduleSavedVersion']);
        $this->assertSame('2.0', $result['versionNumbers']['Cp_simple_fixture_ext']);
        $this->assertCount(2, $result['rows']);
        $this->assertSame($result['existingRow'], $result['rows'][0]);
        $this->assertSame([
            1 => [
                'method' => 'sessions_end',
                'settings' => ['mode' => 'saved'],
                'enabled' => false,
                'version' => '2.0',
            ],
            2 => [
                'method' => 'member_register_end',
                'settings' => ['mode' => 'saved'],
                'enabled' => false,
                'version' => '2.0',
            ],
        ], $result['savedRows']);
    }

    /**
     * Skip calling update_extension() a second time when hook dispatch already ran it
     * during the same request and recorded a successful migration, while still
     * saving the new version to exp_extensions.
     *
     * @return void
     */
    public function testUpdateSkipsDuplicateExtensionUpdaterWhenAlreadyRunInRequest()
    {
        \Cp_upgrade_fixture_ext::$updateCalls = [];
        $events = [];

        $result = $this->runControlPanelUpgrade(
            'cp_upgrade_fixture',
            'Cp_upgrade_fixture_upd',
            'Cp_upgrade_fixture_ext',
            $events,
            ['Cp_upgrade_fixture_ext' => '2.0']
        );

        $this->assertSame([], \Cp_upgrade_fixture_ext::$updateCalls);
        $this->assertSame(['save:2:1.0', 'save:1:2.0', 'save:2:2.0'], $events);
        $this->assertSame('2.0', $result['savedRows'][1]['version']);
        $this->assertSame('2.0', $result['savedRows'][2]['version']);
    }

    /**
     * A version loaded from another hook does not prove that its migration ran.
     *
     * @return void
     */
    public function testUpdateRunsPendingMigrationWithCurrentRuntimeVersion()
    {
        \Cp_upgrade_fixture_ext::$updateCalls = [];
        $events = [];
        $rows = [];
        $result = $this->runControlPanelUpgrade(
            'cp_upgrade_fixture',
            'Cp_upgrade_fixture_upd',
            'Cp_upgrade_fixture_ext',
            $events,
            [],
            'y',
            $rows,
            null,
            '2.0'
        );

        $this->assertSame(['1.0'], \Cp_upgrade_fixture_ext::$updateCalls);
        $this->assertSame(['2.0', '2.0'], array_column($result['savedRows'], 'version'));
    }

    /**
     * Use the same active settings for add-on discovery and the updater.
     *
     * @return void
     */
    public function testUpdatePrefersSettingsFromAnEnabledHook()
    {
        \Cp_required_settings_fixture_ext::$receivedSettings = [];
        $events = [];
        $rows = [];
        $this->runControlPanelUpgrade(
            'cp_required_settings_fixture',
            'Cp_required_settings_fixture_upd',
            'Cp_required_settings_fixture_ext',
            $events,
            [],
            'y',
            $rows,
            serialize(['mode' => 'obsolete']),
            '1.0'
        );

        $this->assertSame([['mode' => 'active'], ['mode' => 'active']], \Cp_required_settings_fixture_ext::$receivedSettings);
    }

    /**
     * Keep a disabled extension disabled even if update_extension() re-enables rows.
     *
     * @return void
     */
    public function testUpdatePreservesDisabledStateWhenExtensionUpdaterReenablesHooks()
    {
        \Cp_upgrade_fixture_ext::$updateCalls = [];
        $events = [];
        $rowsRef = [];
        \Cp_upgrade_fixture_ext::$onUpdate = function ($current) use (&$events, &$rowsRef) {
            $events[] = 'update_extension:' . $current;
            foreach ($rowsRef as $row) {
                $row->enabled = true;
            }
        };

        try {
            $result = $this->runControlPanelUpgrade(
                'cp_upgrade_fixture',
                'Cp_upgrade_fixture_upd',
                'Cp_upgrade_fixture_ext',
                $events,
                [],
                'y',
                $rowsRef
            );
        } finally {
            \Cp_upgrade_fixture_ext::$onUpdate = null;
        }

        $this->assertSame(['1.0'], \Cp_upgrade_fixture_ext::$updateCalls);
        $this->assertFalse($result['savedRows'][1]['enabled']);
        $this->assertFalse($result['savedRows'][2]['enabled']);
        $this->assertSame('2.0', $result['savedRows'][1]['version']);
        $this->assertSame('2.0', $result['savedRows'][2]['version']);
    }

    /**
     * Pass saved extension settings to the extension constructor when running update_extension().
     *
     * @return void
     */
    public function testUpdatePassesSavedSettingsToExtensionConstructor()
    {
        \Cp_required_settings_fixture_ext::$receivedSettings = [];
        \Cp_required_settings_fixture_ext::$updateCalls = [];
        $events = [];

        $result = $this->runControlPanelUpgrade(
            'cp_required_settings_fixture',
            'Cp_required_settings_fixture_upd',
            'Cp_required_settings_fixture_ext',
            $events
        );

        $this->assertSame(['1.0'], \Cp_required_settings_fixture_ext::$updateCalls);
        $this->assertSame([['mode' => 'saved'], ['mode' => 'saved']], \Cp_required_settings_fixture_ext::$receivedSettings);
        $this->assertSame('2.0', $result['savedRows'][1]['version']);
        $this->assertSame('2.0', $result['savedRows'][2]['version']);
    }

    /**
     * Still advance version for extensions without update_extension() during an explicit
     * CP add-on upgrade when allow_extensions is disabled in config.
     *
     * @return void
     */
    public function testUpdateAdvancesExtensionWhenAllowExtensionsIsDisabled()
    {
        $events = [];
        $result = $this->runControlPanelUpgrade(
            'cp_simple_fixture',
            'Cp_simple_fixture_upd',
            'Cp_simple_fixture_ext',
            $events,
            [],
            'n'
        );

        $this->assertSame('2.0', $result['moduleSavedVersion']);
        $this->assertSame('2.0', $result['savedRows'][1]['version']);
        $this->assertSame('2.0', $result['savedRows'][2]['version']);
    }

    /**
     * Defer executing update_extension() and bumping extension version while
     * allow_extensions is disabled so the config kill-switch is respected.
     *
     * @return void
     */
    public function testUpdateDefersExtensionWithUpdaterWhenAllowExtensionsIsDisabled()
    {
        \Cp_upgrade_fixture_ext::$updateCalls = [];
        $events = [];
        $result = $this->runControlPanelUpgrade(
            'cp_upgrade_fixture',
            'Cp_upgrade_fixture_upd',
            'Cp_upgrade_fixture_ext',
            $events,
            [],
            'n'
        );

        $this->assertSame([], \Cp_upgrade_fixture_ext::$updateCalls);
        $this->assertSame('2.0', $result['moduleSavedVersion']);
        $this->assertSame('1.0', $result['savedRows'][1]['version']);
        $this->assertSame('1.0', $result['savedRows'][2]['version']);
    }

    /**
     * Unwrap legacy double-serialized extension settings before instantiating the extension.
     *
     * @return void
     */
    public function testUpdateUnwrapsDoubleSerializedSettingsForExtensionConstructor()
    {
        \Cp_required_settings_fixture_ext::$receivedSettings = [];
        \Cp_required_settings_fixture_ext::$updateCalls = [];
        $events = [];
        $rowsRef = null;

        $result = $this->runControlPanelUpgrade(
            'cp_required_settings_fixture',
            'Cp_required_settings_fixture_upd',
            'Cp_required_settings_fixture_ext',
            $events,
            [],
            'y',
            $rowsRef,
            serialize(serialize(['mode' => 'saved']))
        );

        $this->assertSame(['1.0'], \Cp_required_settings_fixture_ext::$updateCalls);
        $this->assertSame([['mode' => 'saved'], ['mode' => 'saved']], \Cp_required_settings_fixture_ext::$receivedSettings);
        $this->assertSame('2.0', $result['savedRows'][1]['version']);
        $this->assertSame('2.0', $result['savedRows'][2]['version']);
    }

    /**
     * Do not bump a simple extension's version or show a success alert when the
     * module's updater returns false.
     *
     * @return void
     */
    public function testUpdateDoesNotBumpSimpleExtensionOrShowAlertWhenModuleUpdateFails()
    {
        $events = [];
        $result = $this->runControlPanelUpgrade(
            'cp_failing_module_fixture',
            'Cp_failing_module_fixture_upd',
            'Cp_failing_module_fixture_ext',
            $events
        );

        $this->assertSame('1.0', $result['moduleSavedVersion']);
        $this->assertSame('1.0', $result['savedRows'][1]['version']);
        $this->assertSame(0, $result['alertCount']);
    }

    /**
     * Run Addons::update() for a module+extension fixture from 1.0 to 2.0 while tracking
     * persisted row snapshots strictly inside save().
     *
     * @param string $addonName
     * @param string $installerClass
     * @param string $extensionClass
     * @param array $events
     * @param array $completedUpdates
     * @param string $allowExtensions
     * @param array|null $rowsRef
     * @param string|null $rawExistingSettings
     * @param string|null $activeVersion
     * @return array
     */
    private function runControlPanelUpgrade(
        $addonName,
        $installerClass,
        $extensionClass,
        array &$events,
        array $completedUpdates = [],
        $allowExtensions = 'y',
        &$rowsRef = null,
        $rawExistingSettings = null,
        $activeVersion = null
    ) {
        $this->mockAdminAddonPermission(true);
        $this->mockRequestMethod('POST');

        $extensionRows = [];
        $savedRows = [];
        $snapshotRow = function (Extension $row) {
            return [
                'method' => $row->method,
                'settings' => $row->settings,
                'enabled' => $row->enabled,
                'version' => $row->version,
            ];
        };

        $makeExtensionRow = function (array $attributes, $alreadyPersisted = false) use (&$extensionRows, &$rowsRef, &$savedRows, &$events, $snapshotRow) {
            $row = $this->getMockBuilder(Extension::class)->onlyMethods(['save', 'delete'])->getMock();
            $row->expects($this->never())->method('delete');
            $row->setId(count($extensionRows) + 1);
            $row->set($attributes);
            $row->method('save')->willReturnCallback(function () use ($row, &$savedRows, &$events, $snapshotRow) {
                $savedRows[$row->extension_id] = $snapshotRow($row);
                $events[] = 'save:' . $row->extension_id . ':' . $row->version;

                return $row;
            });
            if ($alreadyPersisted) {
                $savedRows[$row->extension_id] = $snapshotRow($row);
            }
            $extensionRows[] = $row;
            if (is_array($rowsRef)) {
                $rowsRef[] = $row;
            }

            return $row;
        };

        $existingRow = $makeExtensionRow([
            'class' => $extensionClass,
            'hook' => 'sessions_end',
            'method' => 'sessions_end',
            'priority' => 10,
            'settings' => ['mode' => 'saved'],
            'version' => '1.0',
            'enabled' => false,
        ], true);
        if ($rawExistingSettings !== null) {
            $existingRow->setRawProperty('settings', $rawExistingSettings);
            $savedRows[$existingRow->extension_id] = $snapshotRow($existingRow);
        }

        if ($activeVersion !== null) {
            $makeExtensionRow([
                'class' => $extensionClass,
                'hook' => 'member_register_end',
                'method' => 'member_register_end',
                'priority' => 10,
                'settings' => ['mode' => 'active'],
                'version' => $activeVersion,
                'enabled' => true,
            ], true);
        }

        $moduleSavedVersion = '1.0';
        $moduleModel = $this->getMockBuilder(stdClass::class)->addMethods(['save'])->getMock();
        $moduleModel->module_id = 1;
        $moduleModel->module_version = '1.0';
        $moduleModel->method('save')->willReturnCallback(function () use ($moduleModel, &$moduleSavedVersion) {
            $moduleSavedVersion = $moduleModel->module_version;

            return $moduleModel;
        });

        $moduleQuery = $this->createMock(Builder::class);
        $moduleQuery->method('filter')->willReturnSelf();
        $moduleQuery->method('first')->willReturn($moduleModel);

        $extensionQuery = $this->createMock(Builder::class);
        $extensionQuery->method('filter')->willReturnSelf();
        $extensionQuery->method('order')->willReturnSelf();
        $extensionQuery->method('first')->willReturnCallback(function () use (&$extensionRows) {
            return $extensionRows[0] ?? null;
        });
        $extensionQuery->method('all')->willReturnCallback(function () use (&$extensionRows) {
            return new Collection($extensionRows);
        });

        $modelFacade = $this->createMock(Facade::class);
        $modelFacade->method('get')->willReturnCallback(function ($model) use ($moduleQuery, $extensionQuery) {
            return $model === 'Module' ? $moduleQuery : $extensionQuery;
        });
        $modelFacade->method('make')->willReturnCallback(function ($model, $attributes) use ($makeExtensionRow) {
            $this->assertSame('Extension', $model);

            return $makeExtensionRow($attributes);
        });
        ee()->setMock('Model', $modelFacade);

        $addonInfo = $this->getMockBuilder(Addon::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'hasModule',
                'hasInstaller',
                'hasFieldtype',
                'hasExtension',
                'hasPlugin',
                'getModuleClass',
                'getInstallerClass',
                'getExtensionClass',
                'getName',
                'updateConsentRequests',
            ])
            ->addMethods([
                'getAuthor',
                'getPath',
                'getVersion',
                'get',
                'updateDashboardWidgets',
                'updateProlets',
            ])
            ->getMock();
        $addonInfo->method('hasModule')->willReturn(true);
        $addonInfo->method('hasInstaller')->willReturn(true);
        $addonInfo->method('hasFieldtype')->willReturn(false);
        $addonInfo->method('hasExtension')->willReturn(true);
        $addonInfo->method('hasPlugin')->willReturn(false);
        $addonInfo->method('getModuleClass')->willReturn(ucfirst($addonName));
        $addonInfo->method('getInstallerClass')->willReturn($installerClass);
        $addonInfo->method('getExtensionClass')->willReturn($extensionClass);
        $addonInfo->method('getAuthor')->willReturn('Third Party');
        $addonInfo->method('getName')->willReturn('CP Upgrade Fixture');
        $addonInfo->method('getPath')->willReturn('/tmp');
        $addonInfo->method('getVersion')->willReturn('2.0');
        $addonInfo->method('get')->willReturn(false);

        $addonFactory = $this->createMock(Factory::class);
        $addonFactory->method('get')->with($addonName)->willReturn($addonInfo);
        ee()->setMock('Addon', $addonFactory);
        ee()->setMock('pro:Addon', $addonFactory);

        $migration = $this->getMockBuilder(stdClass::class)->addMethods(['migrateAllByType'])->getMock();
        ee()->setMock('Migration', $migration);

        $licenseStatus = $this->getMockBuilder(stdClass::class)->addMethods(['checkAgain'])->getMock();
        ee()->setMock('License/Status', $licenseStatus);

        $jumpMenu = $this->getMockBuilder(stdClass::class)->addMethods(['clearAllCaches'])->getMock();
        ee()->setMock('CP/JumpMenu', $jumpMenu);

        $alertCount = 0;
        $alert = $this->getMockBuilder(stdClass::class)
            ->addMethods(['asSuccess', 'withTitle', 'addToBody', 'defer'])
            ->getMock();
        $alert->method('asSuccess')->willReturnSelf();
        $alert->method('withTitle')->willReturnSelf();
        $alert->method('addToBody')->willReturnSelf();
        $alert->method('defer')->willReturnCallback(function () use (&$alertCount) {
            $alertCount++;
        });

        $alertService = $this->getMockBuilder(stdClass::class)->addMethods(['makeInline'])->getMock();
        $alertService->method('makeInline')->willReturn($alert);
        ee()->setMock('CP/Alert', $alertService);

        $lang = $this->getMockBuilder(stdClass::class)->addMethods(['loadfile'])->getMock();
        ee()->setMock('lang', $lang);

        $load = $this->getMockBuilder(stdClass::class)->addMethods(['add_package_path'])->getMock();
        ee()->setMock('load', $load);

        $addons = $this->getMockBuilder(stdClass::class)->addMethods(['get_installed'])->getMock();
        $addons->method('get_installed')->willReturn([
            $addonName => [
                'module_id' => 1,
                'module_version' => '1.0',
                'path' => '/tmp',
            ],
        ]);
        ee()->setMock('addons', $addons);

        $config = $this->getMockBuilder(stdClass::class)->addMethods(['item'])->getMock();
        $config->method('item')->with('allow_extensions')->willReturn($allowExtensions);
        ee()->setMock('config', $config);

        $extensions = new stdClass();
        $extensions->version_numbers = $activeVersion === null ? $completedUpdates : [$extensionClass => $activeVersion];
        $extensions->updated_versions = $completedUpdates;
        ee()->setMock('extensions', $extensions);

        $input = $this->getMockBuilder(stdClass::class)->addMethods(['get'])->getMock();
        $input->method('get')->willReturn(null);
        ee()->setMock('input', $input);

        $functions = $this->getMockBuilder(stdClass::class)->addMethods(['redirect'])->getMock();
        ee()->setMock('functions', $functions);

        $controller = $this->makeController();
        $controller->base_url = 'cp/addons';
        $controller->update($addonName);

        return [
            'existingRow' => $existingRow,
            'rows' => $extensionRows,
            'savedRows' => $savedRows,
            'moduleSavedVersion' => $moduleSavedVersion,
            'versionNumbers' => $extensions->version_numbers,
            'alertCount' => $alertCount,
        ];
    }
}

}
