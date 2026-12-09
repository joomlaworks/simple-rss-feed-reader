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

/* Here we call the stylesheet template.css from a folder called 'css' and located at the same directory with this template file. */
$filePath = JURI::root(true).str_replace(JPATH_SITE, '', dirname(__FILE__));

if (version_compare(JVERSION, '1.6', 'ge')) {
    $document->addStyleSheet($filePath.'/css/template.css?v='.SRFR_VERSION);
} else {
    $app = JFactory::getApplication();
    if ($app->getCfg('caching')) {
        echo '<link href="'.$filePath.'/css/template.css?v='.SRFR_VERSION.'" rel="stylesheet" />';
    } else {
        $document->addStyleSheet($filePath.'/css/template.css?v='.SRFR_VERSION);
    }
}

?>
<div class="srfrContainer <?php echo $moduleclass_sfx; ?>">

    <?php if($feedsBlockPreText): ?>
    <p class="srfrPreText"><?php echo $feedsBlockPreText; ?></p>
    <?php endif; ?>

    <?php if (isset($output) && count($output)): ?>
    <ul class="srfrList">
        <?php foreach($output as $key=>$feed): ?>
        <li class="srfrRow<?php echo ($key % 2 == 0) ? ' srfrRowIsOdd' : ' srfrRowIsEven'; ?>">
            <?php if($feedItemTitle): ?>
            <h3><a target="_blank"<?php echo $feedLinkRel; ?> href="<?php echo $feed->itemLink; ?>"><?php echo $feed->itemTitle; ?></a></h3>
            <?php endif; ?>

            <?php if($feedTitle): ?>
            <span class="srfrFeedSource">
                <a target="_blank"<?php echo $feedLinkRel; ?> href="<?php echo $feed->siteURL; ?>"><?php echo $feed->feedTitle; ?></a>
            </span>
            <?php endif; ?>

            <?php if($feedItemDate && $feed->itemDateRSS): ?>
            <time class="srfrFeedItemDate" datetime="<?php echo $feed->itemDateRSS; ?>"><?php echo $feed->itemDate; ?></time>
            <?php endif; ?>

            <?php if (!empty($feedItemCategories) && !empty($feed->itemCategories)): ?>
            <span class="srfrCategories"><?php echo JText::_('MOD_JW_SRFR_CATEGORIES'); ?>: <?php foreach ($feed->itemCategories as $i => $category): ?><?php echo $i ? ', ' : ''; ?><span class="srfrCategory"><?php echo $category; ?></span><?php endforeach; ?></span>
            <?php endif; ?>

            <?php if($feedItemDescription || $feed->feedImageSrc): ?>
            <p>
                <?php if($feed->feedImageSrc): ?>
                <a target="_blank"<?php echo $feedLinkRel; ?> href="<?php echo $feed->itemLink; ?>">
                    <img class="srfrImage" src="<?php echo $feed->feedImageSrc; ?>"<?php if ($feed->feedImageSrcset): ?> srcset="<?php echo $feed->feedImageSrcset; ?>" sizes="<?php echo $feed->feedImageSizes; ?>"<?php endif; ?><?php if ($feed->feedImageWidth): ?> width="<?php echo $feed->feedImageWidth; ?>" height="<?php echo $feed->feedImageHeight; ?>"<?php endif; ?> alt="<?php echo $feed->itemTitle; ?>" loading="lazy" decoding="async" />
                </a>
                <?php endif; ?>

                <?php if($feedItemDescription): ?>
                <?php echo $feed->itemDescription; ?>
                <?php endif; ?>
            </p>
            <?php endif; ?>

            <?php if($feedItemReadMore): ?>
            <span class="srfrReadMore">
                <a target="_blank"<?php echo $feedLinkRel; ?> href="<?php echo $feed->itemLink; ?>"><?php echo JText::_('MOD_JW_SRFR_READ_MORE'); ?></a>
            </span>
            <?php endif; ?>

            <div class="clr"></div>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <?php if($feedsBlockPostText): ?>
    <p class="srfrPostText"><?php echo $feedsBlockPostText; ?></p>
    <?php endif; ?>

    <?php if($feedsBlockPostLink): ?>
    <p class="srfrPostTextLink"><a href="<?php echo $feedsBlockPostLinkURL; ?>"><?php echo $feedsBlockPostLinkTitle; ?></a></p>
    <?php endif; ?>
</div>

<div class="clr"></div>
