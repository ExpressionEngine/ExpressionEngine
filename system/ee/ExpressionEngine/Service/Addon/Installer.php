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

/**
 * Add-on Installer Service
 */
class Installer
{
    public $addon;
    public $shortname;
    public $has_cp_backend = 'n';
    public $has_publish_fields = 'n';
    public $version;
    public $actions = []; //module actions
    public $settings = []; //extension settings
    public $methods = []; //extensions methods
    public $install_errors = []; //errors raised during install

    public function __construct($settings = [])
    {
        $this->shortname = strtolower(str_replace(['_upd', '_ext'], '', get_class($this)));
        $this->addon = ee('Addon')->get($this->shortname);
        $this->settings = $settings;
        $this->version = $this->addon->getVersion();
    }

    /**
     * Module installer
     * @return bool
     */
    public function install()
    {
        $classname = $this->addon->getModuleClass();

        ee('Model')->make('Module', [
            'module_name' => $classname,
            'module_version' => $this->addon->getVersion(),
            'has_cp_backend' => $this->has_cp_backend,
            'has_publish_fields' => $this->has_publish_fields,
        ])->save();

        // Loop through each action and install it
        foreach ($this->actions as $action) {
            if (!isset($action['class'])) {
                $action['class'] = $classname;
            }
            ee('Model')->make('Action', $action)->save();
        }

        // Install ext hooks
        $this->activate_extension();

        ee('Migration')->migrateAllByType($this->shortname);

        ee()->db->data_cache = []; // Reset the cache so it will re-fetch a list of tables

        return true;
    }

    /**
     * Module updater
     * @return bool
     */
    public function update($current = '')
    {
        if ($current == '' or version_compare($current, $this->version, '==')) {
            return false;
        }

        $classname = $this->addon->getModuleClass();

        // Loop through each action and insert it if it doesnt exist, update if it does
        foreach ($this->actions as $action) {
            if (!isset($action['class'])) {
                $action['class'] = $classname;
            }

            $actionModel = ee('Model')->get('Action')
                ->filter('class', $action['class'])
                ->filter('method', $action['method'])
                ->first();

            if (!empty($actionModel)) {
                $actionModel->set($action)->save();
            } else {
                ee('Model')->make('Action', $action)->save();
            }
        }

        // Run the ext updater
        $this->activate_extension();

        ee('Migration')->migrateAllByType($this->shortname);

        return true;
    }

    /**
     * Module uninstaller
     * @return bool
     */
    public function uninstall()
    {
        $classname = $this->addon->getModuleClass();

        ee('Migration')->rollbackAllByType($this->shortname, false);

        ee('Model')
            ->get('Module')
            ->filter('module_name', $classname)
            ->delete();

        if ($this->addon->hasControlPanel()) {
            ee('Model')
                ->get('Module')
                ->filter('module_name', $this->addon->getControlPanelClass())
                ->delete();
        }

        foreach ($this->actions as $action) {
            if (!isset($action['class'])) {
                $action['class'] = $classname;
            }
            ee('Model')
                ->get('Action')
                ->filter('class', $action['class'])
                ->filter('method', $action['method'])
                ->delete();
        }

        $this->disable_extension();

        return true;
    }

    /**
     * Extension installer
     * @return bool
     */
    public function activate_extension()
    {
        return $this->registerExtensionHooks();
    }

    /**
     * Register declared extension hooks without overwriting existing installed state.
     *
     * @return bool Whether the add-on provides an extension.
     */
    protected function registerExtensionHooks()
    {
        if (! $this->addon->hasExtension()) {
            return false;
        }

        if (empty($this->methods)) {
            return true;
        }

        $class = $this->addon->getExtensionClass();
        $installed = ee('Model')->get('Extension')
            ->filter('class', $class)
            ->order('extension_id', 'asc')
            ->all();

        $unmatched = $installed->asArray();
        $firstInstalled = $installed->first();
        $extensionEnabled = ! $firstInstalled || in_array(true, $installed->pluck('enabled'), true);

        // Pass 1: Keep exact (hook, method, priority) matches untouched.
        $occupied = [];
        $pending = [];
        foreach ($this->methods as $method) {
            $decl = [
                'hook' => $method['hook'],
                'method' => $method['method'] ?? $method['hook'],
                'priority' => (int) ($method['priority'] ?? 10),
                'enabled' => $this->isDeclaredHookEnabled($method),
            ];

            $matched = false;
            foreach ($unmatched as $key => $row) {
                if (
                    $row->hook === $decl['hook']
                    && $row->method === $decl['method']
                    && (int) $row->priority === $decl['priority']
                ) {
                    $occupied[$row->hook][(int) $row->priority] = true;
                    unset($unmatched[$key]);
                    $matched = true;
                    break;
                }
            }

            if (! $matched) {
                $pending[] = $decl;
            }
        }

        // Pass 2: Pair remaining declarations with existing (hook, method) rows that moved, or mark as new.
        $moves = [];
        $inserts = [];
        foreach ($pending as $decl) {
            $moved = null;
            foreach ($unmatched as $key => $row) {
                if ($row->hook === $decl['hook'] && $row->method === $decl['method']) {
                    $moved = $row;
                    unset($unmatched[$key]);
                    break;
                }
            }

            if ($moved) {
                $moves[] = ['row' => $moved, 'priority' => $decl['priority']];
            } else {
                $inserts[] = $decl;
            }
        }

        // Pass 3: When the extension has no update_extension() handler, update unmatched rows
        // occupying a newly declared (hook, priority) slot in place so renamed methods still take effect.
        $renames = [];
        if (! method_exists($class, 'update_extension')) {
            $remainingInserts = [];
            foreach ($inserts as $decl) {
                $renamed = null;
                foreach ($unmatched as $key => $row) {
                    if ($row->hook === $decl['hook'] && (int) $row->priority === $decl['priority']) {
                        $renamed = $row;
                        unset($unmatched[$key]);
                        break;
                    }
                }

                if ($renamed) {
                    $renames[] = ['row' => $renamed, 'method' => $decl['method']];
                    $occupied[$renamed->hook][(int) $renamed->priority] = true;
                } else {
                    $remainingInserts[] = $decl;
                }
            }
            $inserts = $remainingInserts;
        }

        // Unmatched installed rows stay put; defer any move targeting an occupied (hook, priority) slot
        // or colliding with another move targeting the same slot.
        foreach ($unmatched as $row) {
            $occupied[$row->hook][(int) $row->priority] = true;
        }

        $moveTargets = [];
        foreach ($moves as $key => $move) {
            $row = $move['row'];
            if (isset($moveTargets[$row->hook][$move['priority']])) {
                $occupied[$row->hook][(int) $row->priority] = true;
                unset($moves[$key]);
                continue;
            }
            $moveTargets[$row->hook][$move['priority']] = true;
        }

        do {
            $blocked = false;
            foreach ($moves as $key => $move) {
                $row = $move['row'];
                if (isset($occupied[$row->hook][$move['priority']])) {
                    $occupied[$row->hook][(int) $row->priority] = true;
                    unset($moves[$key]);
                    $blocked = true;
                }
            }
        } while ($blocked);

        foreach ($renames as $rename) {
            $row = $rename['row'];
            $row->method = $rename['method'];
            $row->save();
        }

        foreach ($moves as $move) {
            $row = $move['row'];
            if (isset($occupied[$row->hook][$move['priority']])) {
                $occupied[$row->hook][(int) $row->priority] = true;
                continue;
            }
            $occupied[$row->hook][$move['priority']] = true;
            $row->priority = $move['priority'];
            $row->save();
        }

        $defaultSettings = $this->settings;
        $settingsSource = $firstInstalled;
        foreach ($installed as $row) {
            if ($row->enabled) {
                $rawRowSettings = $row->getRawProperty('settings');
                if ($rawRowSettings !== null && $rawRowSettings !== '') {
                    $settingsSource = $row;
                    break;
                }
            }
        }
        if ($settingsSource) {
            $rawSettings = $settingsSource->getRawProperty('settings');
            if ($rawSettings !== null && $rawSettings !== '') {
                $installedSettings = $settingsSource->settings;
                if ($installedSettings !== false) {
                    $defaultSettings = $installedSettings;
                }
            }
        }
        $defaultVersion = $firstInstalled ? $firstInstalled->version : $this->addon->getVersion();

        foreach ($inserts as $decl) {
            if (isset($occupied[$decl['hook']][$decl['priority']])) {
                continue;
            }
            $occupied[$decl['hook']][$decl['priority']] = true;

            ee('Model')->make('Extension', [
                'class' => $class,
                'hook' => $decl['hook'],
                'method' => $decl['method'],
                'priority' => $decl['priority'],
                'settings' => $defaultSettings,
                'version' => $defaultVersion,
                'enabled' => $extensionEnabled && $decl['enabled'],
            ])->save();
        }

        return true;
    }

    /**
     * Interpret an optional 'enabled' flag in a hook declaration.
     *
     * @param array $method Hook declaration from $this->methods.
     * @return bool
     */
    private function isDeclaredHookEnabled(array $method)
    {
        if (! isset($method['enabled'])) {
            return true;
        }

        $flag = $method['enabled'];

        return (bool) $flag && $flag !== 'n' && $flag !== 'N';
    }

    /**
     * Extension installer
     * @return bool
     */
    public function disable_extension()
    {
        // If we don't have the extension class, return false
        if (! $this->addon->hasExtension()) {
            return false;
        }

        ee('Model')
            ->get('Extension')
            ->filter('class', $this->addon->getExtensionClass())
            ->delete();

        return true;
    }
}

// EOF
