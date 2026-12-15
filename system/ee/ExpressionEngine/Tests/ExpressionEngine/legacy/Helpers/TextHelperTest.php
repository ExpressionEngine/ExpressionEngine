<?php

use PHPUnit\Framework\TestCase;

class TextHelperTest extends TestCase
{
    /**
     * Decode valid decimal entities and preserve surrogate or out-of-range code points.
     *
     * @return void
     */
    public function testNumericEntityDecoding()
    {
        require_once APPPATH . 'helpers/text_helper.php';

        $input = '&#65;&#233;&#8364;&#128512;&#131072;&#1114111;';
        $this->assertSame("A\xC3\xA9\xE2\x82\xAC\xF0\x9F\x98\x80\xF0\xA0\x80\x80\xF4\x8F\xBF\xBF", entities_to_ascii($input));
        $invalid = '&#55296;&#57343;&#1114112;';
        $this->assertSame($invalid, entities_to_ascii($invalid));
        $this->assertSame('&A', entities_to_ascii('&amp;&#65;'));
        $this->assertSame('&amp;A', entities_to_ascii('&amp;&#65;', false));
    }
}
