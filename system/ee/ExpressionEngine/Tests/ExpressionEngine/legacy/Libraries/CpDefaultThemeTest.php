<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Tests\ExpressionEngine\legacy\Libraries;

use DOMDocument;
use ExpressionEngine\Core\Provider;
use ExpressionEngine\Service\View\View;
use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CpDefaultThemeTest extends TestCase
{
    private $config;
    private $cp;

    protected function setUp(): void
    {
        ee()->resetMocks();

        if (! defined('APP_VER')) {
            define('APP_VER', '7.6.0');
        }
        if (! defined('PATH_CP_GBL_IMG')) {
            define('PATH_CP_GBL_IMG', '/themes/ee/cp/img/');
        }
        if (! defined('URL_THEMES')) {
            define('URL_THEMES', '/themes/ee/');
        }
        if (! defined('PATH_JAVASCRIPT_BUILD')) {
            define('PATH_JAVASCRIPT_BUILD', '/tmp/ee-js-build/');
        }
        if (! defined('PATH_THEMES_GLOBAL_ASSET')) {
            define('PATH_THEMES_GLOBAL_ASSET', '/tmp/ee-asset/');
        }
        if (! defined('PATH_JS')) {
            define('PATH_JS', 'src');
        }
        if (! defined('BASE')) {
            define('BASE', 'admin.php?');
        }
        if (! defined('AMP')) {
            define('AMP', '&amp;');
        }

        require_once SYSPATH . 'ee/ExpressionEngine/Boot/boot.common.php';
        require_once BASEPATH . 'libraries/Cp.php';

        $this->config = new \eeSingletonConfigMock();
        $this->config->resetConfig();
        ee()->setMock('config', $this->config);

        $router = new class {
            public function fetch_class()
            {
                return 'homepage';
            }
        };
        ee()->setMock('router', $router);

        $load = new class {
            public $vars = [];

            public function vars($vars)
            {
                $this->vars = array_merge($this->vars, $vars);
            }
        };
        ee()->setMock('load', $load);

        $output = new class {
            public $headers = [];

            public function set_header($header)
            {
                $this->headers[] = $header;
            }
        };
        ee()->setMock('output', $output);

        $this->cp = new \Cp();
        ee()->setMock('cp', $this->cp);
    }

    public function testGetDefaultThemeReturnsEmptyStringWhenUnset()
    {
        $this->assertSame('', $this->cp->getDefaultTheme());
    }

    /**
     * @dataProvider validThemeProvider
     */
    public function testGetDefaultThemeAcceptsValidThemes($configured, $expected)
    {
        $this->config->setItem('default_cp_theme', $configured);

        $this->assertSame($expected, $this->cp->getDefaultTheme());
    }

    public static function validThemeProvider(): array
    {
        return [
            'light' => ['light', 'light'],
            'dark' => ['dark', 'dark'],
            'slate' => ['slate', 'slate'],
            'contrast' => ['contrast', 'contrast'],
            'snow' => ['snow', 'snow'],
            'pink' => ['pink', 'pink'],
            'auto' => ['auto', 'auto'],
            'uppercase normalized' => ['DARK', 'dark'],
            'whitespace trimmed' => ['  Contrast  ', 'contrast'],
        ];
    }

    /**
     * @dataProvider invalidThemeProvider
     */
    public function testGetDefaultThemeRejectsInvalidValues($configured)
    {
        $this->config->setItem('default_cp_theme', $configured);

        $this->assertSame('', $this->cp->getDefaultTheme());
    }

    public static function invalidThemeProvider(): array
    {
        return [
            'empty string' => [''],
            'whitespace only' => ['   '],
            'unknown theme' => ['midnight'],
            'legacy ee2 default' => ['default'],
            'attribute injection attempt' => ['dark" onload="alert(1)'],
            'boolean false' => [false],
            'boolean true' => [true],
            'null' => [null],
            'integer' => [123],
            'array' => [['dark']],
        ];
    }

    public function testAutoDefaultIsAvailableOnControlPanelViewsOnly()
    {
        $this->setUpViewMocks();
        $this->config->setItem('default_cp_theme', ' AUTO ');

        $vars = [
            'cp_page_title' => 'Control Panel',
            'child_view' => '<form></form>',
            'focus_field' => 'username',
            'hide_sidebar' => true,
            'hide_topbar' => true,
        ];

        foreach (['_shared/header', '_templates/login', '_shared/iframe-modal'] as $view) {
            $html = $this->renderView($view, $vars);
            $this->assertSame('auto', $this->extractBodyElement($html)->getAttribute('data-theme'), $view);
            $this->assertStringContainsString('prefers-color-scheme: dark', $html, $view);
        }

        $html = $this->renderView('_shared/iframe-modal', $vars + ['pro_class' => 'pro-frontend-modal']);
        $this->assertFalse($this->extractBodyElement($html)->hasAttribute('data-theme'));
        $this->assertStringNotContainsString('prefers-color-scheme', $html);
    }

    public function testHeaderViewAppliesConfiguredDefaultTheme()
    {
        $this->setUpViewMocks();
        $this->config->setItem('default_cp_theme', 'contrast');

        $html = $this->renderView('_shared/header', [
            'cp_page_title' => 'Dashboard',
            'hide_sidebar' => true,
            'hide_topbar' => true,
        ]);

        $body = $this->extractBodyElement($html);
        $this->assertSame('contrast', $body->getAttribute('data-theme'));
        $this->assertStringContainsString("localStorage.getItem('theme')", $html);
    }

    public function testHeaderViewOmitsDataThemeWhenUnsetOrInvalid()
    {
        $this->setUpViewMocks();
        $this->config->setItem('default_cp_theme', 'not-a-theme');

        $html = $this->renderView('_shared/header', [
            'cp_page_title' => 'Dashboard',
            'hide_sidebar' => true,
            'hide_topbar' => true,
        ]);

        $body = $this->extractBodyElement($html);
        $this->assertFalse($body->hasAttribute('data-theme'));
    }

    public function testViewRespectsExplicitDefaultCpThemeVariableOverride()
    {
        $this->setUpViewMocks();
        $this->config->setItem('default_cp_theme', 'dark');

        $html = $this->renderView('_shared/header', [
            'cp_page_title' => 'Dashboard',
            'hide_sidebar' => true,
            'hide_topbar' => true,
            'default_cp_theme' => '  SLATE  ',
        ]);

        $body = $this->extractBodyElement($html);
        $this->assertSame('slate', $body->getAttribute('data-theme'));
    }

    /**
     * @dataProvider invalidThemeProvider
     */
    public function testViewRejectsInvalidThemeOverrides($override)
    {
        $this->setUpViewMocks();

        $html = $this->renderView('_templates/login', [
            'cp_page_title' => 'Log In',
            'child_view' => '<form></form>',
            'focus_field' => 'username',
            'default_cp_theme' => $override,
        ]);

        $this->assertFalse($this->extractBodyElement($html)->hasAttribute('data-theme'));
    }

    public function testLoginViewAppliesConfiguredDefaultTheme()
    {
        $this->setUpViewMocks();
        $this->config->setItem('default_cp_theme', 'dark');

        $html = $this->renderView('_templates/login', [
            'cp_page_title' => 'Log In',
            'child_view' => '<form></form>',
            'focus_field' => 'username',
        ]);

        $body = $this->extractBodyElement($html);
        $this->assertSame('dark', $body->getAttribute('data-theme'));
        $this->assertStringContainsString("localStorage.getItem('theme')", $html);
    }

    public function testLoginViewOmitsDataThemeWhenUnset()
    {
        $this->setUpViewMocks();

        $html = $this->renderView('_templates/login', [
            'cp_page_title' => 'Log In',
            'child_view' => '<form></form>',
            'focus_field' => 'username',
        ]);

        $body = $this->extractBodyElement($html);
        $this->assertFalse($body->hasAttribute('data-theme'));
    }

    public function testIframeModalViewAppliesDefaultThemeUnlessProFrontendModal()
    {
        $this->setUpViewMocks();
        $this->config->setItem('default_cp_theme', 'slate');

        $cpHtml = $this->renderView('_shared/iframe-modal', [
            'child_view' => '<div>Modal</div>',
            'hide_topbar' => true,
        ]);
        $cpBody = $this->extractBodyElement($cpHtml);
        $this->assertSame('slate', $cpBody->getAttribute('data-theme'));

        $proHtml = $this->renderView('_shared/iframe-modal', [
            'child_view' => '<div>Pro Modal</div>',
            'hide_topbar' => true,
            'pro_class' => 'pro-frontend-modal',
        ]);
        $proBody = $this->extractBodyElement($proHtml);
        $this->assertFalse($proBody->hasAttribute('data-theme'));

        $this->config->resetConfig();
        $unsetHtml = $this->renderView('_shared/iframe-modal', [
            'child_view' => '<div>Modal</div>',
            'hide_topbar' => true,
        ]);
        $unsetBody = $this->extractBodyElement($unsetHtml);
        $this->assertFalse($unsetBody->hasAttribute('data-theme'));
    }

    private function setUpViewMocks()
    {
        ee()->setMock('input', new class {
            public function cookie($name)
            {
                return false;
            }
        });

        ee()->setMock('lang', new class {
            public function code()
            {
                return 'en';
            }

            public function line($key)
            {
                return $key;
            }
        });

        ee()->setMock('view', new class {
            public function head_title($title)
            {
                return '<title>' . $title . '</title>';
            }

            public function head_link($href)
            {
                return '<link rel="stylesheet" href="' . $href . '">';
            }

            public function script_tag($src)
            {
                return '<script src="' . $src . '"></script>';
            }
        });

        ee()->setMock('extensions', new class {
            public function active_hook($name)
            {
                return false;
            }
        });

        ee()->setMock('uri', new class {
            public function segment($n)
            {
                return '';
            }
        });

        ee()->setMock('javascript', new class {
            public function get_global()
            {
                return '';
            }

            public function script_foot()
            {
                return '';
            }
        });

        ee()->setMock('pro:Access', new class {
            public function hasRequiredLicense()
            {
                return false;
            }

            public function requiresValidLicense()
            {
                return false;
            }
        });

        ee()->setMock('CP/Alert', new class {
            public function getAllBanners()
            {
                return '';
            }
        });

        ee()->setMock('CP/Modal', new class {
            public function getAllModals()
            {
                return [];
            }
        });

        ee()->setMock('CP/URL', new class {
            public function compile()
            {
                return 'admin.php?/cp/login/validate_password';
            }
        });
    }

    private function renderView($viewName, array $vars)
    {
        $provider = $this->createMock(Provider::class);
        $provider->method('getPath')->willReturn(SYSPATH . 'ee/ExpressionEngine');

        $view = new View($viewName, $provider);

        return $view->render($vars);
    }

    private function extractBodyElement($html)
    {
        $document = new DOMDocument();
        $this->assertTrue($document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING));
        $bodies = $document->getElementsByTagName('body');
        $this->assertSame(1, $bodies->length);

        return $bodies->item(0);
    }
}
