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

/**
 * Radio options shown as a segmented "pill" toggle, the same on Joomla 1.5 to 6. The inputs are ordinary
 * radio buttons with the usual names and values, so stored settings don't change; only the look does.
 * Takes <option> children like a "radio" field.
 */
class JWElementSrfrswitch extends JWElement
{
    public function fetchElement($name, $value, &$node, $control_name)
    {
        $document = JFactory::getDocument();
        $document->addStyleSheet(JUri::root(true).'/modules/mod_jw_srfr/includes/elements/header.css?v='.SRFR_VERSION);

        $fieldName = version_compare(JVERSION, '1.6', 'ge') ? $name : $control_name.'['.$name.']';
        $id = trim(preg_replace('/[^A-Za-z0-9_]+/', '_', $fieldName), '_');

        $options = array();
        if ($node instanceof SimpleXMLElement) {
            foreach ($node->option as $option) {
                $options[] = array((string) $option['value'], (string) $option);
            }
            $default = (string) $node['default'];
        } else {
            // Joomla 1.5: JSimpleXMLElement
            foreach ($node->children() as $option) {
                $options[] = array((string) $option->attributes('value'), (string) $option->data());
            }
            $default = (string) $node->attributes('default');
        }
        if ($value === null || $value === '') {
            $value = $default;
        }

        $html = '<span class="srfrSwitch" role="radiogroup">';
        foreach ($options as $i => $option) {
            $optionId = $id.'_'.$i;
            $checked = ((string) $value === $option[0]) ? ' checked="checked"' : '';
            $html .= '<input type="radio" class="srfrSwitchInput" id="'.$optionId.'" name="'.htmlspecialchars($fieldName, ENT_QUOTES, 'UTF-8').'" value="'.htmlspecialchars($option[0], ENT_QUOTES, 'UTF-8').'"'.$checked.' />';
            $html .= '<label class="srfrSwitchLabel" for="'.$optionId.'">'.htmlspecialchars(JText::_($option[1]), ENT_QUOTES, 'UTF-8').'</label>';
        }
        return $html.'</span>';
    }
}

class JFormFieldSrfrswitch extends JWElementSrfrswitch
{
    public $type = 'srfrswitch';
}

class JElementSrfrswitch extends JWElementSrfrswitch
{
    public $_name = 'srfrswitch';
}
