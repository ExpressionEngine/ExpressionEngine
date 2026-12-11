<?php

namespace ExpressionEngine\Controller\Publish;

use ExpressionEngine\Core\Request;
use ExpressionEngine\Library\CP\URL;
use ExpressionEngine\Model\Channel\ChannelEntry;
use ExpressionEngine\Model\Channel\ChannelLayout;
use ExpressionEngine\Service\Model\Collection;
use ExpressionEngine\Service\Model\Facade;
use ExpressionEngine\Service\Model\Query\Builder;
use ExpressionEngine\Service\Permission\Permission;
use ExpressionEngine\Service\URL\URLFactory;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use stdClass;

/**
 * Scope the Publish controller's error response double to the current test process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class EditPermissionsTest extends TestCase
{
    /**
     * Load the controller base and capture denied HTTP responses.
     *
     * @return void
     */
    protected function setUp(): void
    {
        require_once APPPATH . 'core/Controller.php';

        /**
         * Expose the response status without terminating PHPUnit.
         *
         * @param string $message
         * @param int $status
         * @return void
         *
         * @throws RuntimeException
         */
        function show_error($message, $status = 500)
        {
            throw new RuntimeException($message, $status);
        }
    }

    /**
     * Provide channel assignments and permission grants for the signed-in member (17).
     *
     * @return array
     */
    public static function entryPermissions(): array
    {
        return [
            'own entry with own-edit permission' => [17, ['edit_self_entries_channel_id_4'], [4], true],
            'own entry with other-edit permission' => [17, ['edit_other_entries_channel_id_4'], [4], false],
            'own entry without an edit grant' => [17, [], [4], false],
            'other author without an edit grant' => [29, [], [4], false],
            'other author with other-edit permission' => [29, ['edit_other_entries_channel_id_4'], [4], true],
            'other author with own-edit permission' => [29, ['edit_self_entries_channel_id_4'], [4], false],
            'own permission on a different channel' => [17, ['edit_self_entries_channel_id_8'], [4, 8], false],
            'other permission on a different channel' => [29, ['edit_other_entries_channel_id_8'], [4, 8], false],
            'edit permission without channel assignment' => [17, ['edit_self_entries_channel_id_4'], [8], false],
        ];
    }

    /**
     * Render the edit form only when the member may edit this author's entry in this channel.
     *
     * @dataProvider entryPermissions
     * @param int $authorId
     * @param array $grants
     * @param array $assignedChannels
     * @param bool $allowed
     * @return void
     *
     * @throws \ReflectionException
     */
    public function testEntryEditPermission($authorId, array $grants, array $assignedChannels, $allowed): void
    {
        $permission = $this->createStub(Permission::class);
        $permission->method('can')->willReturnCallback(function ($name) use ($grants) {
            return in_array($name, $grants, true);
        });
        ee()->setMock('Permission', $permission);
        ee()->session->setUserdata('member_id', 17);
        ee()->config->setItem('site_id', 1);
        ee()->setMock('Request', $this->createStub(Request::class));
        $input = $this->getMockBuilder(\eeSingletonInputMock::class)->addMethods(['get'])->getMock();
        ee()->setMock('input', $input);
        ee()->setMock('view', new stdClass());
        ee()->setMock('extensions', $this->getMockBuilder(stdClass::class)->addMethods(['active_hook'])->getMock());

        $url = $this->createStub(URL::class);
        $url->method('compile')->willReturn('/admin.php');
        $urls = $this->createStub(URLFactory::class);
        $urls->method('getCurrentUrl')->willReturn($url);
        $urls->method('make')->willReturn($url);
        ee()->setMock('CP/URL', $urls);

        $entry = $this->setUpEntry($authorId);
        $controller = $this->createPartialMock(Edit::class, [
            'createLivePreviewModal', 'getAutosavesTable', 'getPublishFormButtons', 'setGlobalJs',
        ]);
        $channels = new ReflectionProperty(AbstractPublish::class, 'assigned_channel_ids');
        $channels->setAccessible(true);
        $channels->setValue($controller, $assignedChannels);

        $cp = $this->getMockBuilder(stdClass::class)->addMethods(['render', 'add_js_script'])->getMock();
        ee()->setMock('cp', $cp);
        if ($allowed) {
            $cp->expects($this->once())->method('render')->with('publish/entry', $this->callback(function ($vars) use ($entry) {
                return $vars['entry'] === $entry;
            }));
        } else {
            $cp->expects($this->never())->method('render');
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('unauthorized_access');
            $this->expectExceptionCode(403);
        }

        $controller->entry(31);
    }

    /**
     * Register the site entry and its channel layout for the edit form.
     *
     * @param int $authorId
     * @return ChannelEntry
     */
    private function setUpEntry($authorId): ChannelEntry
    {
        $entry = $this->createStub(ChannelEntry::class);
        $entry->method('__get')->willReturnMap([
            ['site_id', 1], ['channel_id', 4], ['author_id', $authorId], ['title', 'Weekly news'],
            ['Channel', (object) ['enable_versioning' => false, 'channel_title' => 'News']],
        ]);
        $entries = $this->createStub(Builder::class);
        $entries->method('with')->willReturnSelf();
        $entries->method('all')->willReturn(new Collection([$entry]));
        $layouts = $this->createStub(Builder::class);
        $layouts->method('filter')->willReturnSelf();
        $layouts->method('with')->willReturnSelf();
        $layouts->method('first')->willReturn($this->createStub(ChannelLayout::class));
        $model = $this->createStub(Facade::class);
        $model->method('get')->willReturnMap([['ChannelEntry', 31, $entries], ['ChannelLayout', null, $layouts]]);
        ee()->setMock('Model', $model);

        return $entry;
    }
}
