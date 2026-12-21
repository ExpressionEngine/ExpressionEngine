<?php

namespace ExpressionEngine\Tests\Installer\Updates;

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class Version2CliLibraryLoadingTest extends TestCase
{
    private $facade;

    protected function setUp(): void
    {
        defined('EE_APPPATH') || define('EE_APPPATH', BASEPATH);

        if (! class_exists('MSM_Config', false)) {
            class_alias(Version2CliMsmConfigStub::class, 'MSM_Config');
        }

        $this->facade = new class {
            public $removed = [];
            public $setCalls = [];
            public $template_model;
            public $update_notices;
            public $smartforge;

            public function remove($name)
            {
                $this->removed[] = $name;
            }

            public function set($name, $value)
            {
                $this->setCalls[$name] = $value;
            }
        };

        $this->facade->template_model = new class {
            public function fetch_last_edit($where = [], $all = false)
            {
                return [];
            }
        };

        ee()->setMock('', $this->facade);
    }

    protected function tearDown(): void
    {
        ee()->resetMocks();
    }

    public function testVersion270LoadsInstallerLibrariesWhenApppathIsLegacy()
    {
        $this->assertSame(BASEPATH, APPPATH);
        $this->assertFalse(class_exists('Installer_Functions', false));
        $this->assertFalse(class_exists('Installer_Extensions', false));
        $this->assertFalse(class_exists('Installer_Addons', false));

        require_once SYSPATH . 'ee/installer/updates/ud_2_07_00.php';

        $updater = new \ExpressionEngine\Updater\Version_2_7_0\Updater();
        $method = new \ReflectionMethod($updater, '_rename_safecracker_tags');
        \TestReflectionHelper::makeAccessible($method);
        $method->invoke($updater);

        $this->assertInstanceOf(\Installer_Functions::class, $this->facade->setCalls['functions'] ?? null);
        $this->assertInstanceOf(\Installer_Extensions::class, $this->facade->setCalls['extensions'] ?? null);
        $this->assertInstanceOf(\Installer_Addons::class, $this->facade->setCalls['addons'] ?? null);
    }

    public function testVersion290LoadsInstallerLibrariesWhenApppathIsLegacy()
    {
        $this->assertSame(BASEPATH, APPPATH);
        $this->assertFalse(class_exists('Installer_Functions', false));
        $this->assertFalse(class_exists('Installer_Extensions', false));
        $this->assertFalse(class_exists('Installer_Addons', false));

        $this->facade->update_notices = new class {
            public function setVersion($version)
            {
            }

            public function item($message)
            {
            }
        };
        $this->facade->smartforge = new class {
            public function add_column($table, $fields)
            {
            }
        };

        require_once SYSPATH . 'ee/installer/updates/ud_2_09_00.php';

        $updater = new \ExpressionEngine\Updater\Version_2_9_0\Updater();
        $method = new \ReflectionMethod($updater, '_convert_template_conditional_flag');
        \TestReflectionHelper::makeAccessible($method);
        $method->invoke($updater);

        $this->assertInstanceOf(\Installer_Functions::class, $this->facade->setCalls['functions'] ?? null);
        $this->assertInstanceOf(\Installer_Extensions::class, $this->facade->setCalls['extensions'] ?? null);
        $this->assertInstanceOf(\Installer_Addons::class, $this->facade->setCalls['addons'] ?? null);
    }
}

class Version2CliMsmConfigStub
{
}
