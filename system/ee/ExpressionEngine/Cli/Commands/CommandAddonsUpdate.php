<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Cli\Commands;

use ExpressionEngine\Cli\Cli;
use ExpressionEngine\Model\Addon\Extension;

/**
 * Update installed add-ons.
 */
class CommandAddonsUpdate extends Cli
{
    /**
     * name of command
     * @var string
     */
    public $name = 'Updates an add-on';

    /**
     * signature of command
     * @var string
     */
    public $signature = 'addons:update';

    /**
     * How to use command
     * @var string
     */
    public $usage = 'php eecli.php addons:update -a <addon_name>';

    /**
     * options available for use in command
     * @var array
     */
    public $commandOptions = [
        'addon,a:'  => 'command_addons_update_option_addon',
        'all,l'     => 'command_addons_update_option_all',
    ];

    protected $data = [];

    /**
     * Update the selected add-ons and report any failures.
     *
     * @return void
     * @throws \Throwable
     */
    public function handle()
    {
        ee()->lang->loadfile('addons');
        $this->info('command_addons_update_begin');

        ee()->load->library('session');
        ee()->load->library('addons/addons_installer');
        // some add-ons might be using this in installer
        ee()->router->set_class('cp');
        ee()->load->library('cp');

        $all = $this->option('--all');
        $addons = $all
            ? array_keys($this->getAddonList('update'))
            : [$this->getOptionOrAskAddon('--addon', 'command_addons_update_ask_addon', 'first', true, 'update')];

        $failed = false;
        foreach ($addons as $addon) {
            if (! $this->updateAddon($addon)) {
                $failed = true;
            }
        }

        // The installed add-ons are part of what the license is checked against
        ee('License/Status')->checkAgain();
        ee('CP/JumpMenu')->clearAllCaches();

        if ($failed) {
            $this->fail();

            return;
        }

        if ($all) {
            $this->info('command_addons_update_all_complete');
        }
    }

    /**
     * Update the installed components of an add-on.
     *
     * @param string $addon
     * @return bool
     * @throws \Throwable
     */
    private function updateAddon($addon)
    {
        $addon = ee('pro:Addon')->get($addon);

        $this->info(sprintf(lang('command_addons_update_in_progress'), $addon->getName()));

        ee()->load->add_package_path($addon->getPath());
        ee()->lang->loadfile($addon->getPrefix(), '', false);

        try {
            $version = $addon->getVersion();
            $extensionClass = $addon->hasExtension() ? $addon->getExtensionClass() : null;
            if ($extensionClass && ! class_exists($extensionClass)) {
                $file = $addon->getPath() . '/ext.' . $addon->getPrefix() . '.php';
                throw new \RuntimeException(str_replace(['%c', '%f'], [$extensionClass, $file], lang('extension_class_does_not_exist')));
            }

            $addon->updateConsentRequests();

            if ($addon->hasModule() && $addon->hasInstaller()) {
                $module = ee('Model')->get('Module')->filter('module_name', ucfirst($addon->getPrefix()))->first();
                if (version_compare($version, $module->module_version, '>')) {
                    $class = $addon->getInstallerClass();
                    $UPD = new $class();
                    if ($UPD->update($module->module_version) === false) {
                        throw new \RuntimeException(lang('command_update_updater_failed') . ' ' . $class);
                    }

                    $module->module_version = $version;
                    $module->save();
                }
            }
            if ($addon->hasFieldtype()) {
                $fts = $addon->getFieldtypeNames();
                ee()->load->library('api');
                ee()->legacy_api->instantiate('channel_fields');
                foreach ($fts as $shortName => $name) {
                    $fieldtype = ee('Model')->get('Fieldtype')
                        ->filter('name', $shortName)
                        ->first();

                    if (! $fieldtype || version_compare($fieldtype->version, $version, '>=')) {
                        continue;
                    }

                    ee()->api_channel_fields->include_handler($shortName);
                    $FT = ee()->api_channel_fields->setup_handler($shortName, true);
                    if (method_exists($FT, 'update') && ee()->api_channel_fields->apply('update', [$fieldtype->version]) === false) {
                        throw new \RuntimeException(lang('command_update_updater_failed') . ' ' . $shortName);
                    }

                    $fieldtype->version = $version;
                    $fieldtype->save();
                }
            }
            if ($extensionClass) {
                $this->updateExtension($addon, $version, $extensionClass);
            }
            if ($addon->hasPlugin()) {
                $model = ee('Model')->get('Plugin')->filter('plugin_package', $addon->getPrefix())->first();
                if (! $model) {
                    $model = ee('Model')->make('Plugin');
                }
                $model->set([
                    'plugin_name' => $addon->getName(),
                    'plugin_package' => $addon->getPrefix(),
                    'plugin_version' => $addon->getVersion(),
                    'is_typography_related' => $addon->get('plugin.typography') ? 'y' : 'n'
                ]);
                $model->save();
            }

            $addon->updateDashboardWidgets();
            $addon->updateProlets();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return false;
        } finally {
            ee()->load->remove_package_path($addon->getPath());
        }

        $this->info(sprintf(lang('command_addons_update_complete'), $addon->getName()));

        return true;
    }

    /**
     * Migrate an installed extension while preserving its disabled state.
     *
     * @param \ExpressionEngine\Service\Addon\Addon $addon
     * @param string $version
     * @param string $class
     * @return void
     * @throws \Throwable
     */
    private function updateExtension($addon, $version, $class)
    {
        $installedExtension = Extension::getInstalledHook(ucfirst($addon->getPrefix()) . '_ext');
        if (! $installedExtension || version_compare($installedExtension->version, $version, '>=')) {
            return;
        }

        $installedExtension->updateVersion($version, method_exists($class, 'update_extension') ? $class : null);
    }
}
