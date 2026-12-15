<?php

require_once APPPATH . 'helpers/string_helper.php';

use PHPUnit\Framework\TestCase;

class StringHelperTest extends TestCase
{
    /**
     * Preserve the integer range of the basic random-string mode.
     *
     * @return void
     */
    public function testBasicRandomStringReturnsAnInteger()
    {
        $value = random_string('basic');

        $this->assertIsInt($value);
        $this->assertGreaterThanOrEqual(0, $value);
        $this->assertLessThanOrEqual(mt_getrandmax(), $value);
    }

    /**
     * Preserve the format and length of each supported random-string mode.
     *
     * @dataProvider randomStringFormatProvider
     * @param string $type Random-string mode.
     * @param int $length Requested length.
     * @param string $pattern Expected character pattern.
     * @param int $expectedLength Expected result length.
     * @return void
     */
    public function testRandomStringReturnsExpectedFormats($type, $length, $pattern, $expectedLength)
    {
        $value = random_string($type, $length);

        $this->assertMatchesRegularExpression($pattern, $value);
        $this->assertSame($expectedLength, strlen($value));
    }

    /**
     * Supply formats, requested lengths, and expected output patterns.
     *
     * @return array
     */
    public function randomStringFormatProvider()
    {
        return array(
            'alpha' => array('alpha', 12, '/^[a-zA-Z]{12}$/', 12),
            'alnum' => array('alnum', 12, '/^[a-zA-Z0-9]{12}$/', 12),
            'numeric' => array('numeric', 12, '/^[0-9]{12}$/', 12),
            'nozero' => array('nozero', 12, '/^[1-9]{12}$/', 12),
            'unique' => array('unique', 8, '/^[a-f0-9]{32}$/', 32),
            'md5' => array('md5', 8, '/^[a-f0-9]{32}$/', 32),
            'encrypt' => array('encrypt', 8, '/^[a-f0-9]{40}$/', 40),
            'sha1' => array('sha1', 8, '/^[a-f0-9]{40}$/', 40),
        );
    }

    /**
     * Honor the excluded characters when choosing from the alphabet.
     *
     * @return void
     */
    public function testAntipoolRemovesCharactersFromRandomPool()
    {
        $this->assertSame('BBBBBBBBBB', random_string('alpha', 10, 'abcdefghijklmnopqrstuvwxyzACDEFGHIJKLMNOPQRSTUVWXYZ'));
    }

    /**
     * Check that the token formats avoid time-based unique IDs.
     *
     * @return void
     */
    public function testTokenFormattedRandomStringsDoNotUseUniqid()
    {
        $function = new ReflectionFunction('random_string');
        $source = implode('', array_slice(
            file($function->getFileName()),
            $function->getStartLine() - 1,
            $function->getEndLine() - $function->getStartLine() + 1
        ));

        $this->assertStringNotContainsString('uniqid(', $source);
    }
}
