<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Service\Addon;

use ExpressionEngine\Model\Addon\Extension;

/**
 * Run an add-on upgrade in the same order from the CP and CLI.
 */
class Updater
{
    private $addon;
    private $version;
    private $pending;

    /**
     * Resume only work belonging to the installed package's target release.
     *
     * @param Addon $addon
     */
    public function __construct($addon)
    {
        $this->addon = $addon;
        $this->version = $addon->getVersion();
        $this->pending = self::pending($addon);
    }

    /**
     * Keep the global config key within the 64-character column limit.
     *
     * @param Addon $addon
     * @return string
     */
    private static function key($addon)
    {
        return 'pending_addon_update_' . sha1($addon->getPrefix());
    }

    /**
     * Read the saved step from the global preferences already loaded by EE.
     *
     * @param Addon $addon
     * @return array|null
     */
    public static function pending($addon)
    {
        $value = ee()->config->item(self::key($addon));
        if (! $value) {
            return null;
        }

        $pending = json_decode($value, true);

        return isset($pending['step']) && ($pending['target'] ?? null) === $addon->getVersion() ? $pending : null;
    }

    /**
     * Discard saved progress on success or uninstall.
     *
     * @param Addon $addon
     * @return void
     */
    public static function clear($addon)
    {
        $key = self::key($addon);
        if (ee()->config->item($key)) {
            ee('db')->delete('config', ['site_id' => 0, 'key' => $key]);
            ee()->config->set_item($key, null);
        }
    }

    /**
     * Save the original version before an updater can change its own rows.
     *
     * @param string $step
     * @param string|null $from
     * @return void
     */
    private function record($step, $from = null)
    {
        $key = self::key($this->addon);
        $where = ['site_id' => 0, 'key' => $key];
        $value = json_encode(['target' => $this->version, 'step' => $step, 'from' => $from]);
        if (ee()->config->item($key)) {
            ee('db')->update('config', ['value' => $value], $where);
        } else {
            ee('db')->insert('config', $where + ['value' => $value]);
        }
        ee()->config->set_item($key, $value);
    }

    /**
     * Use the original version if a failed migration changed its own row.
     *
     * @param string $step
     * @param string|null $installed
     * @return string|null The version to migrate from, or null if no work is due.
     */
    private function fromVersion($step, $installed)
    {
        if ($installed === null) {
            return null;
        }

        if (($this->pending['step'] ?? null) === $step) {
            $installed = $this->pending['from'] ?? $installed;
        }

        return version_compare($installed, $this->version, '<') ? $installed : null;
    }

    /**
     * Run the remaining installed components, leaving a failed step available for retry.
     *
     * @param bool $controlPanel
     * @return bool Whether the update finished.
     * @throws \Throwable
     */
    public function run($controlPanel = false)
    {
        $addon = $this->addon;
        ee()->load->add_package_path($addon->getPath());

        try {
            ee()->lang->loadfile($addon->getPrefix(), '', false);
            if (! $this->pending) {
                $addon->updateConsentRequests();
            }

            $steps = ['module'];
            foreach ($addon->getFieldtypeNames() as $name => $label) {
                $steps[] = 'fieldtype:' . $name;
            }
            $steps = array_merge($steps, ['extension', 'plugin', 'widgets', 'prolets']);
            $start = array_search($this->pending['step'] ?? 'module', $steps, true);

            foreach (array_slice($steps, (int) $start) as $step) {
                switch ($step) {
                    case 'module':
                        $this->updateModule();
                        break;
                    case 'extension':
                        if (! $this->updateExtension($controlPanel)) {
                            return false;
                        }
                        break;
                    case 'plugin':
                        $this->updatePlugin($controlPanel);
                        break;
                    case 'widgets':
                        $this->record($step);
                        $addon->updateDashboardWidgets();
                        break;
                    case 'prolets':
                        $this->record($step);
                        $addon->updateProlets();
                        break;
                    default:
                        $this->updateFieldtype(substr($step, strlen('fieldtype:')));
                }
            }

            self::clear($addon);

            return true;
        } finally {
            ee()->load->remove_package_path($addon->getPath());
        }
    }

    /**
     * Leave the installed version alone when the module reports no work.
     *
     * @return void
     * @throws \Throwable
     */
    private function updateModule()
    {
        if (! $this->addon->hasModule() || ! $this->addon->hasInstaller()) {
            return;
        }

        $module = ee('Model')->get('Module')->filter('module_name', ucfirst($this->addon->getPrefix()))->first();
        $from = $this->fromVersion('module', $module->module_version ?? null);
        if ($from === null) {
            return;
        }

        $this->record('module', $from);
        $class = $this->addon->getInstallerClass();
        if ((new $class())->update($from) !== false) {
            $module->module_version = $this->version;
            $module->save();
        }
    }

    /**
     * Read the version after construction and reload the row if the updater replaced it.
     *
     * @param string $name
     * @return void
     * @throws \Throwable
     */
    private function updateFieldtype($name)
    {
        $step = 'fieldtype:' . $name;
        $query = ee('Model')->get('Fieldtype')->filter('name', $name);
        $installed = $query->first()->version ?? null;
        $from = $this->fromVersion($step, $installed);
        if ($from === null) {
            return;
        }

        $this->record($step, $from);
        ee()->load->library('api');
        ee()->legacy_api->instantiate('channel_fields');
        ee()->api_channel_fields->include_handler($name);
        $handler = ee()->api_channel_fields->setup_handler($name, true);

        // A constructor can finish the migration, even on a retry.
        $fieldtype = $query->first();
        $version = $fieldtype->version ?? null;
        if ($version === $installed) {
            $version = $from;
        }
        if ($version === null || version_compare($version, $this->version, '>=')) {
            return;
        }

        // The migration must receive the stored version, unmodified by field data hooks.
        if (method_exists($handler, 'update')) {
            if ($version !== $from) {
                $this->record($step, $version);
            }

            ee()->load->add_package_path($this->addon->getPath(), false);
            try {
                if ($handler->update($version) === false) {
                    return;
                }
            } finally {
                ee()->load->remove_package_path($this->addon->getPath());
            }

            $fieldtype = $query->first();
        }

        if ($fieldtype && version_compare($fieldtype->version, $this->version, '<')) {
            $fieldtype->version = $this->version;
            $fieldtype->save();
        }
    }

    /**
     * Load an extension only after its prerequisites and installed hooks are known.
     *
     * @param bool $controlPanel
     * @return bool Whether extension processing is complete.
     * @throws \Throwable
     */
    private function updateExtension($controlPanel)
    {
        $addon = $this->addon;
        if (! $addon->hasExtension()) {
            return true;
        }

        $hook = Extension::getInstalledHook(ucfirst($addon->getPrefix()) . '_ext', $this->version);
        $from = $this->fromVersion('extension', $hook->version ?? null);
        if ($from === null) {
            return true;
        }

        $this->record('extension', $from);
        if ($controlPanel && ee()->config->item('allow_extensions') !== 'y') {
            return false;
        }

        $class = $addon->getExtensionClass();
        if (! class_exists($class)) {
            $file = $addon->getPath() . '/ext.' . $addon->getPrefix() . '.php';
            throw new \RuntimeException(str_replace(['%c', '%f'], [$class, $file], lang('extension_class_does_not_exist')));
        }

        $hook->version = $from;
        $hook->updateVersion($this->version, method_exists($class, 'update_extension') ? $class : null);

        return true;
    }

    /**
     * Refresh plugin metadata, retaining the CLI's support for newly added plugins.
     *
     * @param bool $controlPanel
     * @return void
     * @throws \Throwable
     */
    private function updatePlugin($controlPanel)
    {
        $addon = $this->addon;
        if (! $addon->hasPlugin()) {
            return;
        }

        $plugin = ee('Model')->get('Plugin')->filter('plugin_package', $addon->getPrefix())->first();
        if ($controlPanel && (! $plugin || version_compare($plugin->plugin_version, $this->version, '>='))) {
            return;
        }

        $this->record('plugin');
        $plugin = $plugin ?: ee('Model')->make('Plugin');
        $plugin->set([
            'plugin_name' => $addon->getName(),
            'plugin_package' => $addon->getPrefix(),
            'plugin_version' => $this->version,
            'is_typography_related' => $addon->get('plugin.typography') ? 'y' : 'n'
        ]);
        $plugin->save();
    }
}
