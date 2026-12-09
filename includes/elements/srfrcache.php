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
 * "Warm up cache" and "Clear cache" buttons for one module instance.
 *
 * The buttons request the module's edit page again (in the background) with srfr_action=warmup|purge and the
 * session token. This field, rendering inside that request, performs the action for the module's saved settings
 * and reports back in an HTML comment. Works the same from Joomla 1.5 to 6, without com_ajax.
 */
class JWElementSrfrcache extends JWElement
{
    public function fetchElement($name, $value, &$node, $control_name)
    {
        $moduleId = $this->moduleId();
        $result = '';

        $action = SimpleRssFeedReaderCompat::input('srfr_action', '', 'cmd');
        if ($moduleId && ($action === 'purge' || $action === 'warmup')) {
            $result = $this->runAction($action, $moduleId);
        }

        $stats = array('files' => 0, 'bytes' => 0);
        if ($moduleId) {
            $helper = new SimpleRssFeedReaderHelper(null, (object) array('id' => $moduleId));
            $stats = $helper->thumbnailStats();
        }

        $btn = version_compare(JVERSION, '4', 'ge') ? 'btn btn-secondary btn-sm' : 'btn';
        $disabled = $moduleId ? '' : ' disabled="disabled"';
        $strings = array(
            'working' => JText::_('MOD_JW_SRFR_CACHE_WORKING'),
            'cleared' => JText::_('MOD_JW_SRFR_CACHE_CLEARED'),
            'warmed'  => JText::_('MOD_JW_SRFR_CACHE_WARMED'),
            'failed'  => JText::_('MOD_JW_SRFR_CACHE_FAILED'),
            'stats'   => JText::_('MOD_JW_SRFR_CACHE_STATS'),
        );

        $html = $result;
        $html .= '<div id="srfrCacheTools" style="clear:both;">';
        $html .= '<button type="button" class="'.$btn.'" data-srfr-action="warmup" title="'.SimpleRssFeedReaderText::e(JText::_('MOD_JW_SRFR_CACHE_WARMUP_DESC')).'"'.$disabled.'>'.JText::_('MOD_JW_SRFR_CACHE_WARMUP').'</button> ';
        $html .= '<button type="button" class="'.$btn.'" data-srfr-action="purge" title="'.SimpleRssFeedReaderText::e(JText::_('MOD_JW_SRFR_CACHE_CLEAR_DESC')).'"'.$disabled.'>'.JText::_('MOD_JW_SRFR_CACHE_CLEAR').'</button>';
        $html .= '<div class="srfrCacheStatus" style="margin-top:6px;">';
        $html .= $moduleId ? SimpleRssFeedReaderText::e(self::statsText($strings['stats'], $stats)) : SimpleRssFeedReaderText::e(JText::_('MOD_JW_SRFR_SAVE_FIRST'));
        $html .= '</div></div>';

        if ($moduleId) {
            $html .= '<script>(function () {
    var box = document.getElementById("srfrCacheTools");
    if (!box || !window.fetch) { return; }
    var strings = '.json_encode($strings).';
    var token = '.json_encode(SimpleRssFeedReaderCompat::formToken()).';
    var status = box.querySelector(".srfrCacheStatus");
    var size = function (bytes) {
        var units = ["B", "KB", "MB", "GB"], i = 0;
        while (bytes >= 1024 && i < units.length - 1) { bytes /= 1024; i++; }
        return (i ? bytes.toFixed(1) : bytes) + " " + units[i];
    };
    var buttons = box.querySelectorAll("button[data-srfr-action]");
    for (var b = 0; b < buttons.length; b++) {
        buttons[b].addEventListener("click", function () {
            var action = this.getAttribute("data-srfr-action");
            var url = window.location.href.split("#")[0];
            url += (url.indexOf("?") > -1 ? "&" : "?") + "srfr_action=" + action + "&" + encodeURIComponent(token) + "=1";
            for (var i = 0; i < buttons.length; i++) { buttons[i].disabled = true; }
            status.textContent = strings.working;
            fetch(url, {credentials: "same-origin"}).then(function (response) {
                return response.text();
            }).then(function (text) {
                var match = text.match(/<!--SRFR_RESULT:(\{.*?\})-->/);
                if (!match) { throw new Error("no result"); }
                var result = JSON.parse(match[1]);
                if (!result.ok) { throw new Error("denied"); }
                var message = result.action === "purge" ? strings.cleared : strings.warmed.replace("%1$s", result.items).replace("%2$s", result.thumbnails);
                status.textContent = message + " " + strings.stats.replace("%1$s", result.files).replace("%2$s", size(result.bytes));
            })["catch"](function () {
                status.textContent = strings.failed;
            }).then(function () {
                for (var i = 0; i < buttons.length; i++) { buttons[i].disabled = false; }
            });
        });
    }
})();</script>';
        }

        return $html;
    }

    /**
     * The module being edited (0 for a new, unsaved module).
     */
    protected function moduleId()
    {
        if (version_compare(JVERSION, '1.6', 'ge')) {
            return isset($this->form) && $this->form ? (int) $this->form->getValue('id') : 0;
        }
        $cid = JRequest::getVar('cid', array(), '', 'array');
        return $cid ? (int) reset($cid) : JRequest::getInt('id');
    }

    /**
     * Run warm-up or purge for a saved module and return the result marker.
     */
    protected function runAction($action, $moduleId)
    {
        $result = array('action' => $action, 'ok' => false, 'items' => 0, 'thumbnails' => 0, 'files' => 0, 'bytes' => 0);
        if (SimpleRssFeedReaderCompat::checkGetToken() && SimpleRssFeedReaderCompat::canEditModules()) {
            $params = $this->savedParams($moduleId);
            if ($params) {
                $helper = new SimpleRssFeedReaderHelper($params, (object) array('id' => $moduleId));
                if ($action === 'purge') {
                    $result['ok'] = $helper->purge();
                } else {
                    $warm = $helper->warmUp();
                    $result['ok'] = true;
                    $result['items'] = $warm['items'];
                    $result['thumbnails'] = $warm['thumbnails'];
                }
                $stats = $helper->thumbnailStats();
                $result['files'] = $stats['files'];
                $result['bytes'] = $stats['bytes'];
            }
        }
        return '<!--SRFR_RESULT:'.json_encode($result).'-->';
    }

    /**
     * The module's saved parameters, as a registry object (only for this module type).
     */
    protected function savedParams($moduleId)
    {
        if (version_compare(JVERSION, '4', 'ge')) {
            $db = JFactory::getContainer()->get('DatabaseDriver');
        } else {
            $db = JFactory::getDBO();
        }
        $db->setQuery('SELECT params FROM #__modules WHERE id = '.(int) $moduleId.' AND module = '.$db->quote('mod_jw_srfr'));
        $raw = $db->loadResult();
        if ($raw === null) {
            return null;
        }
        if (version_compare(JVERSION, '1.6', 'ge')) {
            $registry = new JRegistry();
            $registry->loadString((string) $raw);
            return $registry;
        }
        return new JParameter((string) $raw);
    }

    protected static function statsText($template, $stats)
    {
        $bytes = (float) $stats['bytes'];
        $units = array('B', 'KB', 'MB', 'GB');
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }
        $size = ($i ? number_format($bytes, 1) : (int) $bytes).' '.$units[$i];
        return str_replace(array('%1$s', '%2$s'), array((int) $stats['files'], $size), $template);
    }
}

class JFormFieldSrfrcache extends JWElementSrfrcache
{
    public $type = 'srfrcache';
}

class JElementSrfrcache extends JWElementSrfrcache
{
    public $_name = 'srfrcache';
}
