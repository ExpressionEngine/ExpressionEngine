<?php

use PHPUnit\Framework\TestCase;

require_once PATH_ADDONS . 'moblog/mod.moblog.php';

class MoblogFieldLookupTest extends TestCase
{
    private $db;
    private $config;
    private $moblog;

    /**
     * Create a Moblog instance with isolated database and configuration services.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        ee()->resetMocks();

        $this->db = new MoblogFieldLookupDbMock();
        $this->config = new eeSingletonConfigMock();
        $this->moblog = (new ReflectionClass(Moblog::class))->newInstanceWithoutConstructor();

        ee()->setMock('db', $this->db);
        ee()->setMock('config', $this->config);
    }

    /**
     * Reset the Moblog configuration and release the service doubles.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ee()->resetMocks();

        $this->config->resetConfig();
        parent::tearDown();
    }

    /**
     * Bind the field name for both name and label matching.
     *
     * @return void
     */
    public function testFieldLookupUsesBindsForFieldName()
    {
        $fieldName = 'body field';
        $this->db->result = new stdClass();

        $result = $this->invokeFieldLookup($fieldName);

        $this->assertSame($this->db->result, $result);
        $this->assertCount(1, $this->db->queries);
        $this->assertSame(
            'SELECT field_id FROM exp_channel_fields WHERE (field_name = ? OR field_label = ?) AND field_type = ?',
            $this->db->queries[0]['sql']
        );
        $this->assertStringNotContainsString($fieldName, $this->db->queries[0]['sql']);
        $this->assertSame(array($fieldName, $fieldName, 'textarea'), $this->db->queries[0]['binds']);
    }

    /**
     * Include the bound field group in a scoped field lookup.
     *
     * @return void
     */
    public function testFieldLookupCanConstrainFieldGroup()
    {
        $fieldName = 'summary field';

        $this->invokeFieldLookup($fieldName, 'field_id, field_fmt', '7');

        $this->assertSame(
            'SELECT field_id, field_fmt FROM exp_channel_fields WHERE group_id = ? AND (field_name = ? OR field_label = ?) AND field_type = ?',
            $this->db->queries[0]['sql']
        );
        $this->assertStringNotContainsString($fieldName, $this->db->queries[0]['sql']);
        $this->assertSame(array('7', $fieldName, $fieldName, 'textarea'), $this->db->queries[0]['binds']);
    }

    /**
     * Include other field types when Moblog permits them.
     *
     * @return void
     */
    public function testFieldLookupHonorsAllowNontextareasConfig()
    {
        $fieldName = 'image field';
        $this->config->setItem('moblog_allow_nontextareas', 'y');

        $this->invokeFieldLookup($fieldName);

        $this->assertSame(
            'SELECT field_id FROM exp_channel_fields WHERE (field_name = ? OR field_label = ?)',
            $this->db->queries[0]['sql']
        );
        $this->assertStringNotContainsString($fieldName, $this->db->queries[0]['sql']);
        $this->assertSame(array($fieldName, $fieldName), $this->db->queries[0]['binds']);
    }

    /**
     * Run the Moblog field lookup against the recording database double.
     *
     * @param string $fieldName Field name or label.
     * @param string $select Selected columns.
     * @param int|string|null $groupId Optional field group ID.
     * @return mixed
     * @throws \ReflectionException
     */
    private function invokeFieldLookup($fieldName, $select = 'field_id', $groupId = null)
    {
        $method = new ReflectionMethod($this->moblog, 'getFieldByNameOrLabel');
        $method->setAccessible(true);

        return $method->invoke($this->moblog, $fieldName, $select, $groupId);
    }
}

class MoblogFieldLookupDbMock
{
    public $queries = array();
    public $result;

    /**
     * Prefix the table name for the Moblog query.
     *
     * @param string $table Table name.
     * @return string
     */
    public function dbprefix($table)
    {
        return 'exp_' . $table;
    }

    /**
     * Record the SQL and bindings and return the simulated result.
     *
     * @param string $sql Query text.
     * @param array|false $binds Parameter bindings.
     * @return mixed
     */
    public function query($sql, $binds = false)
    {
        $this->queries[] = array(
            'sql' => $sql,
            'binds' => $binds
        );

        return $this->result;
    }
}
