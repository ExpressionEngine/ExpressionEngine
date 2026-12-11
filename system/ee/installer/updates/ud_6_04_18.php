<?php

/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Updater\Version_6_4_18;

/**
 * Update
 */
class Updater
{
    public $version_suffix = '';
    public $affected_tables = ['actions', 'modules', 'stats'];

    /**
     * Update the bundled Statistics module for all upgrade paths.
     *
     * @return bool
     * @throws \RuntimeException If the module upgrade fails.
     */
    public function do_update()
    {
        $module = ee()->db->get_where('modules', ['module_name' => 'Stats'])->row();
        if (! $module) {
            return true;
        }

        $stats = ee('Addon')->get('stats');
        $version = $stats->getVersion();
        if (version_compare($module->module_version, $version, '>=')) {
            return true;
        }

        $installerClass = $stats->getInstallerClass();
        $installer = new $installerClass();
        if ($installer->update($module->module_version) === false) {
            throw new \RuntimeException('Could not update the Statistics module.');
        }

        if (! ee()->db->update('modules', ['module_version' => $version], ['module_id' => $module->module_id])) {
            throw new \RuntimeException('Could not save the Statistics module version.');
        }

        return true;
    }
}

// EOF
