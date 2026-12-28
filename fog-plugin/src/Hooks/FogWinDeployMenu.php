<?php
/**
 * FOGWinDeploy - FOG 1.8 Menu Hook
 * Adds the FOGWinDeploy shortcut into the main navigation menu.
 */

namespace FOG\Plugins\Fogwindeploy\Hooks;

use FOG\Base\Hook;

class FogWinDeployMenu extends Hook
{
    public $name = 'FogWinDeployMenu';
    public $description = 'Adds FOGWinDeploy link to the FOG navigation bar';
    public $active = true;
    public $node = 'fogwindeploy';

    public function __construct()
    {
        parent::__construct();
        self::$HookManager->register(
            'MAIN_MENU_DATA',
            [$this, 'addMenuItem']
        );
        self::$HookManager->register(
            'SUB_MENULINK_DATA',
            [$this, 'setSubMenu']
        );
    }

    public function addMenuItem(array $arguments): void
    {
        if (!in_array($this->node, (array)self::$pluginsinstalled, true)) {
            return;
        }
        if (!isset($arguments['main']) || !is_array($arguments['main'])) {
            return;
        }
        $arguments['main'][$this->node] = ['FOGWinDeploy', 'fa fa-windows'];
    }

    public function setSubMenu(array $arguments): void
    {
        if (!isset($arguments['node']) || $arguments['node'] !== $this->node) {
            return;
        }
        $arguments['menu'] = [
            'index' => 'Settings',
        ];
    }
}
