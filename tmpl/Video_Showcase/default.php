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

/*
 * Video showcase: the latest video in a large player, the others in a list next to it.
 * YouTube and Vimeo links play in place (the player loads only when a video is played, from youtube-nocookie.com
 * or with Vimeo's "do not track"); other links open in a new window. Icons: Bootstrap Icons (MIT).
 */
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

// Video details from an item link (values in the layout are already HTML-escaped)
$srfrVideo = function ($link) {
    $url = html_entity_decode((string) $link, ENT_QUOTES, 'UTF-8');
    $video = array('embed' => '', 'poster' => '', 'hires' => '', 'thumb' => '');
    if (preg_match('#^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $url, $m)) {
        $video['embed']  = 'https://www.youtube-nocookie.com/embed/'.$m[1].'?autoplay=1&rel=0';
        $video['poster'] = 'https://i.ytimg.com/vi/'.$m[1].'/hqdefault.jpg';
        $video['hires']  = 'https://i.ytimg.com/vi/'.$m[1].'/maxresdefault.jpg';
        $video['thumb']  = 'https://i.ytimg.com/vi/'.$m[1].'/mqdefault.jpg';
    } elseif (preg_match('#^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)#', $url, $m)) {
        $video['embed'] = 'https://player.vimeo.com/video/'.$m[1].'?autoplay=1&dnt=1';
    }
    foreach ($video as $key => $value) {
        $video[$key] = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
    return $video;
};

// "Subscribe" link: YouTube channels, and channel uploads playlists (UU... = the channel's UC... id)
$srfrSubscribe = '';
$srfrAllLink = '';
if (isset($output) && count($output)) {
    $site = html_entity_decode((string) $output[0]->siteURL, ENT_QUOTES, 'UTF-8');
    if (preg_match('#^https://(?:www\.)?youtube\.com/(channel/UC[A-Za-z0-9_-]+|@[A-Za-z0-9._-]+)/?$#', $site, $m)) {
        $srfrSubscribe = 'https://www.youtube.com/'.$m[1].'?sub_confirmation=1';
    } elseif (preg_match('#^https://(?:www\.)?youtube\.com/playlist\?list=UU([A-Za-z0-9_-]+)$#', $site, $m)) {
        $srfrSubscribe = 'https://www.youtube.com/channel/UC'.$m[1].'?sub_confirmation=1';
    }
    $srfrSubscribe = htmlspecialchars($srfrSubscribe, ENT_QUOTES, 'UTF-8');
    $srfrAllLink = $output[0]->siteURL;
}
$srfrId = 'srfrVideo'.(isset($module->id) ? (int) $module->id : substr(md5(uniqid('', true)), 0, 8));

$srfrIconPlay = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-play-fill" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="m11.596 8.697-6.363 3.692c-.54.313-1.233-.066-1.233-.697V4.308c0-.63.692-1.01 1.233-.696l6.363 3.692a.802.802 0 0 1 0 1.393"/></svg>';
$srfrIconYouTube = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-youtube" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M8.051 1.999h.089c.822.003 4.987.033 6.11.335a2.01 2.01 0 0 1 1.415 1.42c.101.38.172.883.22 1.402l.01.104.022.26.008.104c.065.914.073 1.77.074 1.957v.075c-.001.194-.01 1.108-.082 2.06l-.008.105-.009.104c-.05.572-.124 1.14-.235 1.558a2.01 2.01 0 0 1-1.415 1.42c-1.16.312-5.569.334-6.18.335h-.142c-.309 0-1.587-.006-2.927-.052l-.17-.006-.087-.004-.171-.007-.171-.007c-1.11-.049-2.167-.128-2.654-.26a2.01 2.01 0 0 1-1.415-1.419c-.111-.417-.185-.986-.235-1.558L.09 9.82l-.008-.104A31 31 0 0 1 0 7.68v-.123c.002-.215.01-.958.064-1.778l.007-.103.003-.052.008-.104.022-.26.01-.104c.048-.519.119-1.023.22-1.402a2.01 2.01 0 0 1 1.415-1.42c.487-.13 1.544-.21 2.654-.26l.17-.007.172-.006.086-.003.171-.007A100 100 0 0 1 7.858 2zM6.4 5.209v4.818l4.157-2.408z"/></svg>';
$srfrIconArrow = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-arrow-right" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path fill-rule="evenodd" d="M1 8a.5.5 0 0 1 .5-.5h11.793l-3.147-3.146a.5.5 0 0 1 .708-.708l4 4a.5.5 0 0 1 0 .708l-4 4a.5.5 0 0 1-.708-.708L13.293 8.5H1.5A.5.5 0 0 1 1 8"/></svg>';

?>
<div class="srfrContainer srfrVideoShowcase <?php echo $moduleclass_sfx; ?>" id="<?php echo $srfrId; ?>">
    <?php if($feedsBlockPreText): ?>
    <p class="srfrPreText"><?php echo $feedsBlockPreText; ?></p>
    <?php endif; ?>

    <?php if (isset($output) && count($output)): ?>
    <?php if(($feedTitle && $output[0]->feedTitle) || $srfrSubscribe): ?>
    <div class="srfrVideoHeader">
        <?php if($feedTitle && $output[0]->feedTitle): ?>
        <?php if($output[0]->siteURL): ?>
        <h3 class="srfrVideoChannel"><a target="_blank"<?php echo $feedLinkRel; ?> href="<?php echo $output[0]->siteURL; ?>"><?php echo $output[0]->feedTitle; ?></a></h3>
        <?php else: ?>
        <h3 class="srfrVideoChannel"><?php echo $output[0]->feedTitle; ?></h3>
        <?php endif; ?>
        <?php endif; ?>
        <?php if($srfrSubscribe): ?>
        <a class="srfrVideoSubscribe" target="_blank"<?php echo $feedLinkRel; ?> href="<?php echo $srfrSubscribe; ?>"><?php echo $srfrIconYouTube; ?><span><?php echo JText::_('MOD_JW_SRFR_VIDEO_SUBSCRIBE'); ?></span></a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="srfrVideoLayout">
        <div class="srfrVideoStage">
            <?php foreach($output as $key=>$feed): $video = $srfrVideo($feed->itemLink); $poster = $video['poster'] ? $video['poster'] : $feed->feedImageSrc; ?>
            <article class="srfrVideoFeature"<?php echo $key ? ' hidden' : ''; ?> data-srfr-index="<?php echo $key; ?>">
                <div class="srfrVideoPlayer">
                    <?php if($video['embed']): ?>
                    <button type="button" class="srfrVideoPlay" data-srfr-embed="<?php echo $video['embed']; ?>" data-srfr-title="<?php echo $feed->itemTitle; ?>" aria-label="<?php echo JText::_('MOD_JW_SRFR_VIDEO_PLAY'); ?>: <?php echo $feed->itemTitle; ?>">
                    <?php else: ?>
                    <a class="srfrVideoPlay" href="<?php echo $feed->itemLink; ?>" target="_blank"<?php echo $feedLinkRel; ?> aria-label="<?php echo JText::_('MOD_JW_SRFR_VIDEO_PLAY'); ?>: <?php echo $feed->itemTitle; ?>">
                    <?php endif; ?>
                        <?php if($poster): ?>
                        <img class="srfrVideoPoster" src="<?php echo $poster; ?>"<?php if($video['hires']): ?> data-srfr-hires="<?php echo $video['hires']; ?>"<?php endif; ?> alt="" loading="<?php echo $key ? 'lazy' : 'eager'; ?>" decoding="async" />
                        <?php endif; ?>
                        <span class="srfrVideoPlayIcon"><?php echo $srfrIconPlay; ?></span>
                    <?php echo $video['embed'] ? '</button>' : '</a>'; ?>
                </div>

                <?php if($feedItemDate && $feed->itemDateRSS): ?>
                <time class="srfrFeedItemDate" datetime="<?php echo $feed->itemDateRSS; ?>"><?php echo $feed->itemDate; ?></time>
                <?php endif; ?>

                <?php if($feedItemTitle): ?>
                <h3 class="srfrVideoTitle"><a target="_blank"<?php echo $feedLinkRel; ?> href="<?php echo $feed->itemLink; ?>"><?php echo $feed->itemTitle; ?></a></h3>
                <?php endif; ?>

                <?php if (!empty($feedItemCategories) && !empty($feed->itemCategories)): ?>
                <span class="srfrCategories"><?php echo JText::_('MOD_JW_SRFR_CATEGORIES'); ?>: <?php foreach ($feed->itemCategories as $i => $category): ?><?php echo $i ? ', ' : ''; ?><span class="srfrCategory"><?php echo $category; ?></span><?php endforeach; ?></span>
                <?php endif; ?>

                <?php if($feedItemDescription && $feed->itemDescription): ?>
                <div class="srfrVideoDescription"><?php echo $feed->itemDescription; ?></div>
                <?php endif; ?>

                <?php if($feedItemReadMore): ?>
                <a class="srfrReadMore" target="_blank"<?php echo $feedLinkRel; ?> href="<?php echo $feed->itemLink; ?>"><?php echo JText::_('MOD_JW_SRFR_READ_MORE'); ?></a>
                <?php endif; ?>
            </article>
            <?php endforeach; ?>
        </div>

        <?php if(count($output) > 1): ?>
        <aside class="srfrVideoAside">
            <h4 class="srfrVideoAsideTitle"><?php echo JText::_('MOD_JW_SRFR_VIDEO_MORE'); ?></h4>
            <ul class="srfrVideoList">
                <?php foreach($output as $key=>$feed): $video = $srfrVideo($feed->itemLink); $thumb = $video['thumb'] ? $video['thumb'] : $feed->feedImageSrc; ?>
                <li class="srfrVideoItem"<?php echo $key ? '' : ' aria-current="true"'; ?>>
                    <a class="srfrVideoLink" href="<?php echo $feed->itemLink; ?>" target="_blank"<?php echo $feedLinkRel; ?> data-srfr-index="<?php echo $key; ?>">
                        <span class="srfrVideoThumb">
                            <?php if($thumb): ?>
                            <img src="<?php echo $thumb; ?>" alt="" loading="lazy" decoding="async" />
                            <?php endif; ?>
                            <span class="srfrVideoPlayIcon"><?php echo $srfrIconPlay; ?></span>
                        </span>
                        <span class="srfrVideoMeta">
                            <?php if($feedItemDate && $feed->itemDateRSS): ?>
                            <time class="srfrFeedItemDate" datetime="<?php echo $feed->itemDateRSS; ?>"><?php echo $feed->itemDate; ?></time>
                            <?php endif; ?>
                            <span class="srfrVideoItemTitle"><?php echo $feed->itemTitle; ?></span>
                        </span>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php if($feedsBlockPostLink): ?>
            <a class="srfrVideoAll" href="<?php echo $feedsBlockPostLinkURL; ?>"><?php echo $feedsBlockPostLinkTitle ? $feedsBlockPostLinkTitle : JText::_('MOD_JW_SRFR_VIDEO_ALL'); ?><?php echo $srfrIconArrow; ?></a>
            <?php elseif($srfrAllLink): ?>
            <a class="srfrVideoAll" href="<?php echo $srfrAllLink; ?>" target="_blank"<?php echo $feedLinkRel; ?>><?php echo JText::_('MOD_JW_SRFR_VIDEO_ALL'); ?><?php echo $srfrIconArrow; ?></a>
            <?php endif; ?>
        </aside>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if($feedsBlockPostText): ?>
    <p class="srfrPostText"><?php echo $feedsBlockPostText; ?></p>
    <?php endif; ?>
</div>
<script src="<?php echo $filePath; ?>/js/template.js?v=<?php echo SRFR_VERSION; ?>" defer></script>
