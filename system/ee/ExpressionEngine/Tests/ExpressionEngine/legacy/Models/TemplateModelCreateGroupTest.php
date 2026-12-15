<?php

use PHPUnit\Framework\TestCase;

require_once BASEPATH . 'core/Model.php';
require_once BASEPATH . 'models/template_model.php';

class TemplateModelCreateGroupTest extends TestCase
{
    /**
     * Check the creator role association for CP creation and frontend discovery.
     *
     * @dataProvider creationContexts
     * @param bool $grantCreatorAccess
     * @return void
     */
    public function testCreatorRoleAssignment($grantCreatorAccess)
    {
        $data = ['group_name' => 'news', 'group_order' => 1, 'is_site_default' => 'n', 'site_id' => 1];
        $expected = [['template_groups', $data]];
        if ($grantCreatorAccess) {
            $expected[] = ['template_groups_roles', ['role_id' => 9, 'template_group_id' => 42]];
        }

        $db = $this->getMockBuilder(\stdClass::class)->addMethods(['insert', 'insert_id'])->getMock();
        $db->expects($this->exactly(count($expected)))->method('insert')->withConsecutive(...$expected);
        $db->method('insert_id')->willReturn(42);
        ee()->setMock('db', $db);
        $permission = $this->getMockBuilder(\stdClass::class)->addMethods(['isSuperAdmin'])->getMock();
        $permission->method('isSuperAdmin')->willReturn(false);
        ee()->setMock('Permission', $permission);
        ee()->session->setUserdata('member_id', 7);
        ee()->session->setUserdata('group_id', 9);

        $model = new Template_model();
        try {
            $group = $grantCreatorAccess ? $model->create_group($data) : $model->create_group($data, false);
            $this->assertSame(42, $group);
        } finally {
            ee()->resetMocks();
            ee()->session->resetUserdata();
        }
    }

    /**
     * Supply CP registration and frontend discovery contexts.
     *
     * @return array
     */
    public static function creationContexts()
    {
        return ['control panel' => [true], 'frontend discovery' => [false]];
    }
}
