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
use ExpressionEngine\Service\Addon\Updater;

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

        try {
            (new Updater($addon))->run();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return false;
        }

        $this->info(sprintf(lang('command_addons_update_complete'), $addon->getName()));

        return true;
    }
}
