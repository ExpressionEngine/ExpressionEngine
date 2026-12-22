<?php

namespace ExpressionEngine\Tests\Installer\Updates;

use ExpressionEngine\Updater\Library\Filesystem\Filesystem;
use ExpressionEngine\Updater\Service\Updater\DatabaseUpdater;
use ExpressionEngine\Updater\Version_7_6_1\Updater;
use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class Version761Test extends TestCase
{
    protected function setUp(): void
    {
        require_once SYSPATH . 'ee/installer/updates/ud_7_06_01.php';
        require_once BASEPATH . 'libraries/Progress.php';
    }

    protected function tearDown(): void
    {
        ee()->resetMocks();
    }

    public function testUpgradeFrom760AllowsNullOnLegacyTextColumnsInSingleAlter()
    {
        $columns = [
            ['Field' => 'entry_id', 'Type' => 'int(10) unsigned', 'Collation' => null, 'Null' => 'NO', 'Default' => null],
            ['Field' => 'site_id', 'Type' => 'int(4) unsigned', 'Collation' => null, 'Null' => 'NO', 'Default' => '1'],
            ['Field' => 'channel_id', 'Type' => 'int(4) unsigned', 'Collation' => null, 'Null' => 'NO', 'Default' => null],
            ['Field' => 'field_id_4', 'Type' => 'text', 'Collation' => 'utf8mb4_unicode_ci', 'Null' => 'YES', 'Default' => null],
            ['Field' => 'field_id_25', 'Type' => 'text', 'Collation' => 'utf8mb4_unicode_ci', 'Null' => 'NO', 'Default' => null],
            ['Field' => 'field_ft_25', 'Type' => 'tinytext', 'Collation' => 'utf8mb4_unicode_ci', 'Null' => 'NO', 'Default' => null],
            ['Field' => 'field_id_26', 'Type' => 'mediumtext', 'Collation' => 'utf8_general_ci', 'Null' => 'NO', 'Default' => null],
            ['Field' => 'field_id_27', 'Type' => 'longtext', 'Collation' => null, 'Null' => 'NO', 'Default' => null],
            ['Field' => 'field_id_28', 'Type' => 'text', 'Collation' => 'utf8mb4_unicode_ci', 'Null' => 'NO', 'Default' => ''],
            ['Field' => 'field_id_29', 'Type' => 'tinyint(1)', 'Collation' => null, 'Null' => 'NO', 'Default' => '0'],
            ['Field' => 'field_id_30', 'Type' => 'varchar(255)', 'Collation' => 'utf8mb4_unicode_ci', 'Null' => 'NO', 'Default' => null],
            ['Field' => 'field_dt_31', 'Type' => 'varchar(50)', 'Collation' => 'utf8mb4_unicode_ci', 'Null' => 'NO', 'Default' => null],
        ];

        $queries = [];
        $db = $this->getMockBuilder(\eeDbArMock::class)
            ->onlyMethods(['query'])
            ->addMethods(['table_exists', 'dbprefix'])
            ->getMock();
        $db->expects($this->once())->method('table_exists')->with('channel_data')->willReturn(true);
        $db->expects($this->once())->method('dbprefix')->with('channel_data')->willReturn('custom_channel_data');
        $db->expects($this->exactly(2))
            ->method('query')
            ->willReturnCallback(function ($sql) use (&$queries, $columns) {
                $queries[] = $sql;
                if (count($queries) === 1) {
                    return new \eeDbResultMock($columns);
                }

                return true;
            });
        ee()->setMock('db', $db);

        $updater = new DatabaseUpdater('7.6.0', new Filesystem());
        $this->assertTrue($updater->hasUpdatesToRun());
        $this->assertSame(['runUpdateFile[ud_7_06_01.php]'], $updater->steps);
        $updater->runUpdateFile('ud_7_06_01.php');

        $this->assertSame([
            'SHOW FULL COLUMNS FROM `custom_channel_data`',
            'ALTER TABLE `custom_channel_data` '
                . 'MODIFY COLUMN `field_id_25` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL, '
                . 'MODIFY COLUMN `field_ft_25` tinytext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL, '
                . 'MODIFY COLUMN `field_id_26` mediumtext CHARACTER SET utf8 COLLATE utf8_general_ci NULL, '
                . 'MODIFY COLUMN `field_id_27` longtext NULL',
        ], $queries);
    }

    public function testSkipsAlterWhenNoLegacyNotNullTextColumnsExist()
    {
        $columns = [
            ['Field' => 'entry_id', 'Type' => 'int(10) unsigned', 'Collation' => null, 'Null' => 'NO', 'Default' => null],
            ['Field' => 'site_id', 'Type' => 'int(4) unsigned', 'Collation' => null, 'Null' => 'NO', 'Default' => '1'],
            ['Field' => 'channel_id', 'Type' => 'int(4) unsigned', 'Collation' => null, 'Null' => 'NO', 'Default' => null],
            ['Field' => 'field_id_4', 'Type' => 'text', 'Collation' => 'utf8mb4_unicode_ci', 'Null' => 'YES', 'Default' => null],
        ];

        $db = $this->getMockBuilder(\eeDbArMock::class)
            ->onlyMethods(['query'])
            ->addMethods(['table_exists', 'dbprefix'])
            ->getMock();
        $db->expects($this->once())->method('table_exists')->with('channel_data')->willReturn(true);
        $db->expects($this->once())->method('dbprefix')->with('channel_data')->willReturn('exp_channel_data');
        $db->expects($this->once())
            ->method('query')
            ->with('SHOW FULL COLUMNS FROM `exp_channel_data`')
            ->willReturn(new \eeDbResultMock($columns));
        ee()->setMock('db', $db);

        $this->assertTrue((new Updater())->do_update());
    }

    public function testSkipsWhenChannelDataTableDoesNotExist()
    {
        $db = $this->getMockBuilder(\eeDbArMock::class)
            ->onlyMethods(['query'])
            ->addMethods(['table_exists', 'dbprefix'])
            ->getMock();
        $db->expects($this->once())->method('table_exists')->with('channel_data')->willReturn(false);
        $db->expects($this->never())->method('dbprefix');
        $db->expects($this->never())->method('query');
        ee()->setMock('db', $db);

        $this->assertTrue((new Updater())->do_update());
    }

    public function testReturnsFalseWhenShowColumnsFails()
    {
        $db = $this->getMockBuilder(\eeDbArMock::class)
            ->onlyMethods(['query'])
            ->addMethods(['table_exists', 'dbprefix'])
            ->getMock();
        $db->expects($this->once())->method('table_exists')->with('channel_data')->willReturn(true);
        $db->expects($this->once())->method('dbprefix')->with('channel_data')->willReturn('exp_channel_data');
        $db->expects($this->once())
            ->method('query')
            ->with('SHOW FULL COLUMNS FROM `exp_channel_data`')
            ->willReturn(false);
        ee()->setMock('db', $db);

        $this->assertFalse((new Updater())->do_update());
    }

    public function testReturnsFalseWhenAlterTableFails()
    {
        $columns = [
            ['Field' => 'field_id_25', 'Type' => 'text', 'Collation' => 'utf8mb4_unicode_ci', 'Null' => 'NO', 'Default' => null],
        ];

        $db = $this->getMockBuilder(\eeDbArMock::class)
            ->onlyMethods(['query'])
            ->addMethods(['table_exists', 'dbprefix'])
            ->getMock();
        $db->expects($this->once())->method('table_exists')->with('channel_data')->willReturn(true);
        $db->expects($this->once())->method('dbprefix')->with('channel_data')->willReturn('exp_channel_data');
        $db->expects($this->exactly(2))
            ->method('query')
            ->willReturnOnConsecutiveCalls(new \eeDbResultMock($columns), false);
        ee()->setMock('db', $db);

        $this->assertFalse((new Updater())->do_update());
    }
}
