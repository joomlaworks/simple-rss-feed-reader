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

// Includes (helper.php loads the compat layer and the module's classes)
require_once dirname(__FILE__).'/helper.php';

// JoomlaWorks reference parameters
$mod_name             = 'mod_jw_srfr';
$mod_copyrights_start = "\n\n<!-- JoomlaWorks \"Simple RSS Feed Reader\" Module (v".SRFR_VERSION.") starts here -->\n";
$mod_copyrights_end   = "\n<!-- JoomlaWorks \"Simple RSS Feed Reader\" Module (v".SRFR_VERSION.") ends here -->\n\n";

// API
$document = JFactory::getDocument();

// Template override for templates under development, e.g. ?template=mytemplate
$template = SimpleRssFeedReaderCompat::input('template', '', 'cmd');

// Module parameters (variables available to the sub-templates)
$moduleclass_sfx         = SimpleRssFeedReaderText::e(SimpleRssFeedReaderHelper::param($params, 'moduleclass_sfx', ''));
$mod_template            = preg_replace('/[^A-Za-z0-9_\-\.]/', '', SimpleRssFeedReaderHelper::param($params, 'template', 'default'));
$feedTitle               = SimpleRssFeedReaderHelper::param($params, 'feedTitle', 1);
$feedItemTitle           = SimpleRssFeedReaderHelper::param($params, 'feedItemTitle', 1);
$feedItemDate            = SimpleRssFeedReaderHelper::param($params, 'feedItemDate', 1);
$feedItemDescription     = SimpleRssFeedReaderHelper::param($params, 'feedItemDescription', 1);
$feedItemReadMore        = SimpleRssFeedReaderHelper::param($params, 'feedItemReadMore', 1);
$feedItemCategories      = SimpleRssFeedReaderHelper::param($params, 'feedItemCategories', 0);
$feedLinkRel             = SimpleRssFeedReaderHelper::param($params, 'feedLinkRel', 0) ? ' rel="noopener noreferrer"' : '';
$feedsBlockPreText       = SimpleRssFeedReaderHelper::param($params, 'feedsBlockPreText');
$feedsBlockPostText      = SimpleRssFeedReaderHelper::param($params, 'feedsBlockPostText');
$feedsBlockPostLink      = SimpleRssFeedReaderHelper::param($params, 'feedsBlockPostLink');
$feedsBlockPostLinkURL   = SimpleRssFeedReaderText::e(SimpleRssFeedReaderText::safeUrl(SimpleRssFeedReaderHelper::param($params, 'feedsBlockPostLinkURL')));
$feedsBlockPostLinkTitle = SimpleRssFeedReaderText::eKeep(SimpleRssFeedReaderHelper::param($params, 'feedsBlockPostLinkTitle'));
if ($feedsBlockPostLinkURL === '') {
    $feedsBlockPostLink = 0;
}
if ($mod_template === '') {
    $mod_template = 'default';
}

// Fetch content
$srfr   = new SimpleRssFeedReaderHelper($params, $module);
$output = $srfr->getFeeds();

// Output content with template
echo $mod_copyrights_start;

if ($template && file_exists(JPATH_SITE.'/templates/'.$template.'/html/'.$mod_name.'/'.$mod_template.'/default.php')) {
    require JPATH_SITE.'/templates/'.$template.'/html/'.$mod_name.'/'.$mod_template.'/default.php';
} else {
    require JModuleHelper::getLayoutPath($mod_name, $mod_template.'/default');
}

echo $mod_copyrights_end;

// END
