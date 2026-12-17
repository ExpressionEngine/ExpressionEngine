<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2026, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Controller\Jumps;

use CP_Controller;

class Themes extends Jumps
{
    private $themes = array(
        'light' => 'fa-sun',
        'dark' => 'fa-moon',
        'slate' => 'fa-mountain-sun',
        'contrast' => 'fa-solid fa-circle-half-stroke',
        'auto' => 'fa-desktop',
        // 'snow' => 'fa-snowflake',
    );

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Publish Jump Data
     */
    public function index()
    {
        // Should never be here without another segment.
        show_error(lang('unauthorized_access'), 403);
    }

    public function switch()
    {
        $searchString = ee()->input->post('searchString');
        $keywords = preg_split('/\s+/', is_string($searchString) ? trim($searchString) : '');
        $autoTitle = lang('follow_system_preference');
        $response = array();

        // An empty keyword lists all themes. Otherwise match any keyword literally.
        foreach ($keywords as $keyword) {
            foreach ($this->themes as $theme => $icon) {
                $searchable = $theme === 'auto' ? 'auto system ' . $autoTitle : $theme;
                if ($keyword !== '' && stripos($searchable, $keyword) === false) {
                    continue;
                }

                $response['switchTheme' . $theme] = array(
                    'icon' => $icon,
                    'command' => lang($theme),
                    'command_title' => $theme === 'auto' ? $autoTitle : $theme,
                    'dynamic' => true,
                    'addon' => false,
                    'target' => 'theme/' . $theme
                );
            }
        }

        if ($searchString === 'pink') {
            $response['switchThemePink'] = array(
                'icon' => 'fa-heart',
                'command' => 'pink',
                'command_title' => 'pink',
                'dynamic' => true,
                'addon' => false,
                'target' => 'theme/pink'
            );
        }

        $this->sendResponse($response);
    }
}
