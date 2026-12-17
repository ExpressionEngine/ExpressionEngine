<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Tests\Controllers\Channels;

use ExpressionEngine\Controller\Channels\Layouts;
use ExpressionEngine\Model\Channel\ChannelLayout;
use ExpressionEngine\Model\Content\Display\FieldDisplay;
use ExpressionEngine\Model\Content\FieldFacade;
use PHPUnit\Framework\TestCase;

class LayoutTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once(APPPATH . 'core/Controller.php');
    }

    public function testRoutableMethods()
    {
        $controller_methods = array();

        foreach (get_class_methods('ExpressionEngine\Controller\Channels\Layouts') as $method) {
            $method = strtolower($method);
            if (strncmp($method, '_', 1) != 0) {
                $controller_methods[] = $method;
            }
        }

        sort($controller_methods);

        $this->assertEquals(array('create', 'edit', 'layouts'), $controller_methods);
    }

    /**
     * A disabled field must not take the drag position of the field after it.
     *
     * @return void
     */
    public function testReorderingFieldsWithCommentsDisabled()
    {
        $comments = ['field' => 'allow_comments', 'visible' => false, 'width' => 50];
        $body = ['field' => 'field_id_2', 'collapsed' => true, 'width' => 75];
        $layout = new ChannelLayout();
        $layout->field_layout = [
            ['id' => 'publish', 'name' => 'Publish', 'fields' => [['field' => 'title'], $comments, $body]]
        ];
        $fields = [];
        foreach (['title' => 'title', 'field_id_2' => 2, 'sticky' => 'sticky'] as $name => $id) {
            $field = $this->createStub(FieldFacade::class);
            $field->method('getId')->willReturn($id);
            $field->method('getName')->willReturn($name);
            $fields[$name] = new FieldDisplay($field);
        }

        $editor = $this->callLayoutMethod('prepareLayoutForJS', $layout, $layout->transform($fields));

        $this->assertSame(['title', 'field_id_2', 'sticky'], array_column($editor[0]['fields'], 'field'));
        $this->assertSame($body, $editor[0]['fields'][1]);

        // Drag the second row above Title and reload the submitted layout.
        $rows = $editor[0]['fields'];
        $editor[0]['fields'] = [$rows[1], $rows[0], $rows[2]];
        $layout->field_layout = $this->callLayoutMethod('decodeLayout', json_encode($editor));

        $this->assertSame($comments, $layout->field_layout[0]['fields'][1]);
        $this->assertArrayNotHasKey('unavailable', $layout->field_layout[0]);
        $reopened = $layout->transform($fields)->getTab('publish')->getFields();
        $this->assertSame([$fields['field_id_2'], $fields['title'], $fields['sticky']], $reopened);
    }

    /**
     * Keep the settings of the first occurrence, as the publish form does.
     *
     * @return void
     */
    public function testDuplicateFieldsAndTabsKeepTheOriginalFieldSettings()
    {
        $comments = ['field' => 'allow_comments', 'visible' => false];
        $sticky = ['field' => 'sticky', 'visible' => false, 'width' => 25];
        $layout = new ChannelLayout();
        $layout->field_layout = [
            [
                'id' => 'options',
                'name' => 'Options',
                'visible' => false,
                'fields' => [$sticky, ['field' => 'sticky', 'visible' => true, 'width' => 100]]
            ],
            ['id' => 'example', 'name' => 'Example', 'fields' => [$comments]],
            ['id' => 'example', 'name' => 'Example', 'fields' => []]
        ];
        $field = $this->createStub(FieldDisplay::class);
        $field->method('getName')->willReturn('sticky');
        $display = $layout->transform(['sticky' => $field]);

        $editor = $this->callLayoutMethod('prepareLayoutForJS', $layout, $display);
        $saved = $this->callLayoutMethod('decodeLayout', json_encode($editor));

        $this->assertSame(['options', 'example', 'publish', 'categories'], array_column($saved, 'id'));
        $this->assertFalse($saved[0]['visible']);
        $this->assertSame([$sticky], $saved[0]['fields']);
        $this->assertSame([$comments], $saved[1]['fields']);
    }

    public function testSavingPreservesCustomTabSettings()
    {
        $tab = [
            'id' => 'options',
            'name' => 'Options',
            'visible' => true,
            'fields' => [],
            'addon_settings' => ['color' => 'blue']
        ];
        $layout = new ChannelLayout();
        $layout->field_layout = [$tab + ['unavailable' => [['field' => 'stale']]]];

        $editor = $this->callLayoutMethod('prepareLayoutForJS', $layout, $layout->transform([]));
        $saved = $this->callLayoutMethod('decodeLayout', json_encode($editor));

        $this->assertSame($tab, $saved[0]);
    }

    /**
     * Exercise the layout conversion without booting a control panel request.
     *
     * @param string $method
     * @param mixed ...$arguments
     * @return array
     * @throws \ReflectionException
     */
    private function callLayoutMethod($method, ...$arguments)
    {
        $controller = (new \ReflectionClass(Layouts::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(Layouts::class, $method);
        \TestReflectionHelper::makeAccessible($method);

        return $method->invoke($controller, ...$arguments);
    }
}

// EOF
