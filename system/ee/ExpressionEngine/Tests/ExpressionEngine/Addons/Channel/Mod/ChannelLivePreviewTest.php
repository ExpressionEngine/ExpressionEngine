<?php

namespace ExpressionEngine\Tests\Addons\Channel\Mod;

use ExpressionEngine\Core\Request;
use ExpressionEngine\Service\LivePreview\LivePreviewToken;
use PHPUnit\Framework\TestCase;
use stdClass;

class ChannelLivePreviewTest extends TestCase
{
    private $server;

    /**
     * Save the server environment before simulating a preview request.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->server = $_SERVER;
        require_once PATH_ADDONS . 'channel/mod.channel.php';
    }

    /**
     * Restore the environment and dependencies after each request.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        ee()->resetMocks();
        parent::tearDown();
    }

    /**
     * Verify the preview action enforces the same origin, token, and permissions for both headers.
     *
     * @dataProvider previewRequests
     * @param array $headers Server header names and values with a placeholder for a genuine token.
     * @param string $requestOrigin Browser origin for this request.
     * @param int $signedChannel Channel selected when issuing the token.
     * @param bool $canCreate Whether the member may create entries in the requested channel.
     * @param string $expected Preview output or the expected error message.
     * @param string $configuredOrigin Configured origin used to issue the token.
     * @return void
     * @throws \ReflectionException When the legacy Channel module cannot be instantiated.
     */
    public function testPreviewRequest(array $headers, $requestOrigin, $signedChannel, $canCreate, $expected, $configuredOrigin = 'http://[::1]:8080')
    {
        $_SERVER = ['HTTP_ORIGIN' => $requestOrigin];
        $session = $this->double(['userdata']);
        $session->method('userdata')->willReturnMap([['member_id', 3], ['session_id', 'preview-session']]);
        ee()->setMock('session', $session);
        $tokens = new LivePreviewToken($session, null, 'sample preview tests');
        ee()->setMock('LivePreviewToken', $tokens);
        $token = $tokens->issue(3, $signedChannel, null, $configuredOrigin, null, null, 1);

        $environment = ['REQUEST_METHOD' => 'POST'];
        foreach ($headers as $header => $value) {
            $environment[$header] = str_replace('{token}', $token, $value);
        }
        ee()->setMock('Request', new Request([], [], [], [], $environment));
        $input = $this->double(['get_post', 'get']);
        $input->method('get_post')->willReturnMap([['channel_id', 4], ['entry_id', null]]);
        ee()->setMock('input', $input);

        $config = $this->double(['getFile', 'get', 'item']);
        $config->method('getFile')->willReturnSelf();
        $config->method('item')->willReturnMap([['site_id', 1]]);
        ee()->setMock('Config', $config);
        ee()->setMock('config', $config);
        $model = $this->double(['get', 'filter', 'all', 'pluck']);
        $model->method('get')->willReturnSelf();
        $model->method('filter')->willReturnSelf();
        $model->method('all')->willReturnSelf();
        $model->method('pluck')->willReturn([$configuredOrigin . '/']);
        ee()->setMock('Model', $model);

        $permissions = $this->double(['isSuperAdmin', 'can']);
        $permissions->method('isSuperAdmin')->willReturn(false);
        $permissions->method('can')->willReturnMap([['create_entries_channel_id_4', $canCreate]]);
        ee()->setMock('Permission', $permissions);
        ee()->setMock('lang', $this->double(['load']));
        $output = $this->double(['show_user_error']);
        $output->method('show_user_error')->willReturnArgument(1);
        ee()->setMock('output', $output);
        $preview = $this->double(['preview']);
        $preview->expects($expected === 'preview' ? $this->once() : $this->never())->method('preview')
            ->with(4, null, null, false)->willReturn('preview');
        ee()->setMock('LivePreview', $preview);

        $channel = (new \ReflectionClass(\Channel::class))->newInstanceWithoutConstructor();
        $this->assertSame($expected, $channel->live_preview());
    }

    /**
     * Supply legitimate preview transports and their authorization boundaries.
     *
     * @return array
     */
    public static function previewRequests()
    {
        $origin = 'http://[::1]:8080';
        $dedicated = ['HTTP_EE_LIVE_PREVIEW_TOKEN' => '{token}'];

        return [
            'bearer' => [['HTTP_AUTHORIZATION' => 'Bearer {token}'], $origin, 4, true, 'preview'],
            'redirected bearer' => [['REDIRECT_HTTP_AUTHORIZATION' => 'Bearer {token}'], $origin, 4, true, 'preview'],
            'dedicated header' => [$dedicated, $origin, 4, true, 'preview'],
            'redirected dedicated header' => [['REDIRECT_HTTP_EE_LIVE_PREVIEW_TOKEN' => '{token}'], $origin, 4, true, 'preview'],
            'non-bearer authorization with dedicated token' => [['HTTP_AUTHORIZATION' => 'Basic sample'] + $dedicated, $origin, 4, true, 'preview'],
            'default HTTPS port' => [$dedicated, 'https://example.test', 4, true, 'preview', 'https://example.test:443'],
            'default HTTP port on IPv6' => [$dedicated, 'http://[::1]', 4, true, 'preview', 'http://[::1]:80'],
            'explicit nondefault port on alternate scheme' => [$dedicated, 'http://example.test', 4, true, 'preview_domain_error_instructions', 'https://example.test:443'],
            'different IPv6 port' => [$dedicated, 'http://[::1]:8081', 4, true, 'preview_domain_error_instructions'],
            'different channel' => [$dedicated, $origin, 5, true, 'unauthorized_to_edit'],
            'missing grant' => [$dedicated, $origin, 4, false, 'unauthorized_to_edit'],
            'missing headers' => [[], $origin, 4, true, 'http_auth_header_missing'],
            'non-bearer authorization alone' => [['HTTP_AUTHORIZATION' => 'Basic sample'], $origin, 4, true, 'unauthorized_to_edit'],
            'primary token takes precedence' => [['HTTP_AUTHORIZATION' => 'Bearer invalid'] + $dedicated, $origin, 4, true, 'unauthorized_to_edit'],
        ];
    }

    /**
     * Resolve a signed preview on a frontend which does not share CP session cookies.
     *
     * @dataProvider memberRoles
     * @param int $roleId The member's primary role ID.
     * @param bool $superAdmin Whether the ordinary session recognizes a Super Admin.
     * @return void
     */
    public function testPreviewPreservesPrimaryAndAdditionalRoles($roleId, $superAdmin)
    {
        $issuer = $this->double(['userdata']);
        $issuer->method('userdata')->willReturnMap([['session_id', 'cp-session']]);
        $frontend = $this->double(['userdata']);
        ee()->setMock('session', $frontend);
        $member = $this->double(['getPermissions']);
        $member->method('getPermissions')->willReturn(['can_create_entries_channel_id_4' => 1]);
        $member->PrimaryRole = $this->double(['getId']);
        $member->PrimaryRole->method('getId')->willReturn($roleId);
        $member->PrimaryRole->name = $superAdmin ? 'Super Admin' : 'Publisher';
        $member->Roles = $this->double(['getDictionary']);
        $member->Roles->method('getDictionary')->willReturn([6 => 'Editors']);
        $model = $this->double(['get', 'with', 'first']);
        $model->expects($this->once())->method('get')->with('Member', 3)->willReturnSelf();
        $model->method('with')->willReturnSelf();
        $model->method('first')->willReturn($member);
        ee()->setMock('Model', $model);

        $token = (new LivePreviewToken($issuer, null, 'preview fixture key'))->issue(3, 4, null, null, null, null, 2);
        $tokens = new LivePreviewToken($frontend, null, 'preview fixture key');
        $resolved = $tokens->validateAndResolveMember($token, 4, null, null, null, 2);

        $this->assertSame(3, $resolved['member_id']);
        $this->assertSame($superAdmin, $resolved['permission']->isSuperAdmin());
        $this->assertTrue($resolved['permission']->hasRole($roleId));
        $this->assertTrue($resolved['permission']->hasRole(6));
        $this->assertTrue($resolved['permission']->can('create_entries_channel_id_4'));
        $this->assertSame($superAdmin, $resolved['permission']->can('create_entries_channel_id_5'));
    }

    /**
     * Supply primary roles that are absent from the member's additional roles.
     *
     * @return array
     */
    public static function memberRoles()
    {
        return ['primary Super Admin' => [1, true], 'primary publisher' => [7, false]];
    }

    /**
     * Create a double for a collaborator outside the preview authentication path.
     *
     * @param array $methods Method names exposed by the collaborator.
     * @return \PHPUnit\Framework\MockObject\MockObject
     */
    private function double(array $methods)
    {
        return $this->getMockBuilder(stdClass::class)->addMethods($methods)->getMock();
    }
}
