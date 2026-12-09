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

require_once dirname(__FILE__).'/base.php';

class JWElementTemplate extends JWElement
{
    protected static function listFolders($path)
    {
        $folders = array();
        $entries = is_dir($path) ? scandir($path) : array();
        foreach ($entries ? $entries : array() as $entry) {
            if ($entry[0] !== '.' && is_dir($path.'/'.$entry)) {
                $folders[] = $entry;
            }
        }
        return $folders;
    }

    public function fetchElement($name, $value, &$node, $control_name)
    {
        $folders = self::listFolders(JPATH_SITE.'/modules/mod_jw_srfr/tmpl');

        // Sub-templates in the default site template's html/mod_jw_srfr/ folder
        if (version_compare(JVERSION, '4', 'ge')) {
            $db = JFactory::getContainer()->get('DatabaseDriver');
        } else {
            $db = JFactory::getDBO();
        }
        if (version_compare(JVERSION, '1.6', 'ge')) {
            $query = "SELECT template FROM #__template_styles WHERE client_id = 0 AND home = '1'";
        } else {
            $query = "SELECT template FROM #__templates_menu WHERE client_id = 0 AND menuid = 0";
        }
        $db->setQuery($query);
        $template = (string) $db->loadResult();
        if ($template !== '') {
            $folders = array_unique(array_merge($folders, self::listFolders(JPATH_SITE.'/templates/'.$template.'/html/mod_jw_srfr')));
        }
        sort($folders);

        $options = array();
        foreach ($folders as $folder) {
            $options[] = JHtml::_('select.option', $folder, $folder);
        }
        $fieldName = version_compare(JVERSION, '1.6', 'ge') ? $name : $control_name.'['.$name.']';
        $attributes = version_compare(JVERSION, '4', 'ge') ? 'class="form-select"' : '';
        return JHtml::_('select.genericlist', $options, $fieldName, $attributes, 'value', 'text', $value);
    }
}

class JFormFieldTemplate extends JWElementTemplate
{
    public $type = 'template';
}

class JElementTemplate extends JWElementTemplate
{
    public $_name = 'template';
}
