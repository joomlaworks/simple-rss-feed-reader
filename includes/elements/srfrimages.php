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
require_once dirname(dirname(dirname(__FILE__))).'/helper.php';

/**
 * Image handling list. Shows values stored by v4 and older (0, 1, 2) as their named options,
 * so saving an old module keeps its image mode.
 */
class JWElementSrfrimages extends JWElement
{
    public function fetchElement($name, $value, &$node, $control_name)
    {
        $value = SimpleRssFeedReaderHelper::normalizeImageHandling(($value === '' || $value === null) ? 'webp' : $value);
        $options = array();
        foreach (array('none', 'html', 'webp', 'wsrv') as $option) {
            $options[] = JHtml::_('select.option', $option, JText::_('MOD_JW_SRFR_IMAGES_'.strtoupper($option)));
        }
        $fieldName = version_compare(JVERSION, '1.6', 'ge') ? $name : $control_name.'['.$name.']';
        $attributes = version_compare(JVERSION, '4', 'ge') ? 'class="form-select"' : '';
        return JHtml::_('select.genericlist', $options, $fieldName, $attributes, 'value', 'text', $value);
    }
}

class JFormFieldSrfrimages extends JWElementSrfrimages
{
    public $type = 'srfrimages';
}

class JElementSrfrimages extends JWElementSrfrimages
{
    public $_name = 'srfrimages';
}
