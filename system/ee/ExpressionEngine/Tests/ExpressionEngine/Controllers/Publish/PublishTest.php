<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2023, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Tests\Controllers\Publish;

use ExpressionEngine\Controller\Publish\Publish;
use ExpressionEngine\Model\Channel\ChannelEntry;
use ExpressionEngine\Model\Channel\ChannelEntryAutosave;
use ExpressionEngine\Service\Model\Collection;
use ExpressionEngine\Service\Model\Facade;
use ExpressionEngine\Service\Model\Query\Builder;
use ExpressionEngine\Service\View\View;
use PHPUnit\Framework\TestCase;
use stdClass;

class PublishTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once(APPPATH . 'core/Controller.php');
    }

    public function testRoutableMethods()
    {
        $controller_methods = array();

        foreach (get_class_methods('ExpressionEngine\Controller\Publish\Publish') as $method) {
            $method = strtolower($method);
            if (strncmp($method, '_', 1) != 0) {
                $controller_methods[] = $method;
            }
        }

        sort($controller_methods);

        $this->assertEquals(array('authorlist', 'autosave', 'create', 'field', 'livepreviewtoken', 'preview', 'relationshipfilter'), $controller_methods);
    }

    /**
     * Release the services used by the autosave tests.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ee()->resetMocks();
        parent::tearDown();
    }

    /**
     * Cover delegated authors on new drafts and shared revisions of an existing entry.
     *
     * @return array
     */
    public static function autosaveEntries()
    {
        return [
            'new draft' => [0],
            'existing entry' => [42],
        ];
    }

    /**
     * Use the submitted author to distinguish only unsaved entries when writing revisions.
     *
     * @dataProvider autosaveEntries
     * @param int $entryId
     * @return void
     */
    public function testAutosaveLookupUsesAuthorOnlyForNewEntries($entryId)
    {
        $query = $this->createPartialMock(Builder::class, ['first']);
        $model = $this->createMock(Facade::class);
        $model->expects($this->once())->method('get')->with('ChannelEntryAutosave')->willReturn($query);
        ee()->setMock('Model', $model);

        $row = $this->getMockBuilder(ChannelEntryAutosave::class)->onlyMethods(['save'])->getMock();
        $row->entry_data = [];
        $row->expects($this->once())->method('save');
        $query->expects($this->once())->method('first')->willReturn($row);

        $config = $this->createStub(\eeSingletonConfigMock::class);
        $config->method('item')->with('site_id')->willReturn(3);
        ee()->setMock('config', $config);
        $session = $this->createStub(\eeSingletonSessionMock::class);
        $session->method('userdata')->with('member_id')->willReturn(17);
        ee()->setMock('session', $session);
        $input = $this->getMockBuilder(stdClass::class)->addMethods(['post'])->getMock();
        $input->method('post')->willReturnCallback(function ($key) {
            return $key === 'author_id' ? 29 : null;
        });
        ee()->setMock('input', $input);
        $localize = $this->getMockBuilder(stdClass::class)->addMethods(['human_time'])->getMock();
        $localize->now = 1234567890;
        $localize->method('human_time')->willReturn('January 1');
        ee()->setMock('localize', $localize);
        $view = $this->createStub(View::class);
        $views = $this->getMockBuilder(stdClass::class)->addMethods(['make'])->getMock();
        $views->method('make')->willReturn($view);
        ee()->setMock('View', $views);
        $output = $this->getMockBuilder(stdClass::class)->addMethods(['send_ajax_response'])->getMock();
        ee()->setMock('output', $output);

        $controller = $this->getMockBuilder(Publish::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $controller->autosave(7, $entryId);

        $expected = (new Builder('ChannelEntryAutosave'))->filter('original_entry_id', $entryId)
            ->filter('site_id', 3)->filter('channel_id', 7);
        if ($entryId === 0) {
            $expected->filter('author_id', 29);
        }
        $this->assertSame($expected->getFilters(), $query->getFilters());
        $this->assertSame(29, $row->author_id);
    }

    /**
     * List new-entry drafts from the entry's site and channel for its author or the current member.
     *
     * @return void
     */
    public function testNewEntryAutosavesIncludeAuthorAndSignedInMember()
    {
        $entry = new ChannelEntry();
        $entry->site_id = 3;
        $entry->channel_id = 7;
        $entry->author_id = 29;
        $session = $this->createStub(\eeSingletonSessionMock::class);
        $session->method('userdata')->with('member_id')->willReturn(17);
        ee()->setMock('session', $session);

        $drafts = new Collection([]);
        $query = $this->createPartialMock(Builder::class, ['all']);
        $query->expects($this->once())->method('all')->willReturn($drafts);
        $model = $this->createMock(Facade::class);
        $model->expects($this->once())->method('get')->with('ChannelEntryAutosave')->willReturn($query);
        ee()->setMock('Model', $model);

        $this->assertSame($drafts, $entry->getAutosaves());
        $expected = (new Builder('ChannelEntryAutosave'))->filter('original_entry_id', 0)
            ->filter('site_id', 3)->filter('channel_id', 7)
            ->filterGroup()->filter('author_id', 29)->orFilter('author_id', 17)->endFilterGroup();
        $this->assertSame($expected->getFilters(), $query->getFilters());
    }
}
