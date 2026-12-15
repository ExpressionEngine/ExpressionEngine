<?php

namespace ExpressionEngine\Tests\legacy;

use PHPUnit\Framework\TestCase;

class XmlparserTest extends TestCase
{
    /**
     * Parse member XML and report malformed documents without parser cleanup notices.
     *
     * @return void
     */
    public function testMemberXmlParserHandlesSuccessAndFailureWithoutDeprecations()
    {
        require_once BASEPATH . 'libraries/Xmlparser.php';

        $parser = new \EE_XMLparser();
        $deprecations = [];
        set_error_handler(function ($level, $message) use (&$deprecations) {
            $deprecations[] = $message;
        }, E_DEPRECATED);

        try {
            $this->assertTrue($parser->parse_into_struct('<member><username>example</username></member>'));
            $this->assertSame('example', $parser->tagdata[$parser->index['username'][0]]['value']);
            $this->assertFalse($parser->parse_into_struct('<member>'));
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $deprecations);
    }
}
