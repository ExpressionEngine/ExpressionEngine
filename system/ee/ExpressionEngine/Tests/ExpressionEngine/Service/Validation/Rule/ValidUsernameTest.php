<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Tests\Service\Validation\Rule;

use ExpressionEngine\Service\Validation\Rule\ValidUsername;
use PHPUnit\Framework\TestCase;

if (! defined('USERNAME_MAX_LENGTH')) {
    define('USERNAME_MAX_LENGTH', 75);
}

if (! defined('PASSWORD_MAX_LENGTH')) {
    define('PASSWORD_MAX_LENGTH', 72);
}

class ValidUsernameTest extends TestCase
{
    private $loadedFiles = [];

    public function setUp(): void
    {
        $this->loadedFiles = [];

        $loadedFiles = &$this->loadedFiles;
        ee()->setMock('lang', new class($loadedFiles) {
            private $loadedFiles;

            public function __construct(&$loadedFiles)
            {
                $this->loadedFiles = &$loadedFiles;
            }

            public function loadfile($name)
            {
                $this->loadedFiles[] = $name;
            }

            public function line($key)
            {
                return $key;
            }
        });

        ee()->config->setItem('un_min_len', 10);
    }

    public function tearDown(): void
    {
        ee()->config->resetConfig();
        ee()->resetMocks();
    }

    public function testValidUsernamePassesAndLoadsMyaccountLang()
    {
        $rule = new ValidUsername();

        $this->assertTrue($rule->validate('username', 'validusername10'));
        $this->assertContains('myaccount', $this->loadedFiles);
        $this->assertSame('', $rule->getLanguageKey());
        $this->assertSame(['', []], $rule->getLanguageData());
    }

    public function testTooShortUsernameReturnsLanguageKeyAndMinLengthParam()
    {
        $rule = new ValidUsername();

        $this->assertFalse($rule->validate('username', 'short'));
        $this->assertContains('myaccount', $this->loadedFiles);
        $this->assertSame('username_too_short', $rule->getLanguageKey());
        $this->assertSame(['username_too_short', [10]], $rule->getLanguageData());

        $lang = [];
        require SYSPATH . 'ee/language/english/myaccount_lang.php';

        list($key, $params) = $rule->getLanguageData();
        $this->assertSame(
            'Your username must be at least 10 characters long',
            vsprintf($lang[$key], $params)
        );
    }

    public function testInvalidCharactersReturnsExpectedKeyWithoutParams()
    {
        $rule = new ValidUsername();

        $this->assertFalse($rule->validate('username', 'bad<username>'));
        $this->assertSame('invalid_characters_in_username', $rule->getLanguageKey());
        $this->assertSame(['invalid_characters_in_username', []], $rule->getLanguageData());
    }

    public function testTooLongUsernameReturnsExpectedKeyWithoutParams()
    {
        $rule = new ValidUsername();

        $this->assertFalse($rule->validate('username', str_repeat('a', USERNAME_MAX_LENGTH + 1)));
        $this->assertSame('username_too_long', $rule->getLanguageKey());
        $this->assertSame(['username_too_long', []], $rule->getLanguageData());
    }

    public function testReusedRuleResetsPreviousErrorParams()
    {
        $rule = new ValidUsername();

        $this->assertFalse($rule->validate('username', 'short'));
        $this->assertSame(['username_too_short', [10]], $rule->getLanguageData());

        $this->assertFalse($rule->validate('username', 'bad|username123'));
        $this->assertSame(['invalid_characters_in_username', []], $rule->getLanguageData());
    }
}

// EOF
