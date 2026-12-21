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

use ExpressionEngine\Library\Data\Collection;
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

    /**
     * Read the settings stored on this hook.
     *
     * @return mixed
     */
    public function get__settings()
    {
        if ($this->settings === null || $this->settings === '') {
            return [];
        }

        return @unserialize($this->settings);
    }

    /**
     * Find the earliest version still installed for this extension.
     *
     * @param Collection $hooks
     * @return string|null
     */
    public static function oldestVersion(Collection $hooks)
    {
        $oldest = null;
        foreach ($hooks as $hook) {
            if ($oldest === null || version_compare($hook->version, $oldest, '<')) {
                $oldest = $hook->version;
            }
        }

        return $oldest;
    }

    /**
     * Advance older hooks and restore a disabled extension after its updater ran.
     *
     * @param Collection $hooks
     * @param string $version
     * @param bool $wasDisabled
     * @return void
     * @throws \Throwable
     */
    public static function saveVersions(Collection $hooks, $version, $wasDisabled = false)
    {
        foreach ($hooks as $hook) {
            $upgrade = version_compare($version, $hook->version, '>');
            if ($upgrade) {
                $hook->setProperty('version', $version);
            }
            if ($wasDisabled) {
                $hook->disable();
            }
            if ($upgrade || $wasDisabled) {
                $hook->save();
            }
        }
    }

    /**
     * Prefer active settings because the Control Panel only updates enabled hooks.
     *
     * @param Collection $hooks
     * @param mixed $fallback
     * @return mixed
     */
    public static function savedSettings(Collection $hooks, $fallback = [])
    {
        $enabled = in_array(true, $hooks->pluck('enabled'), true);
        foreach ($hooks as $hook) {
            if ($hook->getProperty('enabled') !== $enabled || ! $hook->getRawProperty('settings')) {
                continue;
            }

            $settings = $hook->getProperty('settings');
            if ($settings === false || $settings === null || $settings === '') {
                continue;
            }

            // Accept legacy arrays internally while keeping the model getter's return type.
            if (is_string($settings) && strncmp($settings, 'a:', 2) === 0) {
                $unwrapped = @unserialize($settings);
                if (is_array($unwrapped)) {
                    return $unwrapped;
                }
            }

            return $settings;
        }

        return $fallback;
    }
}

// EOF
