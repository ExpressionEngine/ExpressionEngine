<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Tests\Addons\Url\FT;

use Mockery as m;
use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class UrlFtTest extends TestCase
{
    /** @var \Url_Ft */
    private $fieldtype;

    protected function setUp(): void
    {
        ee()->resetMocks();

        require_once SYSPATH . 'ee/legacy/fieldtypes/EE_Fieldtype.php';
        require_once PATH_ADDONS . 'url/ft.url.php';

        $lang = m::mock('EE_Lang');
        $lang->shouldReceive('loadfile')->with('fieldtypes')->andReturnNull();
        ee()->setMock('lang', $lang);

        $this->fieldtype = new \Url_Ft();
    }

    protected function tearDown(): void
    {
        ee()->resetMocks();
        m::close();
    }

    public function testValidateAcceptsValidTelUrisWhenTelAllowed(): void
    {
        $this->fieldtype->settings = [
            'allowed_url_schemes' => ['tel:'],
        ];

        $validNumbers = [
            'tel:+15555551234',
            'tel:+1-555-555-1234',
            'tel:+1 (555) 555-1234',
            'tel:555-555-1234',
            'tel:5555551234',
            'tel:911',
            'tel:988',
            'tel:411',
            'tel:0',
            'tel:12345',
            'tel:01234',
            'tel:65535',
            'tel:65536',
            'tel:80000',
            'tel:99999',
            'tel:100000',
            'tel:#31#5551234',
            'tel:*67',
            'tel:+1-555-555-1234;ext=123',
            'tel:555-1234;phone-context=+1',
            'tel:1-800-FLOWERS',
            'TEL:+15555551234',
            'Tel:911',
        ];

        foreach ($validNumbers as $value) {
            $this->assertTrue(
                $this->fieldtype->validate($value),
                "Expected {$value} to pass validation when tel: is allowed"
            );
        }
    }

    public function testValidateRejectsInvalidTelUrisWhenTelAllowed(): void
    {
        $this->fieldtype->settings = [
            'allowed_url_schemes' => ['tel:'],
        ];

        foreach ([
            'tel:',
            'tel:   ',
            "tel:+1555\n1234",
            "tel:+1555\r1234",
            "tel:+1555\01234",
            "tel:+15555551234\n",
            'tel://',
            'tel:///+15555551234',
        ] as $invalid) {
            $this->assertSame(
                'url_ft_invalid_url',
                $this->fieldtype->validate($invalid),
                "Expected {$invalid} to fail with url_ft_invalid_url"
            );
        }

        foreach (['tel:/12345', 'tel://+15555551234', 'tel://911', 'TEL://+15555551234'] as $wrongScheme) {
            $this->assertSame(
                'url_ft_invalid_url_scheme',
                $this->fieldtype->validate($wrongScheme),
                "Expected {$wrongScheme} to fail with url_ft_invalid_url_scheme when only tel: is allowed"
            );
        }
    }

    public function testValidateHandlesSmsUris(): void
    {
        $this->fieldtype->settings = [
            'allowed_url_schemes' => ['sms:'],
        ];

        $validSms = [
            'sms:+15555551234',
            'sms:+1-555-555-1234',
            'sms:+15555551234?body=Hello%20World',
            'sms:+15555551234,+15555556789?body=Hi',
            'sms:911',
            'sms:12345',
            'sms:65535',
            'sms:65536',
            'sms:99999',
            'sms:741741',
            'SMS:+15555551234',
            'Sms:12345',
        ];

        foreach ($validSms as $value) {
            $this->assertTrue(
                $this->fieldtype->validate($value),
                "Expected {$value} to pass validation when sms: is allowed"
            );
        }

        foreach (['sms:', 'sms:   ', "sms:+1555\n1234", "sms:+15555551234\n", 'sms://'] as $invalid) {
            $this->assertSame(
                'url_ft_invalid_url',
                $this->fieldtype->validate($invalid),
                "Expected {$invalid} to fail with url_ft_invalid_url"
            );
        }

        foreach (['sms:/12345', 'sms://+15555551234', 'tel:+15555551234'] as $wrongScheme) {
            $this->assertSame(
                'url_ft_invalid_url_scheme',
                $this->fieldtype->validate($wrongScheme),
                "Expected {$wrongScheme} to fail with url_ft_invalid_url_scheme when only sms: is allowed"
            );
        }
    }

    public function testValidateHandlesMailtoEdgeCases(): void
    {
        $this->fieldtype->settings = [
            'allowed_url_schemes' => ['mailto:'],
        ];

        foreach ([
            'mailto:user@example.com',
            'MAILTO:user@example.com',
            'mailto:user@example.com?subject=Hello&body=Test',
            'mailto:?subject=Share%20This',
        ] as $valid) {
            $this->assertTrue(
                $this->fieldtype->validate($valid),
                "Expected {$valid} to pass validation when mailto: is allowed"
            );
        }

        foreach ([
            'mailto:',
            'mailto:   ',
            "mailto:user@example.com\nBcc:evil@example.com",
            "mailto:user@example.com\r\n",
            "mailto:user@example.com\n",
        ] as $invalid) {
            $this->assertSame(
                'url_ft_invalid_url',
                $this->fieldtype->validate($invalid),
                "Expected {$invalid} to fail with url_ft_invalid_url"
            );
        }

        foreach (['mailto://user@example.com', 'mailto:/user@example.com', 'tel:+15555551234'] as $wrongScheme) {
            $this->assertSame(
                'url_ft_invalid_url_scheme',
                $this->fieldtype->validate($wrongScheme),
                "Expected {$wrongScheme} to fail with url_ft_invalid_url_scheme"
            );
        }
    }

    public function testValidatePreservesLegacyTelDoubleSlashAndKeepsSchemesDistinct(): void
    {
        // Legacy field with only tel:// configured continues accepting tel:// and rejects tel:
        $this->fieldtype->settings = [
            'allowed_url_schemes' => ['tel://'],
        ];

        foreach (['tel://+15555551234', 'tel://+1-555-555-1234', 'tel://911', 'tel://80000', 'TEL://+15555551234'] as $legacy) {
            $this->assertTrue(
                $this->fieldtype->validate($legacy),
                "Expected legacy value {$legacy} to remain valid when tel:// is allowed"
            );
        }

        foreach (['tel:+15555551234', 'tel:911', 'tel:65536', 'tel:'] as $modern) {
            $this->assertSame(
                'url_ft_invalid_url_scheme',
                $this->fieldtype->validate($modern),
                "Expected {$modern} to fail when only tel:// is allowed"
            );
        }

        // Transition state: both tel: and tel:// enabled on an existing field
        $this->fieldtype->settings = [
            'allowed_url_schemes' => ['tel:', 'tel://'],
        ];

        $this->assertTrue($this->fieldtype->validate('tel:+15555551234'));
        $this->assertTrue($this->fieldtype->validate('tel:911'));
        $this->assertTrue($this->fieldtype->validate('tel:65536'));
        $this->assertTrue($this->fieldtype->validate('tel://+15555551234'));
        $this->assertTrue($this->fieldtype->validate('tel://911'));
    }

    public function testValidateHandlesOtherSchemesHostPortStringsAndMissingSettings(): void
    {
        $this->fieldtype->settings = [
            'allowed_url_schemes' => ['http://', 'https://', '/', '//', 'mailto:'],
        ];

        $this->assertTrue($this->fieldtype->validate(''));
        $this->assertTrue($this->fieldtype->validate('http://example.com'));
        $this->assertTrue($this->fieldtype->validate('HTTPS://example.com/path'));
        $this->assertTrue($this->fieldtype->validate('/about'));
        $this->assertTrue($this->fieldtype->validate('/path:with:colons'));
        $this->assertTrue($this->fieldtype->validate('//example.com/about'));
        $this->assertTrue($this->fieldtype->validate('//example.com:8080/about'));
        $this->assertTrue($this->fieldtype->validate('mailto:user@example.com'));
        $this->assertTrue($this->fieldtype->validate('MAILTO:user@example.com'));

        foreach ([
            'tel:+15555551234',
            'tel://+15555551234',
            'sms:+15555551234',
            'localhost:8080',
            'example.com:8080',
            'example.com:8080/path',
            'http:example.com',
            'javascript:alert(1)',
            'data:text/html,test',
        ] as $disallowed) {
            $this->assertSame(
                'url_ft_invalid_url_scheme',
                $this->fieldtype->validate($disallowed),
                "Expected {$disallowed} to fail with url_ft_invalid_url_scheme"
            );
        }

        // Unset allowed_url_schemes should not throw a TypeError on PHP 8+
        $this->fieldtype->settings = [];
        $this->assertSame('url_ft_invalid_url_scheme', $this->fieldtype->validate('tel:+15555551234'));
        $this->assertSame('url_ft_invalid_url_scheme', $this->fieldtype->validate('sms:+15555551234'));
        $this->assertSame('url_ft_invalid_url_scheme', $this->fieldtype->validate('https://example.com'));
    }

    public function testDisplaySettingsShowsTelAndSmsAndHidesDeprecatedTelDoubleSlashWhenUnused(): void
    {
        // New channel field
        $form = $this->fieldtype->display_settings([]);
        $settings = $form['field_options_url']['settings'];

        $allowedChoices = $settings[0]['fields']['allowed_url_schemes']['choices'];
        $placeholderChoices = $settings[1]['fields']['url_scheme_placeholder']['choices'];

        $this->assertArrayHasKey('sms:', $allowedChoices);
        $this->assertSame('sms:', $allowedChoices['sms:']);
        $this->assertArrayHasKey('tel:', $allowedChoices);
        $this->assertSame('tel:', $allowedChoices['tel:']);
        $this->assertArrayNotHasKey('tel://', $allowedChoices);

        $this->assertArrayHasKey('sms:', $placeholderChoices);
        $this->assertArrayHasKey('tel:', $placeholderChoices);
        $this->assertArrayNotHasKey('tel://', $placeholderChoices);

        // Existing field that never enabled tel://
        $existingForm = $this->fieldtype->display_settings([
            'allowed_url_schemes' => ['http://', 'https://', 'mailto:'],
            'url_scheme_placeholder' => 'https://',
        ]);
        $existingChoices = $existingForm['field_options_url']['settings'][0]['fields']['allowed_url_schemes']['choices'];
        $this->assertArrayHasKey('sms:', $existingChoices);
        $this->assertArrayHasKey('tel:', $existingChoices);
        $this->assertArrayNotHasKey('tel://', $existingChoices);

        // New Grid column
        $this->fieldtype->_init(['content_type' => 'grid']);
        $gridForm = $this->fieldtype->display_settings([]);
        $gridChoices = $gridForm['field_options'][0]['fields']['allowed_url_schemes']['choices'];
        $this->assertArrayHasKey('sms:', $gridChoices);
        $this->assertArrayHasKey('tel:', $gridChoices);
        $this->assertArrayNotHasKey('tel://', $gridChoices);
    }

    public function testDisplaySettingsIncludesDeprecatedTelDoubleSlashOnlyWhenConfigured(): void
    {
        // Legacy field with tel:// in allowed_url_schemes
        $form = $this->fieldtype->display_settings([
            'allowed_url_schemes' => ['http://', 'https://', 'tel://'],
            'url_scheme_placeholder' => 'https://',
        ]);
        $settings = $form['field_options_url']['settings'];

        $allowedChoices = $settings[0]['fields']['allowed_url_schemes']['choices'];
        $placeholderChoices = $settings[1]['fields']['url_scheme_placeholder']['choices'];

        $this->assertArrayHasKey('sms:', $allowedChoices);
        $this->assertArrayHasKey('tel:', $allowedChoices);
        $this->assertArrayHasKey('tel://', $allowedChoices);
        $this->assertSame('tel:// (url_ft_deprecated_scheme)', $allowedChoices['tel://']);
        $this->assertArrayHasKey('tel://', $placeholderChoices);
        $this->assertSame('tel:// (url_ft_deprecated_scheme)', $placeholderChoices['tel://']);

        // Legacy field with tel:// only in url_scheme_placeholder
        $placeholderOnlyForm = $this->fieldtype->display_settings([
            'allowed_url_schemes' => ['tel:'],
            'url_scheme_placeholder' => 'tel://',
        ]);
        $placeholderOnlyChoices = $placeholderOnlyForm['field_options_url']['settings'][1]['fields']['url_scheme_placeholder']['choices'];
        $this->assertArrayHasKey('tel://', $placeholderOnlyChoices);
        $this->assertSame('tel:// (url_ft_deprecated_scheme)', $placeholderOnlyChoices['tel://']);

        // Legacy Grid column with tel://
        $this->fieldtype->_init(['content_type' => 'grid']);
        $gridForm = $this->fieldtype->display_settings([
            'allowed_url_schemes' => ['tel://'],
            'url_scheme_placeholder' => 'tel://',
        ]);
        $gridChoices = $gridForm['field_options'][0]['fields']['allowed_url_schemes']['choices'];
        $this->assertArrayHasKey('sms:', $gridChoices);
        $this->assertArrayHasKey('tel:', $gridChoices);
        $this->assertArrayHasKey('tel://', $gridChoices);
    }

    public function testSaveSettingsPreservesSmsTelAndLegacyTelDoubleSlash(): void
    {
        $saved = $this->fieldtype->save_settings([
            'allowed_url_schemes' => ['sms:', 'tel:', 'tel://'],
            'url_scheme_placeholder' => 'sms:',
            'unrelated_key' => 'ignored',
        ]);

        $this->assertSame([
            'allowed_url_schemes' => ['sms:', 'tel:', 'tel://'],
            'url_scheme_placeholder' => 'sms:',
        ], $saved);
    }

    public function testSaveAndReplaceTagPreserveStoredValuesVerbatim(): void
    {
        $functions = m::mock('EE_Functions');
        $functions->shouldReceive('encode_ee_tags')->andReturnUsing(function ($value) {
            return $value;
        });
        ee()->setMock('functions', $functions);

        foreach (['tel:+1-555-555-1234', 'tel:911', 'tel://+15555551234', 'sms:+15555551234', 'sms:741741'] as $value) {
            $saved = $this->fieldtype->save($value);
            $this->assertSame($value, $saved);
            $this->assertSame($value, $this->fieldtype->replace_tag($saved));
        }
    }
}

// EOF
