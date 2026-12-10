<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2023, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Tests\Controllers\Utilities;

use ExpressionEngine\Controller\Utilities\MemberImport;
use ExpressionEngine\Controller\Utilities\UtilitiesShowErrorException;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/UtilitiesTestHelper.php';

class MemberImportTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once(APPPATH . 'core/Controller.php');
    }

    public function testRoutableMethods()
    {
        $controller_methods = array();

        foreach (get_class_methods('ExpressionEngine\Controller\Utilities\MemberImport') as $method) {
            $method = strtolower($method);
            if (strncmp($method, '_', 1) != 0) {
                $controller_methods[] = $method;
            }
        }

        sort($controller_methods);

        $this->assertEquals(array('createcustomfields', 'doimport', 'index', 'memberimportconfirm', 'processxml', 'validatexml'), $controller_methods);
    }

    /**
     * Clear the controller dependencies registered during each permission test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ee()->resetMocks();
        parent::tearDown();
    }

    /**
     * Supply every routable import action with its required arguments.
     *
     * @return array
     */
    public function importActions()
    {
        return [
            'form' => ['index', []],
            'confirmation' => ['memberImportConfirm', []],
            'processing' => ['processXml', []],
            'validation' => ['validateXml', [null]],
            'import' => ['doImport', []],
            'custom fields' => ['createCustomFields', []],
        ];
    }

    /**
     * Verify that Utilities access alone cannot run an import action.
     *
     * @dataProvider importActions
     * @param string $action
     * @param array $arguments
     * @return void
     */
    public function testUtilityAccessAloneIsInsufficient($action, array $arguments)
    {
        $controller = $this->makeControllerWithImportAccess(false);

        $this->expectException(UtilitiesShowErrorException::class);
        $this->expectExceptionCode(403);
        $controller->$action(...$arguments);
    }

    /**
     * Verify that an importer with both permissions reaches confirmation setup.
     *
     * @return void
     */
    public function testAuthorizedImporterReachesConfirmation()
    {
        $controller = $this->makeControllerWithImportAccess(true);
        $language = $this->getMockBuilder(\stdClass::class)->addMethods(['loadfile'])->getMock();
        $language->expects($this->once())->method('loadfile')->with('settings')
            ->willThrowException(new \RuntimeException('Loading confirmation settings'));
        ee()->setMock('lang', $language);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Loading confirmation settings');
        $controller->memberImportConfirm();
    }

    /**
     * Set the current member's import permission and construct the controller.
     *
     * @param bool $canImport
     * @return MemberImport
     */
    private function makeControllerWithImportAccess($canImport)
    {
        $permissions = $this->getMockBuilder(\stdClass::class)->addMethods(['can'])->getMock();
        $permissions->method('can')->willReturnMap([
            ['access_utilities', true],
            ['access_import', $canImport],
        ]);
        ee()->setMock('Permission', $permissions);

        return (new \ReflectionClass(MemberImport::class))->newInstanceWithoutConstructor();
    }
}
