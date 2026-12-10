<?php

use ExpressionEngine\Core\Request;
use ExpressionEngine\Service\Member\Member as Role;
use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class MemberAccessBackportTest extends TestCase
{
    /**
     * Load the EE6 member actions and neutral service doubles.
     *
     * @return void
     */
    protected function setUp(): void
    {
        require_once SYSPATH . 'ee/ExpressionEngine/Boot/boot.common.php';
        require_once BASEPATH . 'helpers/string_helper.php';
        require_once BASEPATH . 'database/DB_result.php';
        require_once BASEPATH . 'libraries/Auth.php';
        foreach (['member', 'member_auth', 'member_memberlist', 'member_images', 'member_settings'] as $module) {
            require_once SYSPATH . 'ee/ExpressionEngine/Addons/member/mod.' . $module . '.php';
        }
    }

    /**
     * Create a service double and register it with the EE test container.
     *
     * @param string $name
     * @param string[] $methods
     * @return \PHPUnit\Framework\MockObject\MockObject
     */
    private function service($name, array $methods)
    {
        $mock = $this->getMockBuilder(stdClass::class)->addMethods($methods)->getMock();
        ee()->setMock($name, $mock);

        return $mock;
    }

    /**
     * Check the origin before returning a visitor to the avatar browser.
     *
     * @dataProvider avatarDestinations
     * @param string $site
     * @param string|null $referrer
     * @param string $expected
     * @return void
     */
    public function testAvatarReturn($site, $referrer, $expected)
    {
        $this->service('config', ['item'])->method('item')->with('site_url')->willReturn($site);
        $input = $this->service('input', ['get_post']);
        $input->method('get_post')->willReturnMap([['avatar', false], ['referrer', $referrer]]);
        $functions = $this->service('functions', ['create_url', 'redirect']);
        $functions->method('create_url')->willReturnCallback(function ($path) use ($site) {
            return $site . $path;
        });
        $functions->expects($this->once())->method('redirect')->with($expected);
        $module = (new ReflectionClass(Member_images::class))->newInstanceWithoutConstructor();
        $module->basepath = $site . 'member';
        $module->select_avatar();
    }

    /**
     * Provide local and external return destinations including effective ports.
     *
     * @return array
     */
    public function avatarDestinations()
    {
        $site = 'https://ee.example/';
        $edit = $site . 'member/edit_avatar';
        return [
            'missing referrer' => [$site, null, $edit],
            'relative path' => [$site, '/member/gallery', $site . 'member/gallery'],
            'same origin' => [$site, $site . 'member/gallery', $site . 'member/gallery'],
            'foreign site' => [$site, 'https://other.example/member', $edit],
            'different scheme' => [$site, 'http://ee.example/member', $edit],
            'different port' => [$site, 'https://ee.example:8443/member', $edit],
            'explicit default port' => [$site, 'https://ee.example:443/member', 'https://ee.example:443/member'],
            'default port in settings' => ['https://ee.example:443/', $site . 'member/gallery', $site . 'member/gallery'],
            'matching custom port' => ['https://ee.example:8443/', 'https://ee.example:8443/member', 'https://ee.example:8443/member'],
        ];
    }

    /**
     * Accept only POST actions before normal member search processing.
     *
     * @dataProvider searchMethods
     * @param string $method
     * @param bool $entersSearch
     * @return void
     */
    public function testMemberSearchMethod($method, $entersSearch)
    {
        define('REQ', 'ACTION');
        ee()->setMock('Request', new Request([], [], [], [], ['REQUEST_METHOD' => $method]));
        $functions = $this->service('functions', ['handle_protected']);
        $output = $this->service('output', ['show_user_error']);
        if ($entersSearch) {
            $functions->expects($this->once())->method('handle_protected')->willThrowException(new RuntimeException('entered search'));
            $this->expectExceptionMessage('entered search');
        } else {
            $functions->expects($this->never())->method('handle_protected');
            $output->expects($this->once())->method('show_user_error')->with('general', ['not_authorized']);
        }
        (new ReflectionClass(Member_memberlist::class))->newInstanceWithoutConstructor()->do_member_search();
    }

    /**
     * Provide action request methods.
     *
     * @return array
     */
    public function searchMethods()
    {
        return [['GET', false], ['POST', true]];
    }

    /**
     * Require the logout token before selecting the visitor's return URL.
     *
     * @dataProvider logoutTokens
     * @param string|null $token
     * @param bool $mayReturn
     * @return void
     */
    public function testLoggedOutReturn($token, $mayReturn)
    {
        define('CSRF_TOKEN', 'sample-token');
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->service('config', ['item'])->method('item')->willReturn('n');
        $this->service('session', ['userdata'])->method('userdata')->with('member_id')->willReturn(0);
        $this->service('input', ['get'])->method('get')->willReturnMap([['csrf_token', $token]]);
        $functions = $this->service('functions', ['handle_protected', 'determine_return', 'determine_error_return', 'redirect']);
        $functions->method('determine_return')->willReturn('/members');
        $functions->expects($mayReturn ? $this->once() : $this->never())->method('redirect')->with('/members');
        $this->service('output', ['show_user_error'])->expects($mayReturn ? $this->never() : $this->once())
            ->method('show_user_error')->with('general', ['not_authorized']);
        (new ReflectionClass(Member_auth::class))->newInstanceWithoutConstructor()->member_logout();
    }

    /**
     * Provide logged-out requests with and without a current form token.
     *
     * @return array
     */
    public function logoutTokens()
    {
        return [[null, false], ['sample-token', true]];
    }

    /**
     * Enforce the guest and pending role policies when authenticating credentials.
     *
     * @dataProvider loginRoles
     * @param int $roleId
     * @param string $allowPending
     * @param string|null $error
     * @return void
     */
    public function testLoginRole($roleId, $allowPending, $error)
    {
        $record = (object) ['member_id' => 12, 'role_id' => $roleId, 'salt' => '', 'password' => password_hash('fixture-password', PASSWORD_BCRYPT, ['cost' => 4])];
        $row = $this->getMockBuilder(CI_DB_result::class)->onlyMethods(['num_rows', 'row', 'free_result'])->getMock();
        $row->method('num_rows')->willReturn(1);
        $row->method('row')->willReturnCallback(function ($field = null) use ($record) {
            return $field === null || $field === 0 ? $record : $record->$field;
        });
        $this->service('db', ['get_where'])->method('get_where')->willReturn($row);
        $this->service('config', ['item'])->method('item')->with('allow_pending_login')->willReturn($allowPending);
        $this->service('lang', ['loadfile']);
        $this->service('output', ['show_user_error'])->expects($error === null ? $this->never() : $this->once())
            ->method('show_user_error')->with('general', $error)->willReturn(false);
        $result = (new Auth())->authenticate_id(12, 'fixture-password');
        if ($error === null) {
            $this->assertInstanceOf(Auth_result::class, $result);
        } else {
            $this->assertFalse($result);
        }
    }

    /**
     * Provide the configured guest and pending login combinations.
     *
     * @return array
     */
    public function loginRoles()
    {
        return [
            [Role::GUESTS, 'n', 'not_authorized'],
            [Role::GUESTS, 'y', 'not_authorized'],
            [Role::PENDING, 'n', 'mbr_account_not_active'],
            [Role::PENDING, 'y', null],
        ];
    }

    /**
     * Merge profile form credential validation into the member's model result.
     *
     * @dataProvider profileChanges
     * @param string $field
     * @param string $value
     * @param bool $changed
     * @param bool $authenticated
     * @return void
     */
    public function testProfileChangeRequiresCurrentPassword($field, $value, $changed, $authenticated)
    {
        define('REQ', 'ACTION');
        $_POST = [$field => $value];
        ee()->setMock('blockedlist', (object) ['blocked' => 'n', 'allowed' => 'y']);
        $this->service('Permission', ['isSuperAdmin'])->method('isSuperAdmin')->willReturn(true);
        $this->service('session', ['userdata'])->method('userdata')->willReturn(12);
        $this->service('input', ['post'])->method('post')->willReturnCallback(function ($name) {
            return isset($_POST[$name]) ? $_POST[$name] : false;
        });
        $this->service('config', ['item'])->method('item')->willReturnMap([['allow_username_change', 'y']]);
        $fields = $this->getMockBuilder(stdClass::class)->addMethods(['num_rows'])->getMock();
        $fields->method('num_rows')->willReturn(0);
        $this->service('db', ['select', 'get'])->method('get')->willReturn($fields);

        $result = $this->getMockBuilder(\ExpressionEngine\Service\Validation\Result::class)
            ->onlyMethods(['renderErrors'])->getMock();
        $result->method('renderErrors')->willReturn('credentials required');
        $member = $this->getMockBuilder(stdClass::class)->addMethods(['validate', 'save'])->getMock();
        $member->username = 'reviewer';
        $member->email = 'reviewer@example.com';
        $member->screen_name = 'Reviewer';
        $member->method('validate')->willReturn($result);
        $query = $this->getMockBuilder(stdClass::class)->addMethods(['first'])->getMock();
        $query->method('first')->willReturn($member);
        $this->service('Model', ['get'])->method('get')->willReturn($query);

        $checks = new \ExpressionEngine\Service\Validation\Result();
        if ($changed && ! $authenticated) {
            $checks->addFailed('current_password', 'authenticated');
        }
        $validator = $this->getMockBuilder(stdClass::class)->addMethods(['setRule', 'validate'])->getMock();
        $validator->expects($changed ? $this->once() : $this->never())->method('setRule')
            ->with('current_password', 'authenticated');
        $validator->expects($changed ? $this->once() : $this->never())->method('validate')->willReturn($checks);
        $this->service('Validation', ['make'])->expects($changed ? $this->once() : $this->never())
            ->method('make')->willReturn($validator);

        if ($changed && ! $authenticated) {
            $member->expects($this->never())->method('save');
            $this->service('output', ['show_user_error'])->expects($this->once())
                ->method('show_user_error')->with('general', 'credentials required');
        } else {
            $member->expects($this->once())->method('save')->willThrowException(new RuntimeException('profile saved'));
            $this->expectExceptionMessage('profile saved');
        }

        (new ReflectionClass(Member_settings::class))->newInstanceWithoutConstructor()->update_profile();
    }

    /**
     * Provide unchanged, unauthenticated and verified profile submissions.
     *
     * @return array
     */
    public function profileChanges()
    {
        return [
            ['username', 'reviewer', false, false],
            ['screen_name', 'Reviewer', false, false],
            ['username', 'reviewer2', true, false],
            ['screen_name', 'Editor', true, false],
            ['email', 'editor@example.com', true, false],
            ['email', 'editor@example.com', true, true],
        ];
    }
}
