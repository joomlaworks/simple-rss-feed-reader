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

require_once dirname(__FILE__).'/includes/compat.php';
require_once dirname(__FILE__).'/includes/text.php';
require_once dirname(__FILE__).'/includes/parser.php';
require_once dirname(__FILE__).'/includes/http.php';
require_once dirname(__FILE__).'/includes/image.php';

class SimpleRssFeedReaderHelper
{
    // ----- Configuration (set from the module parameters in the constructor) -----

    /** Module instance ID: keys the feed cache group and the thumbnail folder */
    public $moduleId = 0;

    /** Feed URLs */
    public $feeds = array();

    /** Maximum items taken from each feed */
    public $perFeedItems = 5;

    /** Maximum items displayed from all feeds */
    public $totalFeedItems = 10;

    /** Time limit for fetching feeds, in seconds */
    public $feedTimeout = 10;

    /** date_desc, date_asc, none (feed order, as given) or random */
    public $feedOrder = 'date_desc';

    /** date() format for item dates */
    public $dateFormat = 'M j, Y | H:i';

    /** Word limit for descriptions (0 = keep filtered HTML) */
    public $wordLimit = 40;

    /** Maximum categories shown per item (0 = all) */
    public $categoryLimit = 5;

    /** none, html, webp or wsrv */
    public $imageHandling = 'webp';

    /** Desktop thumbnail width (px) */
    public $imageWidth = 200;

    /** Mobile thumbnail width (px), 0 = off */
    public $imageWidthMobile = 0;

    /** Feed refresh interval, in minutes */
    public $feedCacheTime = 30;

    /** Unused thumbnails are deleted after this many days */
    public $thumbCacheTime = 1;

    /** Maximum new images processed on a single page view */
    public $thumbBudget = 4;

    /** Viewport width (px) up to which the mobile thumbnail is used */
    public $mobileBreakpoint = 767;

    // ----- Collaborators and environment (created on first use; replaceable in tests) -----

    /** @var SimpleRssFeedReaderHttp  for feeds */
    public $http;

    /** @var SimpleRssFeedReaderHttp  for images */
    public $imageHttp;

    /** @var SimpleRssFeedReaderCacheAdapter */
    public $cache;

    /** @var SimpleRssFeedReaderImage */
    public $image;

    /** Filesystem root of the site */
    public $siteRoot = '';

    /** URL path of the site root (no trailing slash) */
    public $siteUrl = '';

    /** Current time (null = time()) */
    public $now = null;

    /** Thumbnails created during the current run */
    protected $thumbsCreated = 0;

    /**
     * @param   object  $params  Module parameters (JRegistry/JParameter)
     * @param   object  $module  The module record (for its ID)
     */
    public function __construct($params = null, $module = null)
    {
        $this->siteRoot = JPATH_SITE;
        $this->siteUrl  = rtrim(JUri::root(true), '/');

        if (is_object($module) && isset($module->id)) {
            $this->moduleId = (int) $module->id;
        }
        if (!is_object($params)) {
            return;
        }

        // Fallbacks match v4, so modules that never stored a value render as before
        $this->feeds            = self::splitFeeds(self::param($params, 'srfrFeeds', ''));
        $this->perFeedItems     = max(1, (int) self::param($params, 'perFeedItems', 5));
        $this->totalFeedItems   = max(1, (int) self::param($params, 'totalFeedItems', 10));
        $this->feedTimeout      = max(1, (int) self::param($params, 'feedTimeout', 10));
        $this->feedOrder        = (string) self::param($params, 'feedOrder', 'date_desc');
        $this->dateFormat       = SimpleRssFeedReaderText::translateDateFormat(self::param($params, 'feedItemDateFormat', '%b %e, %Y | %H:%M %P'));
        $this->wordLimit        = max(0, (int) self::param($params, 'feedItemDescriptionWordlimit', 40));
        $this->imageHandling    = self::normalizeImageHandling(self::param($params, 'feedItemImageHandling', 2));
        $this->imageWidth       = max(1, (int) self::param($params, 'feedItemImageResizeWidth', 200));
        $this->imageWidthMobile = max(0, (int) self::param($params, 'feedItemImageResizeWidthMobile', 0));
        $this->feedCacheTime    = max(1, (int) self::param($params, 'srfrCacheTime', 30));
        $this->thumbCacheTime   = max(1, (int) self::param($params, 'srfrThumbCacheTime', 1));
        $this->categoryLimit    = max(0, (int) self::param($params, 'feedItemCategoriesLimit', 5));
    }

    /**
     * Read a parameter. Joomla 1.5's INI parameters split values containing '|' into arrays: join them back.
     */
    public static function param($params, $key, $default = null)
    {
        $value = $params->get($key, $default);
        if (is_array($value)) {
            $value = implode('|', $value);
        }
        return $value;
    }

    /**
     * Map stored image-handling values (legacy numbers or names) to a name.
     */
    public static function normalizeImageHandling($value)
    {
        $value = strtolower(trim((string) $value));
        $legacy = array('0' => 'none', '1' => 'html', '2' => 'wsrv');
        if (isset($legacy[$value])) {
            return $legacy[$value];
        }
        return in_array($value, array('none', 'html', 'webp', 'wsrv')) ? $value : 'wsrv';
    }

    protected static function splitFeeds($text)
    {
        $feeds = array();
        foreach (preg_split('/[\r\n]+/', (string) $text) as $line) {
            $line = trim($line);
            if ($line !== '') {
                $feeds[] = $line;
            }
        }
        return $feeds;
    }

    // ----- Public API -----

    /**
     * Items to render. All string values are HTML-safe.
     *
     * @return  array  of stdClass
     */
    public function getFeeds()
    {
        return $this->build(false, $this->thumbBudget);
    }

    /**
     * Fetch every feed now and create every thumbnail, without the per-view limit.
     *
     * @return  array  array('items' => int, 'thumbnails' => int)
     */
    public function warmUp()
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        $this->thumbsCreated = 0;
        $items = $this->build(true, PHP_INT_MAX);
        return array('items' => count($items), 'thumbnails' => $this->thumbsCreated);
    }

    /**
     * Remove this module's cached feeds and thumbnails.
     */
    public function purge()
    {
        $this->setup();
        $this->cache->clean();
        // the module's own output cache (Joomla module caching)
        $outputGroup = SimpleRssFeedReaderCompat::isJ('1.6') ? 'com_modules' : 'mod_jw_srfr';
        $outputCache = SimpleRssFeedReaderCompat::cache($outputGroup, 1);
        $outputCache->clean();
        self::removeDir($this->thumbDir());
        return !is_dir($this->thumbDir());
    }

    /**
     * Number and total size of this module's thumbnails.
     */
    public function thumbnailStats()
    {
        $stats = array('files' => 0, 'bytes' => 0);
        $files = glob($this->thumbDir().'/*.webp');
        foreach ($files ? $files : array() as $file) {
            $stats['files']++;
            $stats['bytes'] += (int) @filesize($file);
        }
        return $stats;
    }

    // ----- Internals -----

    protected function setup()
    {
        if (!$this->http) {
            $this->http = new SimpleRssFeedReaderHttp();
            $this->http->timeout = $this->feedTimeout;
        }
        if (!$this->imageHttp) {
            $this->imageHttp = new SimpleRssFeedReaderHttp();
            $this->imageHttp->timeout = 5;
            $this->imageHttp->maxBytes = 15728640;
            // image URLs come from feed content: never let them reach the server's own network
            $this->imageHttp->blockPrivate = true;
        }
        if (!$this->image) {
            $this->image = new SimpleRssFeedReaderImage();
        }
        if (!$this->cache) {
            // Joomla expires entries long after our own refresh time, so a stale copy can stand in when a feed is down
            $this->cache = SimpleRssFeedReaderCompat::cache('mod_jw_srfr_'.$this->moduleId, max(7 * 1440, 2 * $this->feedCacheTime));
        }
    }

    protected function time()
    {
        return $this->now !== null ? (int) $this->now : time();
    }

    protected function build($force, $thumbBudget)
    {
        $this->setup();
        $feeds = $this->loadFeeds($force);

        // Flatten, with a sequence number that keeps feed order and makes sorting stable
        $entries = array();
        foreach ($feeds as $feedIndex => $feed) {
            foreach (array_slice($feed->items, 0, $this->perFeedItems) as $itemIndex => $item) {
                $entries[] = array('feed' => $feed, 'item' => $item, 'seq' => $feedIndex * 10000 + $itemIndex);
            }
        }

        switch ($this->feedOrder) {
            case 'date_desc':
                usort($entries, array($this, 'compareDesc'));
                break;
            case 'date_asc':
                usort($entries, array($this, 'compareAsc'));
                break;
            case 'random':
                shuffle($entries);
                break;
            default: // 'none': as the feeds give them
                usort($entries, array($this, 'compareSeq'));
        }
        $entries = array_slice($entries, 0, $this->totalFeedItems);

        $output = array();
        foreach ($entries as $entry) {
            $output[] = $this->makeItem($entry['feed'], $entry['item']);
        }

        if ($this->imageHandling !== 'none') {
            $this->attachImages($output, $entries, $thumbBudget);
        }
        return $output;
    }

    public function compareSeq($a, $b)
    {
        return $a['seq'] - $b['seq'];
    }

    public function compareDesc($a, $b)
    {
        return $this->compareDates($a, $b, -1);
    }

    public function compareAsc($a, $b)
    {
        return $this->compareDates($a, $b, 1);
    }

    /** Dated items first (by date), undated after; ties keep feed order */
    protected function compareDates($a, $b, $direction)
    {
        $ta = $a['item']->timestamp;
        $tb = $b['item']->timestamp;
        if ($ta !== $tb) {
            if (!$ta) {
                return 1;
            }
            if (!$tb) {
                return -1;
            }
            return $ta < $tb ? -$direction : $direction;
        }
        return $a['seq'] - $b['seq'];
    }

    /**
     * Parsed feeds, keyed by their position in the feed list. Uses the cache, refetches stale feeds in parallel.
     */
    protected function loadFeeds($force)
    {
        $now = $this->time();
        $fresh = $this->feedCacheTime * 60;
        $retry = min($this->feedCacheTime, 5) * 60;

        $parsed = array();
        $entries = array();
        $toFetch = array();
        foreach ($this->feeds as $index => $url) {
            $entry = $this->cache->get(md5($url));
            if (!is_array($entry) || !isset($entry['body'], $entry['fetched'], $entry['checked'])) {
                $entry = null;
            }
            $entries[$index] = $entry;
            if ($entry && !$force && ($now - $entry['fetched'] < $fresh || $now - $entry['checked'] < $retry)) {
                if ($entry['body'] === '') {
                    continue; // never loaded: wait for the retry interval
                }
                $feed = SimpleRssFeedReaderParser::parse($entry['body'], $url);
                if ($feed) {
                    $parsed[$index] = $feed;
                    continue;
                }
            }
            $toFetch[$index] = $url;
        }

        if ($toFetch) {
            foreach ($this->http->fetchMany($toFetch) as $index => $result) {
                $url = $toFetch[$index];
                $feed = $result['ok'] ? SimpleRssFeedReaderParser::parse($result['body'], $url) : false;
                if ($feed) {
                    $this->cache->store(array('fetched' => $now, 'checked' => $now, 'body' => $result['body']), md5($url));
                    $parsed[$index] = $feed;
                    continue;
                }

                $this->report('Could not load the feed '.$url.' ('.($result['ok'] ? 'not a valid RSS/Atom feed' : $result['error']).')');
                // keep serving the last good copy (if any); try again after the retry interval
                $entry = $entries[$index] ? $entries[$index] : array('fetched' => 0, 'checked' => 0, 'body' => '');
                $entry['checked'] = $now;
                $this->cache->store($entry, md5($url));
                if ($entry['body'] !== '') {
                    $feed = SimpleRssFeedReaderParser::parse($entry['body'], $url);
                    if ($feed) {
                        $parsed[$index] = $feed;
                    }
                }
            }
        }

        ksort($parsed);
        return $parsed;
    }

    protected function makeItem($feed, $item)
    {
        $out = new stdClass();
        $out->itemTitle       = SimpleRssFeedReaderText::e(SimpleRssFeedReaderText::titleText($item->title));
        $out->itemLink        = SimpleRssFeedReaderText::e($item->link);
        $out->itemTimestamp   = (int) $item->timestamp;
        $out->itemDate        = $item->timestamp ? SimpleRssFeedReaderText::e(SimpleRssFeedReaderCompat::formatDate($item->timestamp, $this->dateFormat)) : '';
        $out->itemDateRSS     = $item->timestamp ? gmdate('c', $item->timestamp) : '';
        $out->itemAuthor      = SimpleRssFeedReaderText::e(SimpleRssFeedReaderText::plainText($item->author));
        $categories = isset($item->categories) ? $item->categories : array();
        if ($this->categoryLimit > 0) {
            $categories = array_slice($categories, 0, $this->categoryLimit);
        }
        $out->itemCategories  = array_map(array('SimpleRssFeedReaderText', 'e'), $categories);
        if ($this->wordLimit > 0) {
            $out->itemDescription = SimpleRssFeedReaderText::limitWords(SimpleRssFeedReaderText::e(SimpleRssFeedReaderText::plainText($item->description)), $this->wordLimit);
        } else {
            $out->itemDescription = SimpleRssFeedReaderText::sanitizeHtml($item->description);
        }
        $out->feedTitle       = SimpleRssFeedReaderText::limitWords(SimpleRssFeedReaderText::e(SimpleRssFeedReaderText::titleText($feed->title)), 10);
        $out->feedURL         = SimpleRssFeedReaderText::e(SimpleRssFeedReaderText::safeUrl($feed->subscribeUrl));
        $out->siteURL         = SimpleRssFeedReaderText::e($feed->link);
        $out->feedImageSrc    = '';
        $out->feedImageSrcset = '';
        $out->feedImageSizes  = '';
        $out->feedImageWidth  = 0;
        $out->feedImageHeight = 0;
        return $out;
    }

    // ----- Images -----

    protected function attachImages(&$output, $entries, $budget)
    {
        $useMobile = $this->imageWidthMobile > 0 && $this->imageWidthMobile < $this->imageWidth;
        $local = array();

        $fallback = array();
        $sources = array(); // entry => image used
        if ($this->imageHandling === 'webp') {
            $local = $this->localThumbnails($entries, $budget, $useMobile, $fallback);
            // YouTube max resolution images that don't exist: use the feed's own thumbnail instead
            $retry = array();
            foreach ($entries as $i => $entry) {
                $images = $entry['item']->images;
                if (count($images) > 1 && self::isYoutubeMaxResolution($images[0]) && isset($fallback[$images[0]]) && $fallback[$images[0]] === 'none') {
                    $copy = $entry;
                    $copy['item'] = clone $entry['item'];
                    $copy['item']->images = array_slice($images, 1);
                    $retry[$i] = $copy;
                    $sources[$i] = $images[1];
                }
            }
            if ($retry) {
                $local = $local + $this->localThumbnails($retry, $budget, $useMobile, $fallback);
            }
        } elseif ($this->imageHandling === 'html') {
            // Browsers can't fall back (YouTube answers a missing image with 404 *and* a placeholder image)
            $sources = $this->checkYoutubeMaxResolution($entries, $budget);
        }

        foreach ($entries as $i => $entry) {
            if (!$entry['item']->images) {
                continue;
            }
            $src = isset($sources[$i]) ? $sources[$i] : $entry['item']->images[0];
            // wsrv.nl: if a YouTube max resolution image doesn't exist, let wsrv.nl use the feed's thumbnail
            $default = count($entry['item']->images) > 1 && self::isYoutubeMaxResolution($src) ? $entry['item']->images[1] : '';
            $item = $output[$i];

            if ($this->imageHandling === 'html') {
                $item->feedImageSrc = SimpleRssFeedReaderText::e($src);
                continue;
            }
            if (isset($fallback[$src]) && $fallback[$src] === 'none') {
                continue; // the source is missing or not an image
            }
            if (isset($fallback[$src]) && $fallback[$src] === 'html') {
                // on a private network: only visitors' browsers may be able to load it
                $item->feedImageSrc = SimpleRssFeedReaderText::e($src);
                continue;
            }

            if (isset($local[$src])) {
                $thumbs = $local[$src];
                $item->feedImageSrc    = SimpleRssFeedReaderText::e($thumbs['desktop']['url']);
                $item->feedImageWidth  = $thumbs['desktop']['width'];
                $item->feedImageHeight = $thumbs['desktop']['height'];
                if ($useMobile && isset($thumbs['mobile'])) {
                    $item->feedImageSrcset = SimpleRssFeedReaderText::e($thumbs['mobile']['url'].' '.$thumbs['mobile']['width'].'w, '.$thumbs['desktop']['url'].' '.$thumbs['desktop']['width'].'w');
                    $item->feedImageSizes  = $this->sizes($thumbs['mobile']['width'], $thumbs['desktop']['width']);
                }
                continue;
            }

            // wsrv mode, or local processing not possible (yet) for this image
            $item->feedImageSrc = SimpleRssFeedReaderText::e($this->wsrvUrl($src, $this->imageWidth, $default));
            if ($useMobile) {
                $item->feedImageSrcset = SimpleRssFeedReaderText::e($this->wsrvUrl($src, $this->imageWidthMobile, $default).' '.$this->imageWidthMobile.'w, '.$this->wsrvUrl($src, $this->imageWidth, $default).' '.$this->imageWidth.'w');
                $item->feedImageSizes  = $this->sizes($this->imageWidthMobile, $this->imageWidth);
            }
        }
    }

    protected function sizes($mobile, $desktop)
    {
        return '(max-width: '.(int) $this->mobileBreakpoint.'px) '.(int) $mobile.'px, '.(int) $desktop.'px';
    }

    protected function wsrvUrl($src, $width, $default = '')
    {
        return 'https://wsrv.nl/?url='.rawurlencode($src).'&w='.(int) $width.'&output=webp'.($default !== '' ? '&default='.rawurlencode($default) : '');
    }

    /**
     * For the HTML image mode: whether each YouTube max resolution image exists, checked once and remembered in a
     * marker next to the thumbnails ('1' kept while used, '0' re-checked after the feed refresh interval, as
     * YouTube adds it later for new HD uploads). Until known, the feed's own thumbnail is used.
     *
     * @return  array  entry => image to use instead of the max resolution one
     */
    protected function checkYoutubeMaxResolution($entries, $budget)
    {
        $dir = $this->thumbDir();
        $writable = (is_dir($dir) || @mkdir($dir, 0755, true)) && is_writable($dir);
        $now = $this->time();
        $sources = array();
        $pending = array();
        foreach ($entries as $i => $entry) {
            $images = $entry['item']->images;
            if (count($images) < 2 || !self::isYoutubeMaxResolution($images[0])) {
                continue;
            }
            $marker = $dir.'/'.md5($images[0]).'.yt';
            $known = is_file($marker) ? trim((string) @file_get_contents($marker)) : '';
            if ($known === '1') {
                if (@filemtime($marker) < $now - 86400) {
                    @touch($marker);
                }
                continue;
            }
            $sources[$i] = $images[1];
            if ($known === '0' && @filemtime($marker) > $now - $this->feedCacheTime * 60) {
                continue;
            }
            if ($writable && count($pending) < $budget && !in_array($images[0], $pending)) {
                $pending[$i] = $images[0];
            }
        }
        if ($pending) {
            $results = $this->imageHttp->fetchMany(array_values($pending));
            $n = 0;
            foreach ($pending as $i => $url) {
                $result = $results[$n++];
                if ($result['ok'] && SimpleRssFeedReaderImage::detectFormat($result['body']) !== '') {
                    @file_put_contents($dir.'/'.md5($url).'.yt', '1');
                    unset($sources[$i]);
                    foreach ($sources as $j => $source) {
                        if ($entries[$j]['item']->images[0] === $url) {
                            unset($sources[$j]);
                        }
                    }
                } elseif ($result['status'] >= 400 && $result['status'] < 500) {
                    @file_put_contents($dir.'/'.md5($url).'.yt', '0');
                }
            }
        }
        if ($writable) {
            $this->collectGarbage($dir, $now);
        }
        return $sources;
    }

    protected static function isYoutubeMaxResolution($url)
    {
        return (bool) preg_match('#^https?://i\d*\.ytimg\.com/vi/[A-Za-z0-9_-]+/maxresdefault\.jpg$#', $url);
    }

    protected function thumbDir()
    {
        return $this->siteRoot.'/media/jw_srfr/cache/thumbnails/'.(int) $this->moduleId;
    }

    protected function thumbUrl($file)
    {
        return $this->siteUrl.'/media/jw_srfr/cache/thumbnails/'.(int) $this->moduleId.'/'.$file;
    }

    /**
     * Find or create local WebP thumbnails for the first image of each entry.
     *
     * Sources that can't be thumbnailed get a fallback in $fallback: 'none' (missing or not an image) or 'html'
     * (on a private/reserved address: the original URL is used). Others fall back to wsrv.nl.
     *
     * @return  array  src => array('desktop' => array(url, width, height), 'mobile' => ...)
     */
    protected function localThumbnails($entries, $budget, $useMobile, &$fallback)
    {
        $dir = $this->thumbDir();
        $now = $this->time();
        $widths = $useMobile ? array('desktop' => $this->imageWidth, 'mobile' => $this->imageWidthMobile) : array('desktop' => $this->imageWidth);
        $found = array();
        $missing = array();

        $writable = (is_dir($dir) || @mkdir($dir, 0755, true)) && is_writable($dir);
        $canProcess = $writable && $this->image->detectEngine() !== '';

        foreach ($entries as $entry) {
            if (!$entry['item']->images) {
                continue;
            }
            $src = $entry['item']->images[0];
            if (isset($found[$src]) || isset($missing[$src])) {
                continue;
            }
            $hash = md5($src);
            $thumbs = array();
            foreach ($widths as $kind => $width) {
                $existing = glob($dir.'/'.$hash.'_'.$width.'_*.webp');
                if ($existing && preg_match('#_(\d+)x(\d+)\.webp$#', $existing[0], $match)) {
                    $thumbs[$kind] = array('url' => $this->thumbUrl(basename($existing[0])), 'width' => (int) $match[1], 'height' => (int) $match[2]);
                    // keep files in use out of reach of the clean-up (touch at most once a day)
                    if (@filemtime($existing[0]) < $now - 86400) {
                        @touch($existing[0]);
                    }
                }
            }
            if (count($thumbs) === count($widths)) {
                $found[$src] = $thumbs;
                continue;
            }
            // Failure markers hold 'none', 'html' or 'wsrv' (see above) and are valid for the feed refresh interval
            $failMarker = $dir.'/'.$hash.'.fail';
            if (is_file($failMarker) && @filemtime($failMarker) > $now - $this->feedCacheTime * 60) {
                $kind = trim((string) @file_get_contents($failMarker));
                if ($kind === 'none' || $kind === 'html') {
                    $fallback[$src] = $kind;
                }
                continue;
            }
            if (!$canProcess || count($missing) >= $budget) {
                continue;
            }
            $missing[$src] = $hash;
        }

        if ($missing) {
            $downloads = $this->imageHttp->fetchMany(array_keys($missing));
            foreach (array_keys($missing) as $i => $src) {
                $hash = $missing[$src];
                $result = $downloads[$i];
                $thumbs = array();
                $isImage = $result['ok'] && SimpleRssFeedReaderImage::detectFormat($result['body']) !== '';
                if ($isImage) {
                    // Marker first: if processing dies (e.g. out of memory), later views use wsrv.nl instead of retrying
                    @file_put_contents($dir.'/'.$hash.'.fail', 'wsrv');
                    foreach ($widths as $kind => $width) {
                        $tmpName = $hash.'_'.$width.'_tmp.webp';
                        $dims = $this->image->makeWebp($result['body'], $width, $dir.'/'.$tmpName);
                        if (!$dims) {
                            break;
                        }
                        $file = $hash.'_'.$width.'_'.$dims[0].'x'.$dims[1].'.webp';
                        if (!@rename($dir.'/'.$tmpName, $dir.'/'.$file)) {
                            @unlink($dir.'/'.$tmpName);
                            break;
                        }
                        $this->thumbsCreated++;
                        $thumbs[$kind] = array('url' => $this->thumbUrl($file), 'width' => $dims[0], 'height' => $dims[1]);
                    }
                }
                if (count($thumbs) === count($widths)) {
                    @unlink($dir.'/'.$hash.'.fail');
                    $found[$src] = $thumbs;
                    continue;
                }
                // Missing (4xx) or not an image: show none. Private address: original URL.
                // Unreadable here, or a temporary failure: let wsrv.nl try.
                if (($result['ok'] && !$isImage) || ($result['status'] >= 400 && $result['status'] < 500)) {
                    $kind = 'none';
                } elseif (!$result['ok'] && strpos($result['error'], 'Blocked address') === 0) {
                    $kind = 'html';
                } else {
                    $kind = 'wsrv';
                }
                @file_put_contents($dir.'/'.$hash.'.fail', $kind);
                if ($kind !== 'wsrv') {
                    $fallback[$src] = $kind;
                }
                $this->report('Could not create a thumbnail for '.$src.($result['ok'] ? ($isImage ? '' : ' (not an image)') : ' ('.$result['error'].')'));
            }
        }

        if ($writable) {
            $this->collectGarbage($dir, $now);
        }
        return $found;
    }

    /**
     * At most once an hour, delete thumbnails (and markers) not used for thumbCacheTime days.
     */
    protected function collectGarbage($dir, $now)
    {
        $marker = $dir.'/.gc';
        if (is_file($marker) && @filemtime($marker) > $now - 3600) {
            return;
        }
        @touch($marker);
        $limit = $now - $this->thumbCacheTime * 86400;
        $files = glob($dir.'/*');
        foreach ($files ? $files : array() as $file) {
            if (is_file($file) && @filemtime($file) < $limit) {
                @unlink($file);
            }
        }

        // Folders of other module instances that haven't rendered for that long (e.g. deleted modules)
        $folders = glob(dirname($dir).'/*', GLOB_ONLYDIR);
        foreach ($folders ? $folders : array() as $folder) {
            if ($folder === $dir || !ctype_digit(basename($folder))) {
                continue;
            }
            $lastUsed = is_file($folder.'/.gc') ? @filemtime($folder.'/.gc') : @filemtime($folder);
            if ($lastUsed && $lastUsed < $limit) {
                self::removeDir($folder);
            }
        }
    }

    protected static function removeDir($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        $files = scandir($dir);
        foreach ($files ? $files : array() as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $path = $dir.'/'.$file;
            if (is_dir($path) && !is_link($path)) {
                self::removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /**
     * Log a problem; show it on the page only to Super Users with debugging on. Visitors never see it.
     */
    protected function report($message)
    {
        SimpleRssFeedReaderCompat::log($message);
        if (!defined('JDEBUG') || !JDEBUG) {
            return;
        }
        try {
            $user = JFactory::getUser();
            $isSuper = SimpleRssFeedReaderCompat::isJ('1.6') ? $user->authorise('core.admin') : ((int) $user->get('gid') === 25);
            if ($isSuper) {
                JFactory::getApplication()->enqueueMessage('Simple RSS Feed Reader: '.htmlspecialchars($message, ENT_QUOTES, 'UTF-8'), 'notice');
            }
        } catch (Exception $e) {
            // never break rendering
        }
    }
}
