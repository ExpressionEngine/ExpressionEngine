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

    /**
     * Prefer enabled hooks, then hooks installed before the current upgrade.
     *
     * @param string $class
     * @return self|null
     */
    public static function getInstalledHook($class)
    {
        return ee('Model')->get('Extension')
            ->filter('class', $class)
            ->order('enabled', 'desc')
            ->order('extension_id', 'asc')
            ->first();
    }

    /**
     * Run the optional migration before marking the extension's hooks current.
     *
     * @param string $version
     * @param string|null $updaterClass
     * @return void
     * @throws \Throwable
     */
    public function updateVersion($version, $updaterClass = null)
    {
        if ($updaterClass) {
            $wasDisabled = ! $this->getProperty('enabled');

            try {
                $settings = $this->getProperty('settings');
                $updater = is_array($settings)
                    ? new $updaterClass($settings)
                    : new $updaterClass();
                $updater->update_extension($this->version);
            } finally {
                if ($wasDisabled) {
                    ee('db')->where('class', $this->class)->update('extensions', ['enabled' => 'n']);
                }
            }
        }

        ee('db')->where('class', $this->class)->update('extensions', ['version' => $version]);

        // Match the cache key used by EE_Extensions when loading hooks.
        ee()->extensions->version_numbers[ucfirst(strtolower($this->class))] = $version;
    }

    public function set__settings($settings)
    {
        $this->setRawProperty('settings', serialize($settings));
    }

    /**
     * Read the stored settings, treating a blank column as unset.
     *
     * @return mixed
     */
    public function get__settings()
    {
        if ($this->settings === '' || $this->settings === null) {
            return false;
        }

        return unserialize($this->settings);
    }
}

// EOF
