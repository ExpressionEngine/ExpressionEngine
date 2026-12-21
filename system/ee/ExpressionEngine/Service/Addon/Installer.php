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

use ExpressionEngine\Library\String\Str;
use ExpressionEngine\Model\Addon\Extension as ExtensionModel;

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
     * Update module actions, hook registrations and migrations.
     *
     * @param string $current
     * @return bool
     * @throws \Throwable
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
     * @throws \Throwable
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
        $defaultSettings = ExtensionModel::savedSettings($installed, $this->settings);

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
                $moves[] = ['row' => $moved] + $decl;
            } else {
                $inserts[] = $decl;
            }
        }

        // Prefer same-priority replacements before matching callbacks that also moved.
        $hasUpdater = method_exists($class, 'update_extension');
        $pendingHooks = [];
        foreach ($inserts as $decl) {
            if (! isset($pendingHooks[$decl['hook']][$decl['priority']])) {
                $pendingHooks[$decl['hook']][$decl['priority']] = $decl['method'];
            }
        }
        $removed = [];
        $slots = [];
        foreach ($unmatched as $key => $row) {
            if (! isset($pendingHooks[$row->hook])) {
                continue;
            }

            $missing = $this->isRemovedCallback($class, $row->method);
            if ($missing) {
                $removed[$row->hook][$key] = $row;
            }

            $replacement = $pendingHooks[$row->hook][(int) $row->priority] ?? null;
            if (
                $missing || ! $hasUpdater
                || ($replacement === $row->hook && $this->isRemovedCallback($class, $row->method, $replacement))
            ) {
                $slots[$row->hook][(int) $row->priority] = $key;
            }
        }

        foreach ($inserts as $index => $decl) {
            $key = $slots[$decl['hook']][$decl['priority']] ?? null;
            if ($key !== null && isset($unmatched[$key])) {
                $moves[] = ['row' => $unmatched[$key]] + $decl;
                unset($unmatched[$key], $removed[$decl['hook']][$key], $inserts[$index]);
            }
        }

        foreach ($inserts as $index => $decl) {
            if (! empty($removed[$decl['hook']])) {
                $key = array_key_first($removed[$decl['hook']]);
                $moves[] = ['row' => $unmatched[$key]] + $decl;
                unset($unmatched[$key], $removed[$decl['hook']][$key], $inserts[$index]);
            }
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

        foreach ($moves as $move) {
            $row = $move['row'];
            $occupied[$row->hook][$move['priority']] = true;
            if ($row->method !== $move['method']) {
                $row->method = $move['method'];
                $row->enabled = $row->enabled && $move['enabled'];
            }
            $row->priority = $move['priority'];
            $row->save();
        }

        // Only an extension activating itself should finalize its version before CP/CLI runs.
        $standalone = $this instanceof $class;
        $defaultVersion = $standalone || ! $firstInstalled ? $this->addon->getVersion() : $firstInstalled->version;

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

        if ($standalone) {
            ExtensionModel::saveVersions($installed, $defaultVersion);
        }

        return true;
    }

    /**
     * Detect removed callbacks without invoking custom constructors or dispatchers.
     *
     * @param string $class
     * @param string $method
     * @param string|null $replacement Default callback declared at the same hook and priority.
     * @return bool
     * @throws \ReflectionException
     */
    private function isRemovedCallback($class, $method, $replacement = null)
    {
        if (! class_exists($class)) {
            return false;
        }

        $extension = new \ReflectionClass($class);
        if ($extension->hasMethod($method) && $extension->getMethod($method)->isPublic()) {
            return false;
        }
        if (! $extension->hasMethod('__call')) {
            return true;
        }

        if (
            ! $extension->isSubclassOf(Extension::class)
            || $extension->getMethod('buildObject')->getDeclaringClass()->getName() !== Extension::class
        ) {
            return false;
        }

        if (! $extension->getConstructor() && $extension->getMethod('__call')->getDeclaringClass()->getName() === Extension::class) {
            try {
                $namespace = (new $class())->getRouteNamespace();
            } catch (Exceptions\ControllerException $e) {
                return false;
            }

            return ! class_exists($namespace . '\\Extensions\\' . Str::studly($method));
        }

        if ($replacement === null) {
            return false;
        }

        foreach (['getRouteNamespace', 'getAddonName', 'setRouteNamespace'] as $accessor) {
            if ($extension->getMethod($accessor)->getDeclaringClass()->getName() !== Controllers\Controller::class) {
                return false;
            }
        }

        // A custom dispatcher can use the standard router for a declared same-slot replacement.
        $defaults = $extension->getDefaultProperties();
        $namespace = $defaults['route_namespace'];
        if ($namespace === '' && $defaults['addon_name'] === $this->shortname) {
            $provider = $this->addon->getProvider();
            $namespace = $provider ? $provider->get('namespace') : '';
        }

        $prefix = $namespace . '\\Extensions\\';
        $route = $prefix . Str::studly($replacement);
        if (! $namespace || ! is_subclass_of($route, Controllers\Extension\AbstractRoute::class) || class_exists($prefix . Str::studly($method))) {
            return false;
        }

        $replacementClass = new \ReflectionClass($route);
        $constructor = $replacementClass->getConstructor();

        return $replacementClass->isInstantiable()
            && (! $constructor || $constructor->getNumberOfRequiredParameters() === 0)
            && $replacementClass->hasMethod('process')
            && $replacementClass->getMethod('process')->isPublic();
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
