<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class OptionFieldtypeNullValueTest extends TestCase
{
    /**
     * Load the real fieldtypes in isolation from other fieldtype test stubs.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        require_once BASEPATH . 'fieldtypes/EE_Fieldtype.php';
        require_once PATH_ADDONS . 'select/ft.select.php';
        require_once PATH_ADDONS . 'radio/ft.radio.php';
        require_once BASEPATH . 'libraries/Functions.php';

        $functions = $this->getMockBuilder(EE_Functions::class)
            ->onlyMethods(['encode_ee_tags', 'prep_conditionals'])
            ->getMock();
        $functions->method('encode_ee_tags')->willReturnCallback(static function ($text) {
            return (string) $text;
        });
        $functions->method('prep_conditionals')->willReturnArgument(0);

        ee()->setMock('functions', $functions);
        ee()->setMock('typography', new class {
            public function parse_type($text, $prefs)
            {
                return $text;
            }
        });
        ee()->setMock('TMPL', new class {
            public function parse_variables_row($tagdata, $vars)
            {
                return ee()->functions->var_swap($tagdata, $vars);
            }
        });
    }

    /**
     * Reset the mocked ExpressionEngine services.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ee()->resetMocks();

        parent::tearDown();
    }

    /**
     * Render missing and populated option values without a deprecation.
     *
     * @dataProvider renderingMethods
     * @param string $class Fieldtype class to exercise.
     * @param string $method Public rendering method.
     * @param array $arguments Arguments following the field value.
     * @param string $format Expected output format with a placeholder for the label.
     * @return void
     */
    public function testOptionValuesRenderWithoutDeprecation($class, $method, $arguments, $format): void
    {
        $fieldtype = new $class();
        $fieldtype->settings['value_label_pairs'] = ['film' => 'Film', 0 => 'Zero'];

        set_error_handler(static function ($severity, $message, $file, $line) {
            throw new ErrorException($message, 0, $severity, $file, $line);
        }, E_DEPRECATED);

        try {
            $this->assertSame(sprintf($format, ''), $fieldtype->{$method}(null, ...$arguments));
            $this->assertSame(sprintf($format, 'Film'), $fieldtype->{$method}('film', ...$arguments));
            $this->assertSame(sprintf($format, 'Zero'), $fieldtype->{$method}('0', ...$arguments));

            $fieldtype->settings['value_label_pairs'][''] = 'Empty option';
            $this->assertSame(sprintf($format, 'Empty option'), $fieldtype->{$method}(null, ...$arguments));
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Provide the rendering entry points that look up option labels.
     *
     * @return array
     */
    public static function renderingMethods(): array
    {
        return [
            'Select tag pair' => [Select_ft::class, 'replace_tag', [[], '<span>{item:label}</span>'], '<span>%s</span>'],
            'Select table cell' => [Select_ft::class, 'renderTableCell', [1, null], '%s'],
            'Select label pair' => [Select_ft::class, 'replace_label', [[], '<span>{item:label}</span>'], '<span>%s</span>'],
            'Radio label pair' => [Radio_ft::class, 'replace_label', [[], '{item:label}'], '%s'],
        ];
    }
}
