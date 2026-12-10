<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2023, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Controller\Design {

    /**
     * Capture a group controller error response in these unit tests.
     *
     * @param string $message
     * @param int $status
     * @return void
     * @throws \RuntimeException
     */
    function show_error($message, $status = 500)
    {
        throw new \RuntimeException($message, $status);
    }
}

namespace ExpressionEngine\Tests\Controllers\Design {


use PHPUnit\Framework\TestCase;

class GroupTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once(APPPATH . 'core/Controller.php');
    }

    public function testRoutableMethods()
    {
        $controller_methods = array();

        foreach (get_class_methods('ExpressionEngine\Controller\Design\Group') as $method) {
            $method = strtolower($method);
            if (strncmp($method, '_', 1) != 0) {
                $controller_methods[] = $method;
            }
        }

        sort($controller_methods);

        $this->assertEquals(array('create', 'edit', 'remove'), $controller_methods);
    }

    /**
     * Validate the request method and group name before loading a template group.
     *
     * @dataProvider invalidRemovalRequests
     * @param string $method
     * @param string $name
     * @param string $expectedMessage
     * @param int $expectedStatus
     * @return void
     */
    public function testRemovalRequiresPostAndGroupName($method, $name, $expectedMessage, $expectedStatus)
    {
        $permission = $this->getMockBuilder(\stdClass::class)->addMethods(['can'])->getMock();
        $permission->method('can')->with('delete_template_groups')->willReturn(true);
        $request = $this->getMockBuilder(\stdClass::class)->addMethods(['method'])->getMock();
        $request->expects($this->any())->method('method')->willReturn($method);
        $input = $this->getMockBuilder(\stdClass::class)->addMethods(['post'])->getMock();
        $input->method('post')->with('group_name')->willReturn($name);
        ee()->setMock('Permission', $permission);
        ee()->setMock('Request', $request);
        ee()->setMock('input', $input);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($expectedMessage);
        $this->expectExceptionCode($expectedStatus);
        $group = new \ReflectionClass(\ExpressionEngine\Controller\Design\Group::class);
        try {
            $group->newInstanceWithoutConstructor()->remove();
        } finally {
            ee()->resetMocks();
        }
    }

    /**
     * Supply invalid removal requests from an otherwise authorized member.
     *
     * @return array
     */
    public static function invalidRemovalRequests()
    {
        return [
            ['GET', 'news', 'unauthorized_access', 403],
            ['POST', '', 'group_not_found', 500],
        ];
    }
}

}
