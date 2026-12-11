<?php

use PHPUnit\Framework\TestCase;

require_once SYSPATH . 'ee/ExpressionEngine/Boot/boot.common.php';
require_once PATH_ADDONS . 'member/mod.member.php';

class MemberIgnoreListTemplateMock
{
    public $tagdata = '{ignore_member_id}:{ignore_screen_name}';
    public $var_single = array(
        'ignore_member_id' => 'ignore_member_id',
        'ignore_screen_name' => 'ignore_screen_name',
    );
    public $noResultsCalls = 0;

    private $params;

    /**
     * Set the parameters for the ignore-list tag.
     *
     * @param array $params Template tag parameters.
     * @return void
     */
    public function __construct(array $params = array())
    {
        $this->params = $params;
    }

    /**
     * Read a tag parameter from the test template.
     *
     * @param string $key Key to retrieve.
     * @param mixed $default Fallback value.
     * @return mixed
     */
    public function fetch_param($key, $default = false)
    {
        return array_key_exists($key, $this->params) ? $this->params[$key] : $default;
    }

    /**
     * Record a no-results response and return its marker.
     *
     * @return string
     */
    public function no_results()
    {
        $this->noResultsCalls++;

        return 'NO_RESULTS';
    }

    /**
     * Substitute one template variable in the tag data.
     *
     * @param string $key Key to retrieve.
     * @param mixed $value Column or template value.
     * @param string $tagdata Template source.
     * @return string
     */
    public function swap_var_single($key, $value, $tagdata)
    {
        return str_replace('{' . $key . '}', $value, $tagdata);
    }
}

class MemberIgnoreListSessionMock
{
    private $userdata;

    /**
     * Set the member session data used by the ignore list.
     *
     * @param array $userdata Session values keyed by name.
     * @return void
     */
    public function __construct(array $userdata = array())
    {
        $this->userdata = $userdata;
    }

    /**
     * Return the requested session value or its fallback.
     *
     * @param string $key Key to retrieve.
     * @param mixed $default Fallback value.
     * @return mixed
     */
    public function userdata($key, $default = false)
    {
        return array_key_exists($key, $this->userdata) ? $this->userdata[$key] : $default;
    }
}

class MemberIgnoreListFunctionsMock
{
    /**
     * Pass through the template value used in the assertion.
     *
     * @param mixed $value Column or template value.
     * @return mixed
     */
    public function encode_ee_tags($value)
    {
        return $value;
    }
}

class MemberIgnoreListQueryResultMock
{
    private $rows;

    /**
     * Store rows to return from an ignore-list query.
     *
     * @param array $rows Result rows indexed by column.
     * @return void
     */
    public function __construct(array $rows = array())
    {
        $this->rows = $rows;
    }

    /**
     * Count the rows in the simulated result.
     *
     * @return int
     */
    public function num_rows()
    {
        return count($this->rows);
    }

    /**
     * Read a column from the first result row.
     *
     * @param string $field Column name.
     * @return mixed
     */
    public function row($field)
    {
        return isset($this->rows[0][$field]) ? $this->rows[0][$field] : null;
    }

    /**
     * Return the query result as an array of rows.
     *
     * @return array
     */
    public function result_array()
    {
        return $this->rows;
    }
}

class MemberIgnoreListDbMock
{
    public $queries = array();
    public $selects = array();
    public $wheres = array();
    public $froms = array();
    public $joins = array();
    public $whereIns = array();
    public $gets = array();

    private $queuedResults;

    /**
     * Queue results for the member and ignore-list lookups.
     *
     * @param array $queuedResults Query results in execution order.
     * @return void
     */
    public function __construct(array $queuedResults = array())
    {
        $this->queuedResults = $queuedResults;
    }

    /**
     * Record the SQL and bindings and return the simulated result.
     *
     * @param string $sql Query text.
     * @param array|false $binds Parameter bindings.
     * @return MemberIgnoreListQueryResultMock
     */
    public function query($sql, $binds = false)
    {
        $this->queries[] = array(
            'sql' => $sql,
            'binds' => $binds,
        );

        return new MemberIgnoreListQueryResultMock();
    }

    /**
     * Record the columns selected by the query builder.
     *
     * @param array|string $columns Columns to select.
     * @param bool|null $escape Whether to escape column names.
     * @return $this
     */
    public function select($columns = '*', $escape = null)
    {
        $this->selects[] = array(
            'columns' => $columns,
            'escape' => $escape,
        );

        return $this;
    }

    /**
     * Record the comparison applied to the query.
     *
     * @param string $field Column name.
     * @param mixed $value Column or template value.
     * @return $this
     */
    public function where($field, $value = null)
    {
        $this->wheres[] = array(
            'field' => $field,
            'value' => $value,
        );

        return $this;
    }

    /**
     * Record the source table.
     *
     * @param string $table Table name.
     * @return $this
     */
    public function from($table)
    {
        $this->froms[] = $table;

        return $this;
    }

    /**
     * Record a join and its condition.
     *
     * @param string $table Table name.
     * @param string $condition Join condition.
     * @param string $type Join type.
     * @param string $alias Table alias.
     * @return $this
     */
    public function join($table, $condition, $type = '', $alias = '')
    {
        $this->joins[] = array(
            'table' => $table,
            'condition' => $condition,
            'type' => $type,
            'alias' => $alias,
        );

        return $this;
    }

    /**
     * Record the identifiers passed to the query filter.
     *
     * @param string $field Column name.
     * @param array $values Permitted column values.
     * @param bool $binary Whether to compare binary values.
     * @return $this
     */
    public function where_in($field, $values, $binary = false)
    {
        $this->whereIns[] = array(
            'field' => $field,
            'values' => $values,
            'binary' => $binary,
        );

        return $this;
    }

    /**
     * Record the table lookup and return the test result.
     *
     * @param string|null $table Table name.
     * @param int|null $limit Maximum number of rows.
     * @param int|null $offset Starting row.
     * @return MemberIgnoreListQueryResultMock
     */
    public function get($table = null, $limit = null, $offset = null)
    {
        $this->gets[] = array(
            'table' => $table,
            'limit' => $limit,
            'offset' => $offset,
        );

        return array_shift($this->queuedResults) ?: new MemberIgnoreListQueryResultMock();
    }
}

class MemberIgnoreListTest extends TestCase
{
    /**
     * Register the member template formatting double.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (function_exists('ee') && method_exists(ee(), 'resetMocks')) {
            ee()->resetMocks();
        }

        ee()->setMock('functions', new MemberIgnoreListFunctionsMock());
    }

    /**
     * Release the service doubles registered by this test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if (function_exists('ee') && method_exists(ee(), 'resetMocks')) {
            ee()->resetMocks();
        }
    }

    /**
     * Return the no-results template for an invalid member identifier.
     *
     * @return void
     */
    public function testRejectsInvalidTemplateMemberIdBeforeQuerying()
    {
        $template = new MemberIgnoreListTemplateMock(array(
            'member_id' => "1-invalid",
        ));
        $db = new MemberIgnoreListDbMock();

        ee()->setMock('TMPL', $template);
        ee()->setMock('db', $db);
        ee()->setMock('session', new MemberIgnoreListSessionMock());

        $this->assertSame('NO_RESULTS', $this->makeMember()->ignore_list());
        $this->assertSame(1, $template->noResultsCalls);
        $this->assertSame(array(), $db->queries);
        $this->assertSame(array(), $db->gets);
    }

    /**
     * Filter stored ignore-list values to distinct positive member IDs.
     *
     * @return void
     */
    public function testStoredIgnoreListIdsAreNormalizedBeforeWhereIn()
    {
        $template = new MemberIgnoreListTemplateMock(array(
            'member_id' => '42',
        ));
        $db = new MemberIgnoreListDbMock(array(
            new MemberIgnoreListQueryResultMock(array(
                array('ignore_list' => "7|bad|8-invalid|0|-2|9|7"),
            )),
            new MemberIgnoreListQueryResultMock(),
        ));

        ee()->setMock('TMPL', $template);
        ee()->setMock('db', $db);
        ee()->setMock('session', new MemberIgnoreListSessionMock());

        $this->assertSame('NO_RESULTS', $this->makeMember()->ignore_list());
        $this->assertSame(array(), $db->queries);
        $this->assertSame(array(
            array(
                'field' => 'member_id',
                'value' => 42,
            ),
        ), $db->wheres);
        $this->assertSame(array(
            array(
                'field' => 'm.member_id',
                'values' => array(7, 9),
                'binary' => false,
            ),
        ), $db->whereIns);
    }

    /**
     * Filter the session ignore list before fetching members.
     *
     * @return void
     */
    public function testSessionIgnoreListIdsAreNormalizedBeforeWhereIn()
    {
        $template = new MemberIgnoreListTemplateMock();
        $db = new MemberIgnoreListDbMock(array(
            new MemberIgnoreListQueryResultMock(),
        ));

        ee()->setMock('TMPL', $template);
        ee()->setMock('db', $db);
        ee()->setMock('session', new MemberIgnoreListSessionMock(array(
            'ignore_list' => array('3', "4-invalid", '5', 0, -6, '3'),
        )));

        $this->assertSame('NO_RESULTS', $this->makeMember()->ignore_list());
        $this->assertSame(array(), $db->queries);
        $this->assertSame(array(
            array(
                'field' => 'm.member_id',
                'values' => array(3, 5),
                'binary' => false,
            ),
        ), $db->whereIns);
    }

    /**
     * Create a member instance without bootstrapping the module.
     *
     * @return Member
     * @throws \ReflectionException
     */
    private function makeMember()
    {
        $reflection = new ReflectionClass(Member::class);

        return $reflection->newInstanceWithoutConstructor();
    }
}
