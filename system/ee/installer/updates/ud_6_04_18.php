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

    /**
     * Advance the site version so the installer runs the bundled module updates.
     *
     * @return bool
     */
    public function do_update()
    {
        return true;
    }
}

// EOF
