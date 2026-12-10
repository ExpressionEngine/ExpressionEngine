<?php

use PHPUnit\Framework\TestCase;

require_once PATH_ADDONS . 'member/mod.member.php';
require_once PATH_ADDONS . 'member/mod.member_subscriptions.php';

class MemberSubscriptionsUpdateInputMock
{
    private $post;

    /**
     * Store the submitted subscription changes.
     *
     * @param array $post Submitted form fields.
     * @return void
     */
    public function __construct(array $post)
    {
        $this->post = $post;
    }

    /**
     * Read one value from the submitted subscription form.
     *
     * @param string $key Key to retrieve.
     * @return mixed
     */
    public function post($key)
    {
        return $this->post[$key] ?? false;
    }
}

class MemberSubscriptionsUpdateLoadMock
{
    /**
     * Accept the subscription library load in the test environment.
     *
     * @param string $name Library name.
     * @return void
     */
    public function library($name)
    {
        return;
    }
}

class MemberSubscriptionsUpdateSessionMock
{
    private $memberId;

    /**
     * Set the member whose subscriptions are being edited.
     *
     * @param int|string $memberId ID of the signed-in member.
     * @return void
     */
    public function __construct($memberId)
    {
        $this->memberId = $memberId;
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
        if ($key === 'member_id') {
            return $this->memberId;
        }

        return $default;
    }
}

class MemberSubscriptionsUpdateDbMock
{
    public $queries = [];

    /**
     * Record the SQL and bindings and return the simulated result.
     *
     * @param string $sql Query text.
     * @param array|false $binds Parameter bindings.
     * @return bool
     */
    public function query($sql, $binds = false)
    {
        $this->queries[] = [
            'sql' => $sql,
            'binds' => $binds,
        ];

        return true;
    }
}

class MemberSubscriptionsUpdateHarness extends Member_subscriptions
{
    /**
     * Create the subscription fixture without booting the member module.
     *
     * @return void
     */
    public function __construct()
    {
    }

    /**
     * Return the subscription confirmation template.
     *
     * @param string $which Member template element.
     * @return string
     */
    public function _load_element($which)
    {
        return '{lang:heading}:{lang:message}';
    }
}

class MemberSubscriptionsUpdateTest extends TestCase
{
    /**
     * Clear service overrides before testing subscription changes.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (function_exists('ee') && method_exists(ee(), 'resetMocks')) {
            ee()->resetMocks();
        }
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
     * Bind the topic ID and current member ID when removing a forum subscription.
     *
     * @return void
     */
    public function testUpdateSubscriptionsBindsForumSubscriptionIds()
    {
        $db = new MemberSubscriptionsUpdateDbMock();

        ee()->setMock('db', $db);
        ee()->setMock('load', new MemberSubscriptionsUpdateLoadMock());
        ee()->setMock('session', new MemberSubscriptionsUpdateSessionMock('42'));
        ee()->setMock('input', new MemberSubscriptionsUpdateInputMock([
            'toggle' => [
                "f99999-invalid",
            ],
        ]));

        $memberSubscriptions = new MemberSubscriptionsUpdateHarness();
        $result = $memberSubscriptions->update_subscriptions();

        $this->assertSame('subscriptions:subscriptions_removed', $result);
        $this->assertCount(1, $db->queries);
        $this->assertSame(
            'DELETE FROM exp_forum_subscriptions WHERE topic_id = ? AND member_id = ?',
            $db->queries[0]['sql']
        );
        $this->assertSame([99999, 42], $db->queries[0]['binds']);
        $this->assertStringNotContainsString('99999-invalid', $db->queries[0]['sql']);
    }
}
