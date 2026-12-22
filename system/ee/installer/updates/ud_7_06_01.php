<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Updater\Version_7_6_1;

/**
 * Update
 */
class Updater
{
    public $version_suffix = '';

    /**
     * Do Update
     *
     * @return bool
     */
    public function do_update()
    {
        $steps = new \ProgressIterator([
            'allowNullOnLegacyChannelDataTextColumns',
        ]);

        foreach ($steps as $step) {
            if ($this->$step() === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ensure legacy custom field text columns in exp_channel_data allow NULL
     * so INSERTs for unrelated channels do not fail with SQL error 1364 under
     * strict SQL mode.
     *
     * @return bool
     */
    private function allowNullOnLegacyChannelDataTextColumns()
    {
        if (! ee()->db->table_exists('channel_data')) {
            return true;
        }

        $table = ee()->db->dbprefix('channel_data');
        $query = ee()->db->query("SHOW FULL COLUMNS FROM `{$table}`");

        if (! $query) {
            return false;
        }

        $modifications = [];

        foreach ($query->result_array() as $column) {
            $name = $column['Field'];
            $type = strtolower((string) $column['Type']);

            if (! preg_match('/^field_(?:id|ft)_\d+$/', $name)) {
                continue;
            }

            if (strtoupper((string) $column['Null']) !== 'NO' || $column['Default'] !== null) {
                continue;
            }

            if (! in_array($type, ['tinytext', 'text', 'mediumtext', 'longtext'], true)) {
                continue;
            }

            $definition = "`{$name}` {$type}";

            if (! empty($column['Collation']) && preg_match('/^[A-Za-z0-9_]+$/', $column['Collation'])) {
                $charset = strstr($column['Collation'], '_', true);
                if ($charset !== false) {
                    $definition .= " CHARACTER SET {$charset} COLLATE {$column['Collation']}";
                }
            }

            $modifications[] = "MODIFY COLUMN {$definition} NULL";
        }

        if (empty($modifications)) {
            return true;
        }

        return ee()->db->query(
            "ALTER TABLE `{$table}` " . implode(', ', $modifications)
        ) !== false;
    }
}

// EOF
