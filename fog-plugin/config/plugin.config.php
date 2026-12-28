<?php
/**
 * FOGWinDeploy - Companion Micro-Plugin Manifest for FOG Project 1.8+
 * Installed at /opt/fog/plugins/fogwindeploy/ (outside FOG web root, upgrade-safe).
 */

$fog_plugin = array();
$fog_plugin['name'] = 'fogwindeploy';
$fog_plugin['description'] = 'FOGWinDeploy companion link & access manager for Windows ISO customization, visual unattend.xml profiles, provisioning hub, and PXE/WinPE publishing.';
$fog_plugin['menuicon'] = 'fa fa-windows';
$fog_plugin['menuicon_hover'] = null;
$fog_plugin['entrypoint'] = '/fogwindeploy/';
$fog_plugin['author'] = 'FOGWinDeploy Contributors';
$fog_plugin['version'] = '0.1.0';
$fog_plugin['fog_min'] = '1.8.0';
