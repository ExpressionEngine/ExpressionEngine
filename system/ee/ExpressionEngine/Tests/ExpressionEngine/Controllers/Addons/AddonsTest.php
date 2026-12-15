<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2023, Packet Tide, LLC (https://www.packettide.com)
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

            /**
             * Initialize the installer with default hook settings.
             *
             * @param array $settings
             */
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

            /**
             * Load stored extension settings.
             *
             * @param array $settings
             */
            public function __construct($settings = [])
            {
                $this->settings = $settings;
            }

            /**
             * Record the version passed by the control panel.
             *
             * @param string $current
             * @return bool
             */
            public function update_extension($current = '')
            {
                self::$updateCalls[] = $current;
                if (is_callable(self::$onUpdate)) {
                    call_user_func(self::$onUpdate, $current);
                }

                return true;
            }
        }
    }

    if (! class_exists('Cp_simple_fixture_upd')) {
        class Cp_simple_fixture_upd extends Cp_upgrade_fixture_upd
        {
        }
    }

    if (! class_exists('Cp_simple_fixture_ext')) {
        class Cp_simple_fixture_ext extends \ExpressionEngine\Service\Addon\Extension
        {
            protected $addon_name = 'cp_simple_fixture';

            /**
             * Accept the stored settings supplied by the control panel.
             *
             * @param array $settings
             */
            public function __construct($settings)
            {
            }
        }
    }
}

namespace ExpressionEngine\Controller\Addons {

    // Exercise the core add-on service in the EE6 control panel.
    const IS_PRO = false;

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

        $this->assertEquals(array('index', 'install', 'manual', 'remove', 'settings', 'update'), $controller_methods);
    }

    /**
     * Call the updater with the installed version and preserve hook state when saving the new version.
     *
     * @return void
     * @throws \ReflectionException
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
     * Save the new version on every hook when the extension has no updater.
     *
     * @return void
     * @throws \ReflectionException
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
     * Save pending versions when hook dispatch has already run the updater in this request.
     *
     * @return void
     * @throws \ReflectionException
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
     * Upgrade the module and extension and capture each saved hook.
     *
     * @param string $addonName
     * @param string $installerClass
     * @param string $extensionClass
     * @param array $events
     * @param array $initialVersionNumbers
     * @return array
     * @throws \ReflectionException
     */
    private function runControlPanelUpgrade(
        $addonName,
        $installerClass,
        $extensionClass,
        array &$events,
        array $initialVersionNumbers = []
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

        $makeExtensionRow = function (array $attributes, $alreadyPersisted = false) use (
            &$extensionRows,
            &$savedRows,
            &$events,
            $snapshotRow
        ) {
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
            return isset($extensionRows[0]) ? $extensionRows[0] : null;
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

        $migration = $this->getMockBuilder(stdClass::class)->addMethods(['migrateAllByType'])->getMock();
        ee()->setMock('Migration', $migration);

        $fileCache = $this->getMockBuilder(stdClass::class)->addMethods(['delete'])->getMock();
        ee()->setMock('cache', (object) ['file' => $fileCache]);

        $jumpMenu = $this->getMockBuilder(stdClass::class)->addMethods(['clearAllCaches'])->getMock();
        ee()->setMock('CP/JumpMenu', $jumpMenu);

        $alert = $this->getMockBuilder(stdClass::class)
            ->addMethods(['asSuccess', 'withTitle', 'addToBody', 'defer'])
            ->getMock();
        $alert->method('asSuccess')->willReturnSelf();
        $alert->method('withTitle')->willReturnSelf();
        $alert->method('addToBody')->willReturnSelf();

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
        $config->method('item')->with('allow_extensions')->willReturn('y');
        ee()->setMock('config', $config);

        $extensions = new stdClass();
        $extensions->version_numbers = $initialVersionNumbers;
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
        ];
    }
}

}
