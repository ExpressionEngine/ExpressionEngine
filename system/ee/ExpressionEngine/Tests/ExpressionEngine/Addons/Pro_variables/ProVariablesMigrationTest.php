<?php

if (! class_exists('CI_DB_driver')) {
    require_once SYSPATH . 'ee/legacy/database/DB_driver.php';
}
if (! class_exists('CI_DB_active_record')) {
    require_once SYSPATH . 'ee/legacy/database/DB_active_rec.php';
}
if (! class_exists('CI_DB_forge')) {
    require_once SYSPATH . 'ee/legacy/database/DB_forge.php';
}
if (! class_exists('CI_DB_mysqli_forge')) {
    require_once SYSPATH . 'ee/legacy/database/drivers/mysqli/mysqli_forge.php';
}
if (! class_exists('Smartforge')) {
    require_once SYSPATH . 'ee/legacy/libraries/Smartforge.php';
}
if (! class_exists('Pro_variables_upd')) {
    require_once PATH_ADDONS . 'pro_variables/upd.pro_variables.php';
}

use PHPUnit\Framework\TestCase;

class ProVariablesMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite extension is required for this migration fixture.');
        }
    }

    protected function tearDown(): void
    {
        ee()->resetMocks();
    }

    public function testInstallMigratesLowVariables421GridTableOnceAndRecordsVersion503(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->seedPreUpgradeLowVariablesSchema($pdo);

        // Mirror EE7 runtime architecture: ee()->db and ee()->dbforge->db are separate
        // CI_DB_driver instances sharing the same underlying database connection.
        $queryLog = new ProVariablesSqliteQueryLog();
        $facadeDb = new ProVariablesSqliteDbDriver($pdo, $queryLog);
        $forgeDb = new ProVariablesSqliteDbDriver($pdo, $queryLog);
        $forge = new ProVariablesSqliteForge($forgeDb);

        $addonInfo = new class {
            public function getVersion(): string
            {
                return '5.0.3';
            }
        };

        $lowAddon = new class {
            public function isInstalled(): bool
            {
                return true;
            }

            public function getVersion(): string
            {
                return '4.2.1';
            }
        };

        $load = new class extends eeSingletonLoadMock {
            public function add_package_path($path = '', $view_cascade = true)
            {
            }
        };

        $groupModel = new class {
            public function table(): string
            {
                return 'exp_pro_variable_groups';
            }

            public function install(): void
            {
                throw new RuntimeException('Unexpected fresh install of group table during Low Variables migration.');
            }
        };

        $variableModel = new class {
            public function table(): string
            {
                return 'exp_pro_variables';
            }

            public function install(): void
            {
                throw new RuntimeException('Unexpected fresh install of variable table during Low Variables migration.');
            }
        };

        $settings = new class {
            public function get(): array
            {
                return [
                    'enabled_types' => ['low_grid', 'low_textarea'],
                ];
            }
        };

        $filesystem = new class {
            public function isDir($path): bool
            {
                return false;
            }
        };

        $logger = new class {
            public $messages = [];

            public function updater($message, $is_warning = false): void
            {
                $this->messages[] = $message;
            }

            public function developer($message, $update = false, $expires = 0): void
            {
                $this->messages[] = $message;
            }
        };

        ee()->setMock('db', $facadeDb);
        ee()->setMock('dbforge', $forge);
        ee()->setMock('load', $load);
        ee()->setMock('logger', $logger);
        ee()->setMock('smartforge', new Smartforge());
        ee()->setMock('pro_variables_group_model', $groupModel);
        ee()->setMock('pro_variables_variable_model', $variableModel);
        ee()->setMock('pro_variables_settings', $settings);
        ee()->setMock('Filesystem', $filesystem);
        ee()->setMock('App', new class ($addonInfo) {
            private $info;

            public function __construct($info)
            {
                $this->info = $info;
            }

            public function get(string $package)
            {
                return $this->info;
            }
        });
        ee()->setMock('Addon', new class ($lowAddon) {
            private $lowAddon;

            public function __construct($lowAddon)
            {
                $this->lowAddon = $lowAddon;
            }

            public function get(string $package)
            {
                return $package === 'low_variables' ? $this->lowAddon : null;
            }
        });

        $upd = new Pro_variables_upd();
        $result = $upd->install();

        $this->assertTrue($result);

        // Verify the Grid backing table was renamed exactly once.
        $gridRenames = array_values(array_filter($queryLog->queries, static function (string $sql): bool {
            return stripos($sql, 'RENAME TO') !== false
                && stripos($sql, 'low_variables_grid_field_7') !== false;
        }));
        $this->assertCount(1, $gridRenames, 'Expected exactly one Grid table rename query.');

        // Verify the old Grid table is gone and the Pro Variables Grid table retains the sample row.
        $this->assertFalse($facadeDb->table_exists('low_variables_grid_field_7'));
        $this->assertTrue($facadeDb->table_exists('pro_variables_grid_field_7'));

        $gridRows = $pdo->query('SELECT row_id, entry_id, col_id_1 FROM exp_pro_variables_grid_field_7')->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(1, $gridRows);
        $this->assertSame(1, (int) $gridRows[0]['row_id']);
        $this->assertSame(7, (int) $gridRows[0]['entry_id']);
        $this->assertSame('Retained sample value', $gridRows[0]['col_id_1']);

        $this->assertSame(
            'Default',
            $pdo->query('SELECT group_label FROM exp_pro_variable_groups WHERE group_id = 1')->fetchColumn()
        );

        // Verify Pro Variables variable type, grid columns, content type, and 5.0.3 versions.
        $this->assertSame(
            'pro_grid',
            $pdo->query('SELECT variable_type FROM exp_pro_variables WHERE variable_id = 7')->fetchColumn()
        );
        $this->assertSame(
            'pro_variables',
            $pdo->query('SELECT content_type FROM exp_grid_columns WHERE col_id = 1')->fetchColumn()
        );
        $this->assertSame(
            'pro_variables',
            $pdo->query('SELECT name FROM exp_content_types WHERE content_type_id = 1')->fetchColumn()
        );
        $this->assertSame(
            '5.0.3',
            $pdo->query("SELECT module_version FROM exp_modules WHERE module_name = 'Pro_variables'")->fetchColumn()
        );
        $this->assertSame(
            '5.0.3',
            $pdo->query("SELECT version FROM exp_extensions WHERE class = 'Pro_variables_ext'")->fetchColumn()
        );
        $this->assertSame(
            '5.0.3',
            $pdo->query("SELECT version FROM exp_fieldtypes WHERE name = 'pro_variables'")->fetchColumn()
        );
    }

    private function seedPreUpgradeLowVariablesSchema(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE exp_modules (module_id INTEGER PRIMARY KEY, module_name TEXT, module_version TEXT, has_cp_backend TEXT)');
        $pdo->exec("INSERT INTO exp_modules (module_id, module_name, module_version, has_cp_backend) VALUES (1, 'Low_variables', '4.2.1', 'y')");

        $pdo->exec('CREATE TABLE exp_actions (action_id INTEGER PRIMARY KEY, class TEXT, method TEXT)');
        $pdo->exec("INSERT INTO exp_actions (action_id, class, method) VALUES (1, 'Low_variables', 'sync')");

        $pdo->exec('CREATE TABLE exp_extensions (extension_id INTEGER PRIMARY KEY, class TEXT, method TEXT, hook TEXT, settings TEXT, priority INTEGER, version TEXT, enabled TEXT)');
        $settings = serialize(['enabled_types' => ['low_grid', 'low_textarea']]);
        $stmt = $pdo->prepare("INSERT INTO exp_extensions (extension_id, class, method, hook, settings, priority, version, enabled) VALUES (1, 'Low_variables_ext', 'sessions_end', 'sessions_end', ?, 2, '4.2.1', 'y')");
        $stmt->execute([$settings]);

        $pdo->exec('CREATE TABLE exp_fieldtypes (fieldtype_id INTEGER PRIMARY KEY, name TEXT, version TEXT)');
        $pdo->exec("INSERT INTO exp_fieldtypes (fieldtype_id, name, version) VALUES (1, 'low_variables', '4.2.1')");

        $pdo->exec('CREATE TABLE exp_channel_fields (field_id INTEGER PRIMARY KEY, field_type TEXT)');
        $pdo->exec("INSERT INTO exp_channel_fields (field_id, field_type) VALUES (1, 'low_variables')");

        $pdo->exec('CREATE TABLE exp_content_types (content_type_id INTEGER PRIMARY KEY, name TEXT)');
        $pdo->exec("INSERT INTO exp_content_types (content_type_id, name) VALUES (1, 'low_variables')");

        $pdo->exec('CREATE TABLE exp_grid_columns (col_id INTEGER PRIMARY KEY, field_id INTEGER, content_type TEXT, col_name TEXT)');
        $pdo->exec("INSERT INTO exp_grid_columns (col_id, field_id, content_type, col_name) VALUES (1, 7, 'low_variables', 'headline')");

        $pdo->exec('CREATE TABLE exp_low_variable_groups (group_id INTEGER PRIMARY KEY, site_id INTEGER, group_label TEXT)');
        $pdo->exec("INSERT INTO exp_low_variable_groups (group_id, site_id, group_label) VALUES (1, 1, 'Default')");

        $pdo->exec('CREATE TABLE exp_low_variables (variable_id INTEGER PRIMARY KEY, group_id INTEGER, variable_type TEXT)');
        $pdo->exec("INSERT INTO exp_low_variables (variable_id, group_id, variable_type) VALUES (7, 1, 'low_grid')");

        $pdo->exec('CREATE TABLE exp_low_variables_grid_field_7 (row_id INTEGER PRIMARY KEY, entry_id INTEGER, col_id_1 TEXT)');
        $pdo->exec("INSERT INTO exp_low_variables_grid_field_7 (row_id, entry_id, col_id_1) VALUES (1, 7, 'Retained sample value')");
    }
}

class ProVariablesSqliteQueryLog
{
    public $queries = [];
}

class ProVariablesSqliteForge extends CI_DB_mysqli_forge
{
    public function __construct($db)
    {
        $this->db = $db;
    }
}

class ProVariablesSqliteDbDriver extends CI_DB_active_record
{
    public $dbprefix = 'exp_';
    private $pdo;
    private $log;

    public function __construct(PDO $pdo, ProVariablesSqliteQueryLog $log)
    {
        parent::__construct(['dbprefix' => 'exp_']);
        $this->pdo = $pdo;
        $this->log = $log;
    }

    public function escape_str($str, $like = false)
    {
        if (is_array($str)) {
            foreach ($str as $key => $val) {
                $str[$key] = $this->escape_str($val, $like);
            }

            return $str;
        }

        return str_replace("'", "''", (string) $str);
    }

    public function _list_tables($prefix_limit = false)
    {
        return "SELECT name AS TABLE_NAME FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'";
    }

    protected function _from_tables($tables)
    {
        if (! is_array($tables)) {
            $tables = [$tables];
        }

        return implode(', ', $tables);
    }

    protected function _update($table, $values, $where, $orderby = [], $limit = false)
    {
        $valstr = [];
        foreach ($values as $key => $val) {
            $valstr[] = $key . ' = ' . $val;
        }

        $sql = 'UPDATE ' . $table . ' SET ' . implode(', ', $valstr);

        if ($where != '' && count($where) >= 1) {
            $sql .= ' WHERE ' . implode(' ', $where);
        }

        if (count($orderby) >= 1) {
            $sql .= ' ORDER BY ' . implode(', ', $orderby);
        }

        if ($limit) {
            $sql .= ' LIMIT ' . $limit;
        }

        return $sql;
    }

    public function query($sql, $binds = false, $return_object = true)
    {
        if ($binds !== false) {
            $sql = $this->compile_binds($sql, $binds);
        }

        $this->log->queries[] = $sql;
        $this->last_query = $sql;
        $this->query_count++;

        if ($this->is_write_type($sql)) {
            $this->pdo->exec($sql);

            return true;
        }

        $stmt = $this->pdo->query($sql);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return new class ($rows) {
            private $rows;

            public function __construct(array $rows)
            {
                $this->rows = $rows;
            }

            public function num_rows(): int
            {
                return count($this->rows);
            }

            public function result_array(): array
            {
                return $this->rows;
            }
        };
    }
}
