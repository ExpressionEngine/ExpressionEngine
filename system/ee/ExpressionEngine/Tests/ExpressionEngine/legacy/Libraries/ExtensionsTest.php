<?php

namespace {
    class Runtime_fixture_ext
    {
        public $version = '2.0';
        public $settings;
        public $updatedFrom;

        /**
         * Capture the settings passed to the extension.
         *
         * @param mixed $settings
         * @return void
         */
        public function __construct($settings)
        {
            $this->settings = $settings;
        }

        /**
         * Expose this hook's instance to the test.
         *
         * @return self
         */
        public function inspect()
        {
            return $this;
        }

        /**
         * Record the starting version and simulate the migration result.
         *
         * @param string $current
         * @return bool
         */
        public function update_extension($current)
        {
            $this->updatedFrom = $current;

            return $this->settings['success'] ?? true;
        }
    }
}

namespace ExpressionEngine\Tests\ExpressionEngine\legacy\Libraries {

use PHPUnit\Framework\TestCase;

class ExtensionsTest extends TestCase
{
    /**
     * Dispatch hooks with the fixture extension already loaded.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        require_once BASEPATH . 'helpers/string_helper.php';
        require_once BASEPATH . 'libraries/Extensions.php';

        $config = new \FakeConfig();
        $config->setItem('allow_extensions', 'y');
        ee()->setMock('config', $config);

        $load = $this->createMock(\eeSingletonLoadMock::class);
        $load->method('get_package_paths')->willReturn(['']);
        ee()->setMock('load', $load);

        ee()->setMock('addons', $this->getMockBuilder(\stdClass::class)->addMethods(['is_package'])->getMock());
        $security = $this->getMockBuilder(\stdClass::class)->addMethods(['sanitize_filename'])->getMock();
        $security->method('sanitize_filename')->willReturnArgument(0);
        ee()->setMock('security', $security);
    }

    /**
     * Restore the service registry after each dispatch scenario.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ee()->resetMocks();
        parent::tearDown();
    }

    /**
     * Both hooks must receive the same settings regardless of which warms the cache.
     *
     * @dataProvider hookSettings
     * @param string $first
     * @param string $second
     * @param mixed $expected
     * @return void
     */
    public function testHookSettings(string $first, string $second, $expected): void
    {
        foreach ([['first', 'second'], ['second', 'first']] as $order) {
            $extensions = $this->runtime($first, $second);
            foreach ($order as $hook) {
                $this->assertSame($expected, $extensions->call($hook)->settings);
            }
        }
    }

    /**
     * Supply legacy and current encodings in each dispatch order.
     *
     * @return array
     */
    public static function hookSettings(): array
    {
        $settings = ['mode' => 'compact'];
        $current = serialize($settings);
        $legacy = serialize($current);

        return [
            'legacy extension adding a new hook' => [$legacy, $current, $current],
            'current extension adding a legacy hook' => [$current, $legacy, $settings],
            'unchanged legacy extension' => [$legacy, $legacy, $current],
            'escaped setting' => [serialize(["Editor\'s"]), serialize(["Editor\'s"]), ["Editor's"]],
            'string' => [serialize('compact'), serialize('compact'), 'compact'],
            'empty' => ['', '', ''],
        ];
    }

    /**
     * A current hook must not hide an older version on another active hook.
     *
     * @return void
     */
    public function testRuntimeMigratesFromOldestActiveVersionOnce(): void
    {
        $settings = serialize(['success' => true]);
        $extensions = $this->runtime($settings, $settings, '1.0');

        $this->assertSame('1.0', $extensions->version_numbers['Runtime_fixture_ext']);
        $this->assertSame('1.0', $extensions->call('second')->updatedFrom);
        $this->assertSame('2.0', $extensions->updated_versions['Runtime_fixture_ext']);
        $this->assertNull($extensions->call('first')->updatedFrom);
    }

    /**
     * An early hook must cover pending migrations on disabled hooks of the same class.
     *
     * @return void
     */
    public function testRuntimeIncludesOlderDisabledHooksWhenMigrating(): void
    {
        $extensions = $this->runtime('', '', '1.5');

        // The initial dispatch query only returns enabled hooks.
        ee()->db->rows[] = ['class' => 'Runtime_fixture_ext', 'enabled' => 'n', 'version' => '1.0'];
        ee()->db->rows[] = ['class' => 'Other_ext', 'enabled' => 'n', 'version' => '0.9'];

        $this->assertSame('1.5', $extensions->version_numbers['Runtime_fixture_ext']);
        $this->assertSame('1.0', $extensions->call('first')->updatedFrom);
        $this->assertSame('2.0', $extensions->updated_versions['Runtime_fixture_ext']);
        $this->assertNull($extensions->call('second')->updatedFrom);
    }

    /**
     * A module may advance hook versions between startup and dispatch.
     *
     * @return void
     */
    public function testRuntimeKeepsEarlierActiveVersionWhenStoredVersionsAdvance(): void
    {
        $extensions = $this->runtime('', '', '1.0');
        ee()->db->setRows([['class' => 'Runtime_fixture_ext', 'enabled' => 'y', 'version' => '2.0']]);

        $this->assertSame('1.0', $extensions->call('first')->updatedFrom);
    }

    /**
     * A declined migration must not be recorded as completed.
     *
     * @return void
     */
    public function testRuntimeDoesNotRecordFailedUpdate(): void
    {
        $settings = serialize(['success' => false]);
        $extensions = $this->runtime($settings, $settings, '1.0', '1.0');

        $this->assertSame('1.0', $extensions->call('first')->updatedFrom);
        $this->assertArrayNotHasKey('Runtime_fixture_ext', $extensions->updated_versions);
    }

    /**
     * Load two enabled hooks for the same extension in query order.
     *
     * @param string $first
     * @param string $second
     * @param string $firstVersion
     * @param string $secondVersion
     * @return \EE_Extensions
     */
    private function runtime(string $first, string $second, string $firstVersion = '2.0', string $secondVersion = '2.0'): \EE_Extensions
    {
        $row = ['class' => 'Runtime_fixture_ext', 'method' => 'inspect', 'priority' => 10, 'enabled' => 'y'];
        ee()->setMock('db', (new \eeDbArMock())->setRows([
            $row + ['extension_id' => 2, 'hook' => 'second', 'settings' => $second, 'version' => $secondVersion],
            $row + ['extension_id' => 1, 'hook' => 'first', 'settings' => $first, 'version' => $firstVersion],
        ]));

        return new \EE_Extensions();
    }
}

}
