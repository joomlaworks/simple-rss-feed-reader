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
 * Text input for Joomla 1.5, whose INI parameters split values containing '|' into arrays
 * (e.g. the date format): the parts are joined back, so the value isn't shown or saved as "Array".
 */
class JWElementSrfrtext extends JWElement
{
    public function fetchElement($name, $value, &$node, $control_name)
    {
        if (is_array($value)) {
            $value = implode('|', $value);
        }
        $fieldName = version_compare(JVERSION, '1.6', 'ge') ? $name : $control_name.'['.$name.']';
        $id = version_compare(JVERSION, '1.6', 'ge') ? $this->id : $control_name.$name;
        $size = (is_object($node) && $node->attributes('size')) ? ' size="'.(int) $node->attributes('size').'"' : '';
        return '<input type="text" name="'.$fieldName.'" id="'.$id.'" value="'.htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8').'" class="text_area"'.$size.' />';
    }
}

class JFormFieldSrfrtext extends JWElementSrfrtext
{
    public $type = 'srfrtext';
}

class JElementSrfrtext extends JWElementSrfrtext
{
    public $_name = 'srfrtext';
}
