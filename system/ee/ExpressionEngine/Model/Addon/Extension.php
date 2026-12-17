<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Model\Addon;

use InvalidArgumentException;
use ExpressionEngine\Service\Model\Model;

/**
 * Extension Model
 */
class Extension extends Model
{
    protected static $_primary_key = 'extension_id';
    protected static $_table_name = 'extensions';

    protected static $_typed_columns = array(
        'enabled' => 'boolString'
    );

    protected $extension_id;
    protected $class;
    protected $method;
    protected $hook;
    protected $settings;
    protected $priority;
    protected $version;
    protected $enabled;

    /**
     * Marks the Extension as enabled
     */
    public function enable()
    {
        $this->setProperty('enabled', 'y');
    }

    /**
     * Marks the Extension as disabled
     */
    public function disable()
    {
        $this->setProperty('enabled', 'n');
    }

    public function set__settings($settings)
    {
        $this->setRawProperty('settings', serialize($settings));
    }

    public function get__settings()
    {
        if ($this->settings === null || $this->settings === '') {
            return [];
        }

        $settings = @unserialize($this->settings);

        // Unwrap legacy double-serialized array settings written by pre-fix Installer / migrations.
        if (is_string($settings) && $settings !== '') {
            $unwrapped = @unserialize($settings);
            if (is_array($unwrapped)) {
                return $unwrapped;
            }
        }

        return $settings;
    }
}

// EOF
