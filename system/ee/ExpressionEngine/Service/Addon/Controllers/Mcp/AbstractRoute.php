<?php
/**
 * This source file is part of the open source project
 * ExpressionEngine (https://expressionengine.com)
 *
 * @link      https://expressionengine.com/
 * @copyright Copyright (c) 2003-2023, Packet Tide, LLC (https://www.packettide.com)
 * @license   https://expressionengine.com/license Licensed under Apache License, Version 2.0
 */

namespace ExpressionEngine\Service\Addon\Controllers\Mcp;

use ExpressionEngine\Service\Addon\Controllers\AbstractRoute as CoreAbstractRoute;
use ExpressionEngine\Service\Addon\Exceptions\Controllers\Mcp\RouteException;
use ExpressionEngine\Service\Sidebar\Sidebar;

abstract class AbstractRoute extends CoreAbstractRoute
{
    /**
     * @var string
     */
    protected $route_path = '';

    /**
     * The Control Panel Heading text
     * @var string
     */
    protected $heading = '';

    /**
     * The raw HTML body for the Control Panel view
     * @var string
     */
    protected $body = ' ';

    /**
     * An array of urls => text for breadcrumbs
     * @var array
     */
    protected $breadcrumbs = [];

    /**
     * @var int
     */
    public $per_page = 25;

    /**
     * @var string
     */
    protected $base_url = '';

    /**
     * @var ExpressionEngine\Service\Sidebar\BasicItem
     */
    protected $currentSidebarItem = null;

    // Available sidebar properties to set
    protected $sidebar_title = null;
    protected $sidebar_icon = null;
    protected $sidebar_is_folder = false;
    protected $sidebar_is_list = false;
    protected $exclude_from_sidebar = false;
    protected $sidebar_divider_before = false;
    protected $sidebar_divider_after = false;
    protected $sidebar_priority = 0;

    /**
     * @var AbstractSidebar|Sidebar|null
     */
    protected $sidebar;

    /** @var array Legacy route sidebar declarations. */
    protected $sidebar_data = [];

    /** @var string|false Path of the active legacy sidebar item. */
    protected $active_sidebar = false;

    public function __construct()
    {
        // A dispatcher-supplied add-on name becomes available in processSidebar().
        if ($this->sidebar_data && ($this->base_url !== '' || $this->getAddonName() !== '')) {
            $this->generateSidebar();
        }
    }

    /**
     * @return AbstractRoute
     */
    abstract public function process($id = false);

    /**
     * @return string
     */
    public function getHeading()
    {
        return $this->heading;
    }

    /**
     * @param string $heading
     * @return $this
     */
    public function setHeading($heading)
    {
        $this->heading = $heading;

        return $this;
    }

    /**
     * @return string
     */
    public function getBody()
    {
        return $this->body;
    }

    /**
     * Set the body from literal content or an existing add-on view.
     *
     * @param string $view HTML body or name of view
     * @param array $variables
     * @return $this
     */
    public function setBody($view, array $variables = [])
    {
        if (! empty($variables) || $this->hasAddonView($view)) {
            return $this->setView($view, $variables);
        }

        $this->body = $view;

        return $this;
    }

    /**
     * Check whether a literal body names a view relative to this add-on.
     *
     * @param string $name The body supplied without view variables.
     * @return bool
     */
    private function hasAddonView($name)
    {
        if (! is_string($name) || strpbrk($name, "<>:\\\0\r\n") !== false
            || array_intersect(explode('/', $name), ['', '.', '..'])) {
            return false;
        }

        return ee('App')->has($this->addon_name)
            && ee('View')->make($this->addon_name . ':' . $name)->findFile() !== null;
    }

    /**
     * @param string $view
     * @return $this
     */
    public function setView($view, array $variables = [])
    {
        // If they didnt pass a view with a ':', lets assume its an addon view
        if (! ee('Str')->string_contains($view, ':')) {
            $view = $this->addon_name . ':' . $view;
        }

        $variables = $this->prepareBodyVars($variables);
        $this->body = ee('View')->make($view)->render($variables);

        return $this;
    }

    /**
     * Compiles some universal variables for use in views
     * @param array $variables
     */
    protected function prepareBodyVars(array $variables = [])
    {
        return array_merge([
            'cp_page_title' => $this->getHeading(),
            'base_url' => $this->getBaseUrl(),
        ], $variables);
    }

    /**
     * @return array
     */
    public function getBreadcrumbs()
    {
        return $this->breadcrumbs;
    }

    /**
     * @param string $url
     * @param string $text
     * @return $this
     */
    protected function addBreadcrumb($url, $text)
    {
        $this->breadcrumbs[$this->url($url, true)] = lang($text);

        return $this;
    }

    /**
     * @param array $breadcrumbs
     * @return $this
     */
    protected function setBreadcrumbs(array $breadcrumbs = [])
    {
        $this->breadcrumbs = $breadcrumbs;

        return $this;
    }

    public function processSidebar()
    {
        if ($this->sidebar_data) {
            if ($this->sidebar === null) {
                $this->generateSidebar();
            }

            return $this;
        }

        $sidebarClass = $this->getRouteNamespace() . '\ControlPanel\Sidebar';

        // Check to see if the sidebar class exists. If not, return this
        if (! class_exists($sidebarClass)) {
            return $this;
        }

        // Process the sidebar
        $this->sidebar = new $sidebarClass($this->getAddonName(), $this->getRouteNamespace());
        $this->sidebar->process();

        $this->autoSetCurrentSidebar();

        return $this;
    }

    /**
     * @param string $path
     * @param bool $with_base
     * @param array $query
     * @return mixed
     */
    protected function url($path, $with_base = true, $query = [])
    {
        if ($with_base) {
            $path = $this->getBaseUrl() . '/' . $path;
        }

        return ee('CP/URL')->make($path, $query)->compile();
    }

    /**
     * @return mixed Siderbar Items
     */
    public function getCurrentSidebarItem()
    {
        // If we dont have a sidebar item, try to get it
        if (empty($this->currentSidebarItem)) {
            $this->autoSetCurrentSidebar();
        }

        return $this->currentSidebarItem;
    }

    public function autoSetCurrentSidebar()
    {
        $sidebar = $this->getSidebar();
        if ($this->currentSidebarItem === null && $sidebar !== null) {
            $this->currentSidebarItem = $sidebar->getItemByUrl($this->url($this->route_path));
        }

        if (!is_null($this->currentSidebarItem)) {
            $this->currentSidebarItem->isActive();
        }
    }

    /**
     * Build the headers, links and active selection declared by an EE6 route.
     *
     * @return void
     * @throws RouteException When a list item needs an unspecified route path.
     */
    protected function generateSidebar()
    {
        $this->sidebar = ee('CP/Sidebar')->make();
        $this->currentSidebarItem = null;
        foreach ($this->sidebar_data as $title => $section) {
            $url = $section['path'] !== '' ? $this->url($section['path']) : null;
            $header = $this->sidebar->addHeader(lang($title), $url);
            if (! isset($section['list']) || ! is_array($section['list'])) {
                continue;
            }

            $list = $header->addBasicList();
            foreach ($section['list'] as $label => $path) {
                $item = $list->addItem(lang($label), $this->url($path));
                if ($this->currentSidebarItem === null && ($this->active_sidebar == $path || $this->getRoutePath() == $path)) {
                    $this->currentSidebarItem = $item;
                    $item->isActive();
                }
            }
        }
    }

    public function getSidebarItems()
    {
        if (isset($this->sidebar->routes)) {
            return $this->sidebar->routes;
        }

        return $this->sidebar instanceof Sidebar ? $this->sidebar->getItems() : [];
    }

    public function getSidebar()
    {
        if ($this->sidebar === null || $this->sidebar instanceof Sidebar) {
            return $this->sidebar;
        }

        return $this->sidebar->getSidebar();
    }

    /**
     * @return array
     */
    public function toArray()
    {
        return [
            'heading' => lang($this->getHeading()),
            'breadcrumb' => $this->getBreadcrumbs(),
            'body' => $this->getBody(),
        ];
    }

    /**
     * @param mixed $id
     * @return string
     * @throws RouteException
     */
    protected function getRoutePath($id = '')
    {
        if ($this->route_path == '') {
            throw new RouteException("Your route_path property isn't setup in your Route object!");
        }

        return $this->route_path . ($id !== false && $id != '' ? '/' . $id : '');
    }

    /**
     * @return string
     */
    public function getBaseUrl()
    {
        if ($this->base_url == '') {
            $this->base_url = 'addons/settings/' . $this->getAddonName();
        }

        return $this->base_url;
    }
}
