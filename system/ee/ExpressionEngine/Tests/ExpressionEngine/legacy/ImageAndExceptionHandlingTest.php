<?php

namespace ExpressionEngine\Tests\legacy;

use PHPUnit\Framework\TestCase;

class ImageAndExceptionHandlingTest extends TestCase
{
    /**
     * Render legacy CAPTCHA images with fractional input positions and validate the output.
     *
     * @return void
     */
    public function testCaptchaFontModesProduceJpegsWithoutDeprecations()
    {
        if (! function_exists('imagejpeg')) {
            $this->markTestSkipped('GD with JPEG support is required.');
        }

        require_once BASEPATH . 'helpers/captcha_helper.php';
        $directory = sys_get_temp_dir() . '/ee-captcha-' . uniqid('', true) . '/';
        mkdir($directory);
        $fonts = [''];
        if (function_exists('imagettftext')) {
            $fonts[] = BASEPATH . 'fonts/texb.ttf';
        }

        $results = [];
        set_error_handler(static function ($severity, $message) {
            throw new \ErrorException($message, 0, $severity);
        }, E_DEPRECATED);
        try {
            foreach ($fonts as $font) {
                $result = create_captcha([
                    'word' => 'example',
                    'img_path' => $directory,
                    'img_url' => '/captcha/',
                    'img_width' => 153,
                    'img_height' => 31,
                    'font_path' => $font
                ]);
                $image = getimagesize($directory . $result['time'] . '.jpg');
                $results[] = [$result['word'], $image[0], $image[1], $image[2]];
            }
        } finally {
            restore_error_handler();
            foreach (glob($directory . '*.jpg') as $file) {
                unlink($file);
            }
            rmdir($directory);
        }

        $this->assertSame(array_fill(0, count($fonts), ['example', 153, 31, IMAGETYPE_JPEG]), $results);
    }

    /**
     * Normalize numeric image options supplied by HTML forms.
     *
     * @return void
     */
    public function testImageOffsetsAreIntegersForEachBackend()
    {
        require_once BASEPATH . 'libraries/Image_lib.php';

        $image = new \EE_Image_lib();
        $this->assertTrue($image->initialize([
            'source_image' => SYSPATH . 'ee/ExpressionEngine/Tests/support/test.png',
            'width' => '15',
            'height' => '10',
            'x_axis' => '0',
            'y_axis' => '2',
            'wm_hor_offset' => '-5',
            'wm_opacity' => '75'
        ]));
        $this->assertSame(0, $image->x_axis);
        $this->assertSame(2, $image->y_axis);
        $this->assertSame(-5, $image->wm_hor_offset);
        $this->assertSame(75, $image->wm_opacity);
    }

    /**
     * Retain the source dimensions and the legacy quality defaults for optional fields.
     *
     * @dataProvider imageOptions
     * @param string|null $dimension Value supplied for each optional dimension.
     * @param string|null $quality Requested output quality.
     * @param int|string $expectedQuality Normalized image quality.
     * @return void
     */
    public function testOptionalImageConfiguration($dimension, $quality, $expectedQuality)
    {
        require_once BASEPATH . 'libraries/Image_lib.php';

        $image = new \EE_Image_lib();
        $this->assertTrue($image->initialize([
            'source_image' => SYSPATH . 'ee/ExpressionEngine/Tests/support/test.png',
            'width' => $dimension,
            'height' => $dimension,
            'quality' => $quality
        ]));
        $this->assertSame($image->orig_width, $image->width);
        $this->assertSame($image->orig_height, $image->height);
        $this->assertSame($expectedQuality, $image->quality);
    }

    /**
     * Supply optional image settings as submitted by forms and add-ons.
     *
     * @return array
     */
    public static function imageOptions()
    {
        return [
            'blank settings' => ['', '', 90],
            'null settings' => [null, null, 90],
            'percentage quality' => ['', '75%', '75'],
            'explicit minimum quality' => [null, '0', '0'],
            'non-numeric quality' => ['', 'automatic', 90]
        ];
    }

    /**
     * Render a startup notice before the request type is available.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     * @return void
     */
    public function testPhpErrorBeforeRequestTypeIsDefined()
    {
        $this->assertFalse(defined('REQ'));
        require_once BASEPATH . 'core/Exceptions.php';

        $this->expectOutputRegex('/<h2>Early startup notice<\/h2>/');
        $exceptions = new \EE_Exceptions();
        $exceptions->show_php_error(E_NOTICE, 'Early startup notice', __FILE__, __LINE__);
    }

    /**
     * Exercise the terminating exception handler in a separate PHP process.
     *
     * @dataProvider exceptionRequests
     * @param string $mode Request and session state.
     * @param string $text Expected response text.
     * @param bool $private Whether diagnostic details must stay in the log.
     * @return void
     */
    public function testExceptionResponse($mode, $text, $private)
    {
        $fixture = SYSPATH . 'ee/ExpressionEngine/Tests/support/show_exception.inc';
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($fixture) . ' ' . escapeshellarg($mode) . ' 2>&1', $lines, $status);
        $output = implode("\n", $lines);
        $this->assertSame($mode === 'cli' ? 1 : 0, $status, $output);
        $this->assertStringContainsString($text, $output);
        if ($private) {
            $this->assertStringContainsString('Recorded diagnostic', $output);
            $this->assertStringNotContainsString('Test diagnostic detail', $output);
            $this->assertStringNotContainsString('"trace"', $output);
        }
    }

    /**
     * Supply guest, debugging, installation, and CLI request contexts.
     *
     * @return array
     */
    public static function exceptionRequests()
    {
        return [
            'guest' => ['guest', 'Please contact the site administrator', true],
            'guest JSON' => ['guest-json', '{"messageType":"error","message":"An unexpected error occurred."}', true],
            'debug JSON' => ['debug', 'Test diagnostic detail', false],
            'installer JSON' => ['installer', 'Test diagnostic detail', false],
            'member JSON' => ['member', 'Test diagnostic detail', false],
            'CLI' => ['cli', "RuntimeException caught:\nTest diagnostic detail", false]
        ];
    }
}
