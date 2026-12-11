<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Service\Validation\Rule;

use ExpressionEngine\Service\Validation\ValidationRule;

/**
 * Username Validation Rule
 */
class ValidUsername extends ValidationRule
{
    protected $last_error = '';
    protected $last_error_params = array();

    public function validate($key, $username)
    {
        $username = (string) $username;
        $this->last_error = '';
        $this->last_error_params = array();

        ee()->lang->loadfile('myaccount');

        if (preg_match("/[\|'\"!<>\{\}]/", $username)) {
            $this->last_error = 'invalid_characters_in_username';
            return false;
        }

        // Is username min length correct?
        $un_length = ee()->config->item('un_min_len');
        if (strlen($username) < $un_length) {
            $this->last_error = 'username_too_short';
            $this->last_error_params = array($un_length);
            return false;
        }

        if (strlen($username) > USERNAME_MAX_LENGTH) {
            $this->last_error = 'username_too_long';
            return false;
        }

        return true;
    }

    public function getLanguageKey()
    {
        return $this->last_error;
    }

    public function getLanguageData()
    {
        return array($this->getLanguageKey(), $this->last_error_params);
    }
}

// EOF
