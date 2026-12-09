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

if (!defined('SRFR_VERSION')) {
    define('SRFR_VERSION', '5.0');
}

// Joomla 4, 5 & 6: legacy class names used across the module
if (version_compare(JVERSION, '4', 'ge')) {
    $srfrAliases = array(
        'JFactory'      => 'Joomla\\CMS\\Factory',
        'JFormField'    => 'Joomla\\CMS\\Form\\FormField',
        'JHtml'         => 'Joomla\\CMS\\HTML\\HTMLHelper',
        'JLog'          => 'Joomla\\CMS\\Log\\Log',
        'JModuleHelper' => 'Joomla\\CMS\\Helper\\ModuleHelper',
        'JRegistry'     => 'Joomla\\Registry\\Registry',
        'JSession'      => 'Joomla\\CMS\\Session\\Session',
        'JText'         => 'Joomla\\CMS\\Language\\Text',
        'JUri'          => 'Joomla\\CMS\\Uri\\Uri',
    );
    foreach ($srfrAliases as $legacy => $modern) {
        if (class_exists($modern) && !class_exists($legacy)) {
            class_alias($modern, $legacy);
        }
    }
    unset($srfrAliases, $legacy, $modern);
}

if (!class_exists('SimpleRssFeedReaderCompat')) {
    class SimpleRssFeedReaderCompat
    {
        /**
         * Is the running Joomla version at least $min?
         */
        public static function isJ($min)
        {
            return version_compare(JVERSION, $min, 'ge');
        }

        /**
         * Read a request variable (GET/POST) on any Joomla version.
         */
        public static function input($name, $default = null, $filter = 'cmd')
        {
            if (self::isJ('1.6')) {
                $app = JFactory::getApplication();
                if ($app && isset($app->input)) {
                    return $app->input->get($name, $default, $filter);
                }
                return $default;
            }
            return JRequest::getVar($name, $default, 'default', $filter);
        }

        /**
         * The session form token name (used as a GET parameter with value 1).
         */
        public static function formToken()
        {
            if (self::isJ('1.6')) {
                return JSession::getFormToken();
            }
            return JUtility::getToken();
        }

        /**
         * Check the session token passed in the query string.
         */
        public static function checkGetToken()
        {
            if (self::isJ('1.6')) {
                return (bool) JSession::checkToken('get');
            }
            return (bool) JRequest::checkToken('get');
        }

        /**
         * Can the current (backend) user edit modules?
         */
        public static function canEditModules()
        {
            $user = JFactory::getUser();
            if (!$user || $user->guest) {
                return false;
            }
            if (self::isJ('1.6')) {
                return (bool) ($user->authorise('core.edit', 'com_modules') || $user->authorise('core.admin'));
            }
            return ((int) $user->get('gid')) >= 23; // Manager and above
        }

        /**
         * Joomla cache adapter for a group, with caching forced on.
         * Lifetime is given in minutes.
         */
        public static function cache($group, $lifetimeMinutes)
        {
            return null; // implemented in Task 6
        }

        /**
         * Format a UNIX timestamp with a date() format, in the site/user timezone, translated where Joomla allows.
         */
        public static function formatDate($timestamp, $format)
        {
            $timestamp = (int) $timestamp;
            if (!$timestamp) {
                return '';
            }
            if (self::isJ('1.6') && class_exists('JHtml')) {
                return JHtml::_('date', gmdate('Y-m-d H:i:s', $timestamp), $format);
            }
            if (class_exists('JFactory') && method_exists('JFactory', 'getConfig') && !self::isJ('1.6')) {
                // Joomla 1.5: offset in hours from the global configuration
                $config = JFactory::getConfig();
                $offset = (float) $config->getValue('config.offset');
                return gmdate($format, $timestamp + (int) round($offset * 3600));
            }
            return date($format, $timestamp);
        }

        /**
         * Log a warning (Joomla 1.6+ only; silently ignored elsewhere).
         */
        public static function log($message)
        {
            if (self::isJ('1.6') && class_exists('JLog')) {
                try {
                    JLog::add($message, JLog::WARNING, 'mod_jw_srfr');
                } catch (Exception $e) {
                    // logging must never break rendering
                }
            }
        }
    }
}
