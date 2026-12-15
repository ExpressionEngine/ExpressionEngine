<?php

use PHPUnit\Framework\TestCase;

require_once SYSPATH . 'ee/ExpressionEngine/Boot/boot.common.php';
require_once PATH_ADDONS . 'member/mod.member.php';

class MemberBreadcrumbConfigMock
{
    private $items;

    /**
     * Set up configuration for the breadcrumb.
     *
     * @param array $items Configuration values keyed by setting name.
     * @return void
     */
    public function __construct(array $items = array())
    {
        $this->items = $items;
    }

    /**
     * Read a configuration value used by the breadcrumb.
     *
     * @param string $key Key to retrieve.
     * @return mixed
     */
    public function item($key)
    {
        return array_key_exists($key, $this->items) ? $this->items[$key] : null;
    }
}

class MemberBreadcrumbUriMock
{
    private $segments;

    /**
     * Store the request segments for the breadcrumb.
     *
     * @param array $segments URI segments keyed by position.
     * @return void
     */
    public function __construct(array $segments = array())
    {
        $this->segments = $segments;
    }

    /**
     * Read the requested URI segment.
     *
     * @param int $index Segment position.
     * @return string|null
     */
    public function segment($index)
    {
        return array_key_exists($index, $this->segments) ? $this->segments[$index] : null;
    }
}

class MemberBreadcrumbLangMock
{
    /**
     * Use the language key as its translated text.
     *
     * @param string $key Key to retrieve.
     * @return string
     */
    public function line($key)
    {
        return $key;
    }
}

class MemberBreadcrumbSessionMock
{
    /**
     * Return the requested session value or its fallback.
     *
     * @param string $key Key to retrieve.
     * @param mixed $default Fallback value.
     * @return mixed
     */
    public function userdata($key, $default = false)
    {
        if ($key === 'screen_name') {
            return 'Current Member';
        }

        return $default;
    }
}

class MemberBreadcrumbQueryResultMock
{
    private $row;

    /**
     * Create the member lookup result.
     *
     * @param array $row Result indexed by column.
     * @return void
     */
    public function __construct(array $row = array())
    {
        $this->row = $row;
    }

    /**
     * Read a column from the first result row.
     *
     * @param string $field Column name.
     * @return mixed
     */
    public function row($field)
    {
        return array_key_exists($field, $this->row) ? $this->row[$field] : null;
    }
}

class MemberBreadcrumbDbMock
{
    public $queries = array();
    public $selects = array();
    public $wheres = array();
    public $gets = array();

    private $result;

    /**
     * Set the result for recorded member queries.
     *
     * @param MemberBreadcrumbQueryResultMock|null $result Result returned by the stub.
     * @return void
     */
    public function __construct(MemberBreadcrumbQueryResultMock $result = null)
    {
        $this->result = $result ?: new MemberBreadcrumbQueryResultMock();
    }

    /**
     * Record the SQL and bindings and return the simulated result.
     *
     * @param string $sql Query text.
     * @param array|false $binds Parameter bindings.
     * @return MemberBreadcrumbQueryResultMock
     */
    public function query($sql, $binds = false)
    {
        $this->queries[] = array(
            'sql' => $sql,
            'binds' => $binds,
        );

        return $this->result;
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
     * Record the table lookup and return the test result.
     *
     * @param string|null $table Table name.
     * @param int|null $limit Maximum number of rows.
     * @param int|null $offset Starting row.
     * @return MemberBreadcrumbQueryResultMock
     */
    public function get($table = null, $limit = null, $offset = null)
    {
        $this->gets[] = array(
            'table' => $table,
            'limit' => $limit,
            'offset' => $offset,
        );

        return $this->result;
    }
}

class MemberBreadcrumbHarness extends Member
{
    /**
     * Set the base path for member breadcrumb links.
     *
     * @return void
     */
    public function __construct()
    {
        $this->basepath = '/member';
    }

    /**
     * Return the member breadcrumb template fragment.
     *
     * @param string $which Member template element.
     * @return string
     */
    public function _load_element($which)
    {
        switch ($which) {
            case 'breadcrumb_trail':
                return '[{crumb_title}:{crumb_link}]';
            case 'breadcrumb_current_page':
                return '<current>{crumb_title}</current>';
            case 'breadcrumb':
                return '{name}:{breadcrumb_links}';
        }

        return '';
    }

    /**
     * Build a member URL under the test base path.
     *
     * @param string $uri Relative member URI.
     * @return string
     */
    public function _member_path($uri = '')
    {
        return rtrim($this->basepath, '/') . '/' . ltrim($uri, '/');
    }
}

class MemberBreadcrumbTest extends TestCase
{
    /**
     * Register the site, language and session doubles for breadcrumbs.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (function_exists('ee') && method_exists(ee(), 'resetMocks')) {
            ee()->resetMocks();
        }

        ee()->setMock('config', new MemberBreadcrumbConfigMock(array(
            'site_url' => 'https://example.test/',
            'site_name' => 'Example Site',
        )));
        ee()->setMock('lang', new MemberBreadcrumbLangMock());
        ee()->setMock('session', new MemberBreadcrumbSessionMock());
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
     * Look up the breadcrumb name with the numeric member ID.
     *
     * @return void
     */
    public function testBreadcrumbUsesQueryBuilderForDigitMemberId()
    {
        $db = new MemberBreadcrumbDbMock(new MemberBreadcrumbQueryResultMock(array(
            'screen_name' => 'Secure Member',
        )));

        ee()->setMock('uri', new MemberBreadcrumbUriMock(array(
            2 => '42',
        )));
        ee()->setMock('db', $db);

        $breadcrumb = $this->makeMember()->breadcrumb();

        $this->assertStringContainsString('Secure Member', $breadcrumb);
        $this->assertSame(array(), $db->queries);
        $this->assertSame(array(
            array(
                'field' => 'member_id',
                'value' => 42,
            ),
        ), $db->wheres);
        $this->assertSame(array(
            array(
                'table' => 'members',
                'limit' => null,
                'offset' => null,
            ),
        ), $db->gets);
    }

    /**
     * Skip the member lookup for a non-digit URI segment.
     *
     * @return void
     */
    public function testBreadcrumbDoesNotLookupNonDigitNumericMemberId()
    {
        $db = new MemberBreadcrumbDbMock(new MemberBreadcrumbQueryResultMock(array(
            'screen_name' => 'Should Not Load',
        )));

        ee()->setMock('uri', new MemberBreadcrumbUriMock(array(
            2 => '1e2',
        )));
        ee()->setMock('db', $db);

        $this->assertNull($this->makeMember()->breadcrumb());
        $this->assertSame(array(), $db->queries);
        $this->assertSame(array(), $db->wheres);
        $this->assertSame(array(), $db->gets);
    }

    /**
     * Create a member module with the test breadcrumb templates.
     *
     * @return MemberBreadcrumbHarness
     */
    private function makeMember()
    {
        return new MemberBreadcrumbHarness();
    }
}
