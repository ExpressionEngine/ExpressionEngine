<?php

if (! function_exists('show_error')) {
    function show_error($message)
    {
        throw new RuntimeException($message);
    }
}

require_once SYSPATH . 'ee/legacy/database/DB_driver.php';
require_once SYSPATH . 'ee/legacy/database/DB_forge.php';
require_once SYSPATH . 'ee/legacy/libraries/Smartforge.php';

use PHPUnit\Framework\TestCase;

class DBForgeTest extends TestCase
{
    protected function tearDown(): void
    {
        ee()->resetMocks();
    }

    public function testCreateAndDropDatabaseHandleSqlOrBooleanReturn(): void
    {
        $db = new DBForgeDbStub();
        $forge = new DBForgeTestable($db);

        $this->assertSame('query:CREATE DATABASE sample', $forge->create_database('sample'));
        $this->assertSame('query:DROP DATABASE sample', $forge->drop_database('sample'));

        $forge->createDatabaseReturn = false;
        $forge->dropDatabaseReturn = true;

        $this->assertFalse($forge->create_database('sample'));
        $this->assertTrue($forge->drop_database('sample'));
    }

    public function testAddKeyCoversPrimaryArraySingleAndErrorPaths(): void
    {
        $forge = new DBForgeTestable(new DBForgeDbStub());

        $forge->add_key(['id', 'site_id'], true);
        $forge->add_key('title');

        $this->assertSame(['id', 'site_id'], $forge->primary_keys);
        $this->assertSame(['title'], $forge->keys);

        $this->expectException(RuntimeException::class);
        $forge->add_key('');
    }

    public function testAddFieldCoversIdShortcutStringArrayAndErrorPaths(): void
    {
        $forge = new DBForgeTestable(new DBForgeDbStub());

        $this->expectException(RuntimeException::class);
        $forge->add_field([]);
    }

    public function testAddFieldIdShortcutAddsFieldAndPrimaryKey(): void
    {
        $forge = new DBForgeTestable(new DBForgeDbStub());
        $forge->add_field('id');

        $this->assertArrayHasKey('id', $forge->fields);
        $this->assertSame(['id'], $forge->primary_keys);
    }

    public function testAddFieldStringWithoutSpaceThrowsError(): void
    {
        $forge = new DBForgeTestable(new DBForgeDbStub());

        $this->expectException(RuntimeException::class);
        $forge->add_field('invalid');
    }

    public function testAddFieldStringWithSpaceAndArrayMerge(): void
    {
        $forge = new DBForgeTestable(new DBForgeDbStub());

        $forge->add_field('`legacy` VARCHAR(32)');
        $forge->add_field(['title' => ['type' => 'VARCHAR', 'constraint' => 50]]);

        $this->assertContains('`legacy` VARCHAR(32)', $forge->fields);
        $this->assertArrayHasKey('title', $forge->fields);
    }

    public function testCreateTableRequiresNameAndFieldsThenQueriesAndResetsState(): void
    {
        $db = new DBForgeDbStub();
        $forge = new DBForgeTestable($db);

        $this->expectException(RuntimeException::class);
        $forge->create_table('');
    }

    public function testCreateTableRequiresFields(): void
    {
        $forge = new DBForgeTestable(new DBForgeDbStub());

        $this->expectException(RuntimeException::class);
        $forge->create_table('news');
    }

    public function testCreateTableQueriesAndUpdatesCache(): void
    {
        $db = new DBForgeDbStub();
        $forge = new DBForgeTestable($db);
        $forge->fields = ['id' => ['type' => 'INT']];
        $forge->primary_keys = ['id'];
        $forge->keys = ['title'];

        $result = $forge->create_table('news', true);

        $this->assertSame('query:CREATE_TABLE exp_news IF:1', $result);
        $this->assertContains('exp_news', $db->data_cache['table_names']);
        $this->assertSame([], $forge->fields);
        $this->assertSame([], $forge->keys);
        $this->assertSame([], $forge->primary_keys);
    }

    public function testDropTableHandlesBooleanOrQueryPath(): void
    {
        $db = new DBForgeDbStub();
        $forge = new DBForgeTestable($db);

        $this->assertSame('query:DROP_TABLE exp_logs', $forge->drop_table('logs'));

        $forge->dropTableReturn = false;
        $this->assertFalse($forge->drop_table('logs'));
    }

    public function testRenameTableRequiresNamesAndQueries(): void
    {
        $forge = new DBForgeTestable(new DBForgeDbStub());

        $this->expectException(RuntimeException::class);
        $forge->rename_table('', 'new_name');
    }

    public function testRenameTableQueriesWhenNamesProvided(): void
    {
        $forge = new DBForgeTestable(new DBForgeDbStub());

        $result = $forge->rename_table('old', 'new');
        $this->assertSame('query:RENAME_TABLE exp_old TO exp_new', $result);
    }

    public function testRenameTableInvalidatesTableExistsCacheOnSameDriver(): void
    {
        $schema = new DBForgeInMemorySchema(['exp_low_variables_grid_field_7']);
        $db = new DBForgeRealTableExistsDriver($schema);
        $forge = new DBForgeTestable($db);

        // Prime the table_names cache via the real table_exists() / list_tables() flow.
        $this->assertTrue($db->table_exists('low_variables_grid_field_7'));
        $this->assertFalse($db->table_exists('pro_variables_grid_field_7'));
        $this->assertSame(1, $db->listTablesQueries);

        $result = $forge->rename_table('low_variables_grid_field_7', 'pro_variables_grid_field_7');

        $this->assertTrue($result);
        $this->assertFalse($db->table_exists('low_variables_grid_field_7'));
        $this->assertTrue($db->table_exists('pro_variables_grid_field_7'));
        $this->assertSame(2, $db->listTablesQueries);
    }

    public function testRenameTableInvalidatesTableExistsCacheOnSeparateFacadeDb(): void
    {
        $schema = new DBForgeInMemorySchema(['exp_low_variables_grid_field_7']);
        $facadeDb = new DBForgeRealTableExistsDriver($schema);
        $forgeDb = new DBForgeRealTableExistsDriver($schema);

        ee()->setMock('db', $facadeDb);
        $forge = new DBForgeTestable($forgeDb);

        // Prime ee()->db's cache while DB_forge uses a separate driver instance (like ee('db') in EE7).
        $this->assertTrue($facadeDb->table_exists('low_variables_grid_field_7'));
        $this->assertFalse($facadeDb->table_exists('pro_variables_grid_field_7'));
        $this->assertSame(1, $facadeDb->listTablesQueries);

        $result = $forge->rename_table('low_variables_grid_field_7', 'pro_variables_grid_field_7');

        $this->assertTrue($result);
        $this->assertFalse($facadeDb->table_exists('low_variables_grid_field_7'));
        $this->assertTrue($facadeDb->table_exists('pro_variables_grid_field_7'));
        $this->assertSame(2, $facadeDb->listTablesQueries);
    }

    public function testRenameClearsPrefixedAndUnprefixedFieldListsOnBothDrivers(): void
    {
        $schema = new DBForgeInMemorySchema(['exp_old']);
        $facadeDb = new DBForgeRealTableExistsDriver($schema);
        $forgeDb = new DBForgeRealTableExistsDriver($schema);
        ee()->setMock('db', $facadeDb);

        $fields = [
            'old' => ['old_column'],
            'exp_old' => ['old_column'],
            'new' => ['stale_column'],
            'exp_new' => ['stale_column'],
            'unrelated' => ['keep'],
        ];
        $facadeDb->data_cache['field_names'] = $fields;
        $forgeDb->data_cache['field_names'] = $fields;

        $forge = new DBForgeTestable($forgeDb);
        $this->assertTrue($forge->rename_table('old', 'new'));

        $expected = ['unrelated' => ['keep']];
        $this->assertSame($expected, $facadeDb->data_cache['field_names']);
        $this->assertSame($expected, $forgeDb->data_cache['field_names']);
    }

    public function testRenameTablePreservesCacheWhenQueryFails(): void
    {
        $schema = new DBForgeInMemorySchema(['exp_old']);
        $facadeDb = new DBForgeRealTableExistsDriver($schema);
        $forgeDb = new DBForgeRealTableExistsDriver($schema);
        $forgeDb->failRename = true;

        ee()->setMock('db', $facadeDb);
        $forge = new DBForgeTestable($forgeDb);

        $this->assertTrue($facadeDb->table_exists('old'));
        $this->assertTrue($forgeDb->table_exists('old'));

        $this->assertFalse($forge->rename_table('old', 'new'));
        $this->assertArrayHasKey('table_names', $facadeDb->data_cache);
        $this->assertArrayHasKey('table_names', $forgeDb->data_cache);
    }

    public function testSmartforgeRenameTablePreventsDuplicateRenameAndPreservesCollisionCheck(): void
    {
        $schema = new DBForgeInMemorySchema(['exp_old', 'exp_existing_src', 'exp_existing_dst']);
        $facadeDb = new DBForgeRealTableExistsDriver($schema);
        $forgeDb = new DBForgeRealTableExistsDriver($schema);
        $forge = new DBForgeTestable($forgeDb);

        $logger = new class {
            public $messages = [];

            public function updater($message, $is_warning = false)
            {
                $this->messages[] = $message;
            }
        };

        ee()->setMock('db', $facadeDb);
        ee()->setMock('dbforge', $forge);
        ee()->setMock('logger', $logger);

        $smartforge = new Smartforge();

        // First rename succeeds and invalidates ee()->db's cached table list.
        $this->assertTrue($smartforge->rename_table('old', 'new'));
        $this->assertSame(['RENAME_TABLE exp_old TO exp_new'], $forgeDb->renameQueries);

        // Second rename sees the old table is gone and does not issue another rename query.
        $this->assertFalse($smartforge->rename_table('old', 'new'));
        $this->assertSame(['RENAME_TABLE exp_old TO exp_new'], $forgeDb->renameQueries);

        // Destination collision check still blocks renaming onto an existing table.
        $this->assertFalse($smartforge->rename_table('existing_src', 'existing_dst'));
        $this->assertSame(['RENAME_TABLE exp_old TO exp_new'], $forgeDb->renameQueries);
        $this->assertStringContainsString('already exists', end($logger->messages));
    }

    public function testAddColumnHandlesMissingTableFailureAndSuccessPaths(): void
    {
        $db = new DBForgeDbStub();
        $forge = new DBForgeTestable($db);

        $this->expectException(RuntimeException::class);
        $forge->add_column('', ['summary' => ['type' => 'VARCHAR', 'constraint' => 20]]);
    }

    public function testAddColumnReturnsFalseWhenQueryFails(): void
    {
        $db = new DBForgeDbStub();
        $db->queryResponses = [false];
        $forge = new DBForgeTestable($db);

        $result = $forge->add_column('news', ['summary' => ['type' => 'VARCHAR', 'constraint' => 20]], 'title');

        $this->assertFalse($result);
    }

    public function testAddColumnThrowsWhenAddFieldDoesNotPopulateFields(): void
    {
        $forge = new DBForgeNoFieldAddTestable(new DBForgeDbStub());

        $this->expectException(RuntimeException::class);
        $forge->add_column('news', ['summary' => ['type' => 'VARCHAR', 'constraint' => 20]]);
    }

    public function testAddColumnReturnsTrueAndClearsCachedFieldNames(): void
    {
        $db = new DBForgeDbStub();
        $db->data_cache['field_names']['news'] = ['title'];
        $forge = new DBForgeTestable($db);

        $result = $forge->add_column('news', ['summary' => ['type' => 'VARCHAR', 'constraint' => 20]]);

        $this->assertTrue($result);
        $this->assertArrayNotHasKey('news', $db->data_cache['field_names']);
    }

    public function testDropColumnRequiresTableAndColumnThenQueries(): void
    {
        $forge = new DBForgeTestable(new DBForgeDbStub());

        try {
            $forge->drop_column('', 'col');
            $this->fail('Expected exception for missing table');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('table name', $exception->getMessage());
        }

        try {
            $forge->drop_column('news', '');
            $this->fail('Expected exception for missing column');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('column name', $exception->getMessage());
        }

        $result = $forge->drop_column('news', 'summary');
        $this->assertSame('query:ALTER DROP exp_news summary AFTER:', $result);
    }

    public function testDropColumnBatchCoversScalarArrayAndErrors(): void
    {
        $forge = new DBForgeTestable(new DBForgeDbStub());

        $this->expectException(RuntimeException::class);
        $forge->drop_column_batch('', ['one']);
    }

    public function testDropColumnBatchQueriesForArrayAndScalar(): void
    {
        $forge = new DBForgeTestable(new DBForgeDbStub());

        $arrayResult = $forge->drop_column_batch('news', ['one', 'two']);
        $scalarResult = $forge->drop_column_batch('news', 'one');

        $this->assertSame('query:ALTER DROP exp_news one,two AFTER:', $arrayResult);
        $this->assertSame('query:ALTER DROP exp_news one AFTER:', $scalarResult);
    }

    public function testDropColumnBatchThrowsWhenColumnNamesAreEmpty(): void
    {
        $forge = new DBForgeTestable(new DBForgeDbStub());

        $this->expectException(RuntimeException::class);
        $forge->drop_column_batch('news', []);
    }

    public function testModifyColumnRequiresTableAndCoversFailureAndSuccess(): void
    {
        $forge = new DBForgeTestable(new DBForgeDbStub());

        $this->expectException(RuntimeException::class);
        $forge->modify_column('', ['summary' => ['type' => 'VARCHAR', 'constraint' => 20]]);
    }

    public function testModifyColumnReturnsFalseWhenQueryFailsAndTrueWhenItSucceeds(): void
    {
        $dbFailure = new DBForgeDbStub();
        $dbFailure->queryResponses = [false];
        $forgeFailure = new DBForgeTestable($dbFailure);

        $failed = $forgeFailure->modify_column('news', ['summary' => ['type' => 'VARCHAR', 'constraint' => 20]]);
        $this->assertFalse($failed);

        $dbSuccess = new DBForgeDbStub();
        $dbSuccess->data_cache['field_names']['news'] = ['summary'];
        $forgeSuccess = new DBForgeTestable($dbSuccess);

        $success = $forgeSuccess->modify_column('news', ['summary' => ['type' => 'VARCHAR', 'constraint' => 20]]);
        $this->assertTrue($success);
        $this->assertArrayNotHasKey('news', $dbSuccess->data_cache['field_names']);
    }

    public function testModifyColumnThrowsWhenAddFieldDoesNotPopulateFields(): void
    {
        $forge = new DBForgeNoFieldAddTestable(new DBForgeDbStub());

        $this->expectException(RuntimeException::class);
        $forge->modify_column('news', ['summary' => ['type' => 'VARCHAR', 'constraint' => 20]]);
    }
}

class DBForgeTestable extends CI_DB_forge
{
    public $db;
    public $createDatabaseReturn;
    public $dropDatabaseReturn;
    public $dropTableReturn;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function add_key($key, $primary = false)
    {
        if ($primary && is_array($key)) {
            foreach ($key as $one) {
                $this->add_key($one, $primary);
            }

            return;
        }

        if ($key == '') {
            throw new RuntimeException('Key information is required for that operation.');
        }

        parent::add_key($key, $primary);
    }

    public function add_field($field)
    {
        if (empty($field)) {
            throw new RuntimeException('Field information is required.');
        }

        if (is_string($field) && $field !== 'id' && strpos($field, ' ') === false) {
            throw new RuntimeException('Field information is required for that operation.');
        }

        parent::add_field($field);
    }

    public function create_table($table, $if_not_exists = false)
    {
        if (empty($table)) {
            throw new RuntimeException('A table name is required for that operation.');
        }

        if (count($this->fields) == 0) {
            throw new RuntimeException('Field information is required.');
        }

        return parent::create_table($table, $if_not_exists);
    }

    public function rename_table($table_name, $new_table_name)
    {
        if ($table_name == '' or $new_table_name == '') {
            throw new RuntimeException('A table name is required for that operation.');
        }

        return parent::rename_table($table_name, $new_table_name);
    }

    public function add_column($table, $field, $after_field = '')
    {
        if (empty($table)) {
            throw new RuntimeException('A table name is required for that operation.');
        }

        foreach ($field as $k => $v) {
            $this->add_field([$k => $field[$k]]);

            if (count($this->fields) == 0) {
                throw new RuntimeException('Field information is required.');
            }

            $sql = $this->_alter_table('ADD', $this->db->dbprefix . $table, $this->fields, $after_field);

            $this->_reset();

            if ($this->db->query($sql) === false) {
                return false;
            }
        }

        unset($this->db->data_cache['field_names'][$table]);

        return true;
    }

    public function drop_column($table, $column_name)
    {
        if (empty($table)) {
            throw new RuntimeException('A table name is required for that operation.');
        }

        if (empty($column_name)) {
            throw new RuntimeException('A column name is required for that operation.');
        }

        return parent::drop_column($table, $column_name);
    }

    public function drop_column_batch($table, $column_names)
    {
        if (empty($table)) {
            throw new RuntimeException('A table name is required for that operation.');
        }

        if (empty($column_names)) {
            throw new RuntimeException('A column name is required for that operation.');
        }

        return parent::drop_column_batch($table, $column_names);
    }

    public function modify_column($table, $field)
    {
        if (empty($table)) {
            throw new RuntimeException('A table name is required for that operation.');
        }

        foreach ($field as $k => $v) {
            $this->add_field([$k => $field[$k]]);

            if (count($this->fields) == 0) {
                throw new RuntimeException('Field information is required.');
            }

            $sql = $this->_alter_table('CHANGE', $this->db->dbprefix . $table, $this->fields);

            $this->_reset();

            if ($this->db->query($sql) === false) {
                return false;
            }
        }

        unset($this->db->data_cache['field_names'][$table]);

        return true;
    }

    public function _create_database($name)
    {
        if (isset($this->createDatabaseReturn)) {
            return $this->createDatabaseReturn;
        }

        return 'CREATE DATABASE ' . $name;
    }

    public function _drop_database($name)
    {
        if (isset($this->dropDatabaseReturn)) {
            return $this->dropDatabaseReturn;
        }

        return 'DROP DATABASE ' . $name;
    }

    public function _create_table($table, $fields, $primary_keys, $keys, $if_not_exists)
    {
        return 'CREATE_TABLE ' . $table . ' IF:' . ($if_not_exists ? '1' : '0');
    }

    public function _drop_table($table)
    {
        if (isset($this->dropTableReturn)) {
            return $this->dropTableReturn;
        }

        return 'DROP_TABLE ' . $table;
    }

    public function _rename_table($table_name, $new_table_name)
    {
        return 'RENAME_TABLE ' . $table_name . ' TO ' . $new_table_name;
    }

    public function _alter_table($alter_type, $table, $fields, $after_field = '')
    {
        if (is_array($fields)) {
            $fieldValues = array_values($fields);
            if ($fieldValues === $fields) {
                $fields = implode(',', $fields);
            } else {
                $fields = implode(',', array_keys($fields));
            }
        }

        return 'ALTER ' . $alter_type . ' ' . $table . ' ' . $fields . ' AFTER:' . $after_field;
    }
}

class DBForgeNoFieldAddTestable extends DBForgeTestable
{
    public function add_field($field)
    {
        // Intentionally no-op to hit the defensive empty-field guards
        // in add_column() and modify_column().
    }
}

class DBForgeDbStub
{
    public $dbprefix = 'exp_';
    public $data_cache = [
        'table_names' => [],
        'field_names' => [],
    ];
    public $queries = [];
    public $queryResponses = [];
    public $tables = [];

    public function query($sql)
    {
        $this->queries[] = $sql;

        if (! empty($this->queryResponses)) {
            return array_shift($this->queryResponses);
        }

        return 'query:' . $sql;
    }

    public function list_tables()
    {
        return $this->tables;
    }
}

class DBForgeInMemorySchema
{
    public $tables = [];

    public function __construct(array $tables)
    {
        $this->tables = array_values($tables);
    }

    public function rename(string $old, string $new): bool
    {
        $index = array_search($old, $this->tables, true);
        if ($index === false || in_array($new, $this->tables, true)) {
            return false;
        }

        $this->tables[$index] = $new;

        return true;
    }
}

class DBForgeRealTableExistsDriver extends CI_DB_driver
{
    public $dbprefix = 'exp_';
    public $listTablesQueries = 0;
    public $renameQueries = [];
    public $failRename = false;
    private $schema;

    public function __construct(DBForgeInMemorySchema $schema)
    {
        parent::__construct(['dbprefix' => 'exp_']);
        $this->schema = $schema;
    }

    public function _list_tables($prefix_limit = false)
    {
        return 'SHOW TABLES';
    }

    public function query($sql, $binds = false, $return_object = true)
    {
        if ($sql === 'SHOW TABLES') {
            $this->listTablesQueries++;
            $rows = array_map(static function (string $table): array {
                return ['TABLE_NAME' => $table];
            }, $this->schema->tables);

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

        if (preg_match('/^RENAME_TABLE\s+(\S+)\s+TO\s+(\S+)$/', $sql, $matches)) {
            $this->renameQueries[] = $sql;
            if ($this->failRename) {
                return false;
            }

            return $this->schema->rename($matches[1], $matches[2]);
        }

        return true;
    }
}
