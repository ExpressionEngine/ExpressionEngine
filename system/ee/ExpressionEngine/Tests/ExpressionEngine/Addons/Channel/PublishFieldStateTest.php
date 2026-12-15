<?php

use ExpressionEngine\Model\Content\Display\FieldDisplay;
use ExpressionEngine\Model\Content\Display\LayoutTab;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class PublishFieldStateTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    /**
     * Missing entries and fields have no selections or available options.
     *
     * @return void
     */
    public function testMissingChannelFormData()
    {
        require_once PATH_ADDONS . 'channel/libraries/channel_form/Channel_form_lib.php';
        $form = (new ReflectionClass(Channel_form_lib::class))->newInstanceWithoutConstructor();
        $form->channel = (object) ['deft_category' => 7];
        $form->custom_fields = [];

        foreach ([null, false] as $entry) {
            $form->entry = $entry;
            $this->assertSame([], $form->get_selected_cats());
        }
        $this->assertSame([], $form->get_field_options('retired_field'));
    }

    /**
     * Distinguish unsaved and saved fields when loading settings and initializing a handler.
     *
     * @return void
     */
    public function testFieldSettingsPreserveTheOriginalId()
    {
        require_once APPPATH . 'libraries/Api.php';
        require_once APPPATH . 'libraries/api/Api_channel_fields.php';

        $api = new Api_channel_fields();
        $handler = \Mockery::mock();
        $api->field_types['text'] = $handler;
        $api->global_settings = ['text' => []];
        $ids = [null, 0, 7];
        foreach ($ids as $id) {
            $name = 'field_' . $id;
            $api->set_settings($id, ['field_type' => 'text', 'field_name' => $name]);
        }

        foreach ($ids as $id) {
            $name = 'field_' . $id;
            $settings = ['field_type' => 'text', 'field_name' => $name];
            $this->assertSame($settings, $api->get_settings($id));
            $handler->shouldReceive('_init')->once()->with([
                'settings' => $settings,
                'field_id' => $id,
                'field_name' => $name,
            ]);
            $this->assertSame($handler, $api->setup_handler($id, true));
        }
        $this->assertFalse((new Api_channel_fields())->setup_handler(null, true));
    }

    /**
     * Keep both a blank and a populated status when they are available to the layout.
     *
     * @return void
     */
    public function testStatusCanBeBlankOrPopulated()
    {
        foreach ([null, '', 'open'] as $status) {
            $field = $this->createMock(FieldDisplay::class);
            $field->method('getId')->willReturn('status');
            $field->method('getData')->willReturn($status);
            $field->method('get')->with('field_list_items')->willReturn(['' => null, 'open' => 'Open']);

            $tab = new LayoutTab('publish', 'Publish');
            $tab->addField($field);
            $this->assertSame([$field], $tab->getFields());
        }
    }
}
