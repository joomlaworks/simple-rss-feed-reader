<?php
/**
 * @version    5.0
 * @package    Simple RSS Feed Reader (module)
 * @author     JoomlaWorks - https://www.joomlaworks.net
 * @copyright  Copyright (c) 2006 - 2026 JoomlaWorks Ltd. All rights reserved.
 * @license    GNU/GPL license: https://www.gnu.org/copyleft/gpl.html
 */

// no direct access
defined('_JEXEC') or die('Restricted access');

/**
 * Installer script (Joomla 2.5 and newer; Joomla 1.5 does not run it).
 */
class mod_jw_srfrInstallerScript
{
    public function postflight($type, $parent)
    {
        $modulePath = JPATH_SITE.'/modules/mod_jw_srfr';

        // Cleanups: leftover from very old versions
        if (is_file($modulePath.'/redir.php')) {
            @unlink($modulePath.'/redir.php');
        }

        // Use the Joomla 2.5+ manifest
        if (is_file($modulePath.'/_mod_jw_srfr.xml')) {
            if (is_file($modulePath.'/mod_jw_srfr.xml')) {
                @unlink($modulePath.'/mod_jw_srfr.xml');
            }
            @rename($modulePath.'/_mod_jw_srfr.xml', $modulePath.'/mod_jw_srfr.xml');
        }
    }

    public function uninstall($parent)
    {
        // Thumbnails created by the module
        self::removeDir(JPATH_SITE.'/media/jw_srfr');
    }

    protected static function removeDir($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir.'/'.$entry;
            if (is_dir($path) && !is_link($path)) {
                self::removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
