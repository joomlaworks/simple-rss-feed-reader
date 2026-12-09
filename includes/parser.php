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

/**
 * Feed parser for RSS 0.9x/2.0, RSS 1.0 (RDF) and Atom 1.0.
 * Returns raw (unescaped) text values; escaping happens in the helper. Also reads JSON Feed documents.
 */
class SimpleRssFeedReaderParser
{
    const NS_ATOM    = 'http://www.w3.org/2005/Atom';
    const NS_RSS1    = 'http://purl.org/rss/1.0/';
    const NS_RDF     = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';
    const NS_DC      = 'http://purl.org/dc/elements/1.1/';
    const NS_CONTENT = 'http://purl.org/rss/1.0/modules/content/';
    const NS_MEDIA   = 'http://search.yahoo.com/mrss/';
    const NS_ITUNES  = 'http://www.itunes.com/dtds/podcast-1.0.dtd';

    /**
     * Parse a feed document.
     *
     * @param   string  $xml           The raw feed document
     * @param   string  $subscribeUrl  The URL the feed was fetched from
     *
     * @return  stdClass|false  {title, link, subscribeUrl, timestamp, items[]}; false if not a feed
     */
    public static function parse($xml, $subscribeUrl)
    {
        $json = self::parseJson($xml, $subscribeUrl);
        if ($json !== null) {
            return $json;
        }
        $xml = self::prepare($xml);
        if ($xml === '') {
            return false;
        }

        $previous = libxml_use_internal_errors(true);
        $entityLoader = null;
        if (PHP_VERSION_ID < 80000 && function_exists('libxml_disable_entity_loader')) {
            $entityLoader = libxml_disable_entity_loader(true);
        }
        $options = LIBXML_NOCDATA | (defined('LIBXML_NONET') ? LIBXML_NONET : 0);
        $doc = simplexml_load_string($xml, 'SimpleXMLElement', $options);
        if ($doc === false) {
            // Feeds whose root tag repeats a namespace declaration (e.g. two WordPress plugins both
            // hooking rss2_ns) are not well-formed; drop the repeats and try once more.
            $repaired = self::dedupeRootAttributes($xml);
            if ($repaired !== $xml) {
                $doc = simplexml_load_string($repaired, 'SimpleXMLElement', $options);
            }
        }
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($entityLoader !== null) {
            libxml_disable_entity_loader($entityLoader);
        }

        if ($doc === false) {
            return false;
        }

        $root = strtolower($doc->getName());
        if ($root === 'rss') {
            return self::parseRss($doc, $subscribeUrl);
        }
        if ($root === 'rdf') {
            return self::parseRdf($doc, $subscribeUrl);
        }
        if ($root === 'feed') {
            return self::parseAtom($doc, $subscribeUrl);
        }
        return false;
    }

    /**
     * Strip BOM and anything before the XML declaration or root element.
     */
    protected static function prepare($xml)
    {
        $xml = (string) $xml;
        if (substr($xml, 0, 3) === "\xEF\xBB\xBF") {
            $xml = substr($xml, 3);
        }
        $xml = ltrim($xml);
        $start = strpos($xml, '<');
        if ($start === false) {
            return '';
        }
        return substr($xml, $start);
    }

    /**
     * Removes repeated attributes (xmlns, xmlns:prefix or any other) from the document's root start tag,
     * keeping the first of each. Returns the input untouched when the root tag cannot be found.
     */
    protected static function dedupeRootAttributes($xml)
    {
        // Skip the prolog: XML declaration / processing instructions, comments and a doctype.
        $offset = 0;
        while (preg_match('/\G\s*(<\?.*?\?>|<!--.*?-->|<!DOCTYPE[^>\[]*(\[.*?\])?[^>]*>)/s', $xml, $m, 0, $offset)) {
            $offset += strlen($m[0]);
        }
        $attribute = '\s+[^\s=\/>]+\s*=\s*(?:"[^"]*"|\'[^\']*\')';
        if (!preg_match('/\G\s*<([A-Za-z_][\w.:-]*)((?:'.$attribute.')*)(\s*\/?>)/', $xml, $tag, PREG_OFFSET_CAPTURE, $offset)) {
            return $xml;
        }
        preg_match_all('/'.$attribute.'/', $tag[2][0], $all);
        $seen = array();
        $kept = '';
        foreach ($all[0] as $raw) {
            $name = substr(ltrim($raw), 0, strcspn(ltrim($raw), " \t\r\n="));
            if (isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;
            $kept .= $raw;
        }
        if ($kept === $tag[2][0]) {
            return $xml;
        }
        return substr($xml, 0, $tag[2][1]).$kept.substr($xml, $tag[2][1] + strlen($tag[2][0]));
    }

    protected static function newFeed($title, $link, $subscribeUrl, $date)
    {
        $feed = new stdClass();
        $feed->title        = self::text($title);
        $feed->subscribeUrl = (string) $subscribeUrl;
        $feed->link         = SimpleRssFeedReaderText::safeUrl(self::text($link), $subscribeUrl);
        $feed->timestamp    = self::timestamp($date);
        $feed->items        = array();
        return $feed;
    }

    protected static function parseRss($doc, $subscribeUrl)
    {
        $channel = $doc->channel;
        if (!$channel) {
            return false;
        }
        $channelDc = $channel->children(self::NS_DC);
        $feed = self::newFeed(
            $channel->title,
            $channel->link,
            $subscribeUrl,
            self::text($channel->pubDate) !== '' ? $channel->pubDate : $channelDc->date
        );
        $base = $feed->link !== '' ? $feed->link : $subscribeUrl;

        $items = $channel->item;
        if (!count($items)) {
            $items = $doc->item; // RSS 0.9x puts items next to the channel
        }
        foreach ($items as $entry) {
            $dc = $entry->children(self::NS_DC);
            $content = $entry->children(self::NS_CONTENT);

            $description = self::text($entry->description);
            $encoded = self::text($content->encoded);
            if ($description === '') {
                $description = $encoded;
            }

            $item = new stdClass();
            $item->title       = self::text($entry->title);
            $item->link        = SimpleRssFeedReaderText::safeUrl(self::text($entry->link) !== '' ? self::text($entry->link) : self::permalinkGuid($entry), $base);
            $item->timestamp   = self::timestamp(self::text($entry->pubDate) !== '' ? $entry->pubDate : $dc->date);
            $item->description = $description;
            $item->author      = self::text($entry->author) !== '' ? self::text($entry->author) : self::text($dc->creator);
            $item->categories  = self::categories(array_merge(self::texts($entry->category), self::texts($dc->subject)));

            $images = self::mediaImages($entry, $base);
            foreach ($entry->enclosure as $enclosure) {
                if (stripos((string) $enclosure['type'], 'image/') === 0) {
                    $images[] = SimpleRssFeedReaderText::safeUrl((string) $enclosure['url'], $base);
                }
            }
            $images = array_merge($images, self::htmlImages($description.' '.($encoded !== $description ? $encoded : ''), $base));
            $item->images = self::uniqueUrls($images);
            self::extensionFallbacks($item, $entry, $channel, $base);

            $feed->items[] = $item;
        }
        return $feed;
    }

    protected static function parseRdf($doc, $subscribeUrl)
    {
        $rss = $doc->children(self::NS_RSS1);
        $channel = $rss->channel;
        $channelDc = $channel ? $channel->children(self::NS_DC) : null;
        $feed = self::newFeed(
            $channel ? $channel->title : '',
            $channel ? $channel->link : '',
            $subscribeUrl,
            $channelDc ? $channelDc->date : ''
        );
        $base = $feed->link !== '' ? $feed->link : $subscribeUrl;

        foreach ($rss->item as $entry) {
            $dc = $entry->children(self::NS_DC);
            $content = $entry->children(self::NS_CONTENT);
            $description = self::text($entry->description);
            if ($description === '') {
                $description = self::text($content->encoded);
            }

            $item = new stdClass();
            $item->title       = self::text($entry->title);
            $item->link        = SimpleRssFeedReaderText::safeUrl(self::text($entry->link), $base);
            $item->timestamp   = self::timestamp($dc->date);
            $item->description = $description;
            $item->author      = self::text($dc->creator);
            $item->categories  = self::categories(self::texts($dc->subject));
            $item->images      = self::uniqueUrls(array_merge(self::mediaImages($entry, $base), self::htmlImages($description, $base)));
            self::extensionFallbacks($item, $entry, $channel, $base);

            $feed->items[] = $item;
        }
        return $feed;
    }

    protected static function parseAtom($doc, $subscribeUrl)
    {
        $atom = $doc->children(self::NS_ATOM);
        if (!count($atom)) {
            $atom = $doc; // Atom without (or with an old) namespace
        }
        $link = self::atomLink($atom);
        if ($link === '' && $atom->author && preg_match('#^https?://#i', self::text($atom->author->uri))) {
            $link = self::text($atom->author->uri); // e.g. YouTube playlist feeds: the channel
        }
        $feed = self::newFeed($atom->title, $link, $subscribeUrl, $atom->updated);
        $base = $feed->link !== '' ? $feed->link : $subscribeUrl;

        foreach ($atom->entry as $node) {
            $entry = count($node->children(self::NS_ATOM)) ? $node->children(self::NS_ATOM) : $node;

            $description = self::atomContent($entry->content);
            if ($description === '') {
                $description = self::atomContent($entry->summary);
            }

            $item = new stdClass();
            $item->title       = self::text($entry->title);
            $item->link        = SimpleRssFeedReaderText::safeUrl(self::atomLink($entry), $base);
            $item->timestamp   = self::timestamp(self::text($entry->published) !== '' ? $entry->published : $entry->updated);
            $item->description = $description;
            $item->author      = $entry->author ? self::text($entry->author->name) : '';
            $atomCategories = array();
            foreach ($entry->category as $category) {
                $attributes = $category->attributes();
                $atomCategories[] = trim((string) $attributes['label']) !== '' ? (string) $attributes['label'] : (string) $attributes['term'];
            }
            $item->categories  = self::categories($atomCategories);

            $images = self::mediaImages($node, $base);
            foreach ($entry->link as $link) {
                $attributes = $link->attributes();
                if ((string) $attributes['rel'] === 'enclosure' && stripos((string) $attributes['type'], 'image/') === 0) {
                    $images[] = SimpleRssFeedReaderText::safeUrl((string) $attributes['href'], $base);
                }
            }
            $images = array_merge($images, self::htmlImages($description, $base));
            $item->images = self::uniqueUrls($images);
            self::extensionFallbacks($item, $node, $doc, $base);

            $feed->items[] = $item;
        }
        return $feed;
    }

    /**
     * JSON Feed 1.0 / 1.1 (https://jsonfeed.org). Returns null when the document isn't JSON at all
     * (so it is parsed as XML), false when it is JSON but not a JSON Feed.
     */
    protected static function parseJson($body, $subscribeUrl)
    {
        $body = (string) $body;
        if (substr($body, 0, 3) === "\xEF\xBB\xBF") {
            $body = substr($body, 3);
        }
        $body = ltrim($body);
        if ($body === '' || $body[0] !== '{') {
            return null;
        }
        $data = function_exists('json_decode') ? json_decode($body, true) : null;
        if (!is_array($data) || !isset($data['version']) || !is_string($data['version'])
            || strpos($data['version'], 'jsonfeed.org/version/') === false) {
            return false;
        }

        $feed = self::newFeed(self::jsonText($data, 'title'), self::jsonText($data, 'home_page_url'), $subscribeUrl, '');
        $base = $feed->link !== '' ? $feed->link : $subscribeUrl;
        $feedAuthor = self::jsonAuthor($data);

        $items = isset($data['items']) && is_array($data['items']) ? $data['items'] : array();
        foreach ($items as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $html = self::jsonText($entry, 'content_html');
            $description = $html;
            if ($description === '') {
                $description = self::plainToHtml(self::jsonText($entry, 'content_text'));
            }
            if ($description === '') {
                $description = self::plainToHtml(self::jsonText($entry, 'summary'));
            }
            $link = self::jsonText($entry, 'url');
            $date = self::jsonText($entry, 'date_published');
            $author = self::jsonAuthor($entry);
            $tags = isset($entry['tags']) && is_array($entry['tags']) ? array_filter($entry['tags'], 'is_string') : array();

            $item = new stdClass();
            $item->title       = self::jsonText($entry, 'title');
            $item->link        = SimpleRssFeedReaderText::safeUrl($link !== '' ? $link : self::jsonText($entry, 'external_url'), $base);
            $item->timestamp   = self::timestamp($date !== '' ? $date : self::jsonText($entry, 'date_modified'));
            $item->description = $description;
            $item->author      = $author !== '' ? $author : $feedAuthor;
            $item->categories  = self::categories($tags);

            $images = array();
            foreach (array('image', 'banner_image') as $key) {
                $images[] = SimpleRssFeedReaderText::safeUrl(self::jsonText($entry, $key), $base);
            }
            if (isset($entry['attachments']) && is_array($entry['attachments'])) {
                foreach ($entry['attachments'] as $attachment) {
                    if (is_array($attachment) && stripos(self::jsonText($attachment, 'mime_type'), 'image/') === 0) {
                        $images[] = SimpleRssFeedReaderText::safeUrl(self::jsonText($attachment, 'url'), $base);
                    }
                }
            }
            $images = array_merge($images, self::htmlImages($html, $base));
            $item->images = self::uniqueUrls($images);

            $feed->items[] = $item;
        }
        return $feed;
    }

    protected static function jsonText($data, $key)
    {
        if (!isset($data[$key]) || !(is_string($data[$key]) || is_int($data[$key]) || is_float($data[$key]))) {
            return '';
        }
        return trim((string) $data[$key]);
    }

    /**
     * The first author name: "authors" (1.1), else "author" (1.0).
     */
    protected static function jsonAuthor($data)
    {
        if (isset($data['authors']) && is_array($data['authors'])) {
            foreach ($data['authors'] as $author) {
                if (is_array($author) && self::jsonText($author, 'name') !== '') {
                    return self::jsonText($author, 'name');
                }
            }
        }
        return isset($data['author']) && is_array($data['author']) ? self::jsonText($data['author'], 'name') : '';
    }

    /**
     * Fills what the core feed format left empty from Media RSS (title, description: e.g. YouTube) and
     * iTunes podcast tags (author, summary/subtitle, episode artwork, then show artwork). Never overrides.
     */
    protected static function extensionFallbacks($item, $entry, $channel, $base)
    {
        $media = $entry->children(self::NS_MEDIA);
        $itunes = $entry->children(self::NS_ITUNES);
        $show = $channel ? $channel->children(self::NS_ITUNES) : null;

        if ($item->title === '') {
            $item->title = self::firstText(array($media->title, $media->group ? $media->group->title : null));
        }
        if ($item->description === '') {
            foreach (array($media->description, $media->group ? $media->group->description : null) as $node) {
                if ($node && self::text($node) !== '') {
                    $attributes = $node->attributes();
                    $item->description = strtolower((string) $attributes['type']) === 'html' ? self::text($node) : self::plainToHtml(self::text($node));
                    break;
                }
            }
        }
        if ($item->description === '') {
            $summary = self::firstText(array($itunes->summary, $itunes->subtitle));
            // Meant to be plain text, but some podcast hosts put HTML in it.
            $item->description = preg_match('#<[a-z/][^>]*>#i', $summary) ? $summary : self::plainToHtml($summary);
        }
        if ($item->author === '') {
            $item->author = self::firstText(array($itunes->author, $show ? $show->author : null));
        }
        if (!count($item->images)) {
            foreach (array($itunes->image, $show ? $show->image : null) as $node) {
                if ($node) {
                    $attributes = $node->attributes();
                    $url = SimpleRssFeedReaderText::safeUrl(trim((string) $attributes['href']), $base);
                    if ($url !== '') {
                        $item->images = array($url);
                        break;
                    }
                }
            }
        }
    }

    protected static function firstText($nodes)
    {
        foreach ($nodes as $node) {
            if ($node && self::text($node) !== '') {
                return self::text($node);
            }
        }
        return '';
    }

    protected static function plainToHtml($text)
    {
        return nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'));
    }

    /**
     * The best link of an Atom feed or entry: rel="alternate", then a link without rel, then the first link.
     */
    protected static function atomLink($node)
    {
        $first = '';
        $noRel = '';
        foreach ($node->link as $link) {
            $attributes = $link->attributes();
            $rel = (string) $attributes['rel'];
            $href = trim((string) $attributes['href']);
            if ($href === '') {
                continue;
            }
            if ($rel === 'alternate') {
                return $href;
            }
            if ($rel === '' && $noRel === '') {
                $noRel = $href;
            }
            if ($first === '' && $rel !== 'self' && $rel !== 'enclosure') {
                $first = $href;
            }
        }
        return $noRel !== '' ? $noRel : $first;
    }

    /**
     * Images from Media RSS (media:content, media:thumbnail, also inside media:group), largest first.
     */
    protected static function mediaImages($entry, $base)
    {
        $found = array();
        $media = $entry->children(self::NS_MEDIA);
        $nodes = array();
        foreach (array($media, $media->group) as $container) {
            if (!$container) {
                continue;
            }
            foreach ($container->content as $node) {
                $nodes[] = $node;
            }
            foreach ($container->thumbnail as $node) {
                $nodes[] = $node;
            }
        }
        $order = 0;
        foreach ($nodes as $node) {
            $attributes = $node->attributes();
            $url = (string) $attributes['url'];
            $medium = strtolower((string) $attributes['medium']);
            $type = strtolower((string) $attributes['type']);
            if ($url === '') {
                continue;
            }
            if ($node->getName() === 'content' && $medium !== 'image' && strpos($type, 'image/') !== 0 && !preg_match('#\.(jpe?g|png|gif|webp|avif|heic|heif)(\?|$)#i', $url)) {
                continue;
            }
            $url = SimpleRssFeedReaderText::safeUrl($url, $base);
            if ($url === '') {
                continue;
            }
            $found[] = array('url' => $url, 'width' => (int) $attributes['width'], 'order' => $order++);
        }
        usort($found, array('SimpleRssFeedReaderParser', 'compareMedia'));
        $urls = array();
        foreach ($found as $image) {
            $urls[] = $image['url'];
        }
        return $urls;
    }

    public static function compareMedia($a, $b)
    {
        if ($a['width'] === $b['width']) {
            return $a['order'] - $b['order'];
        }
        return $b['width'] - $a['width'];
    }

    /**
     * Images referenced by <img> tags in HTML content, skipping tracking pixels and data: URIs.
     */
    protected static function htmlImages($html, $base)
    {
        $urls = array();
        if (stripos($html, '<img') === false || !preg_match_all('#<img\s[^>]*>#is', $html, $matches)) {
            return $urls;
        }
        foreach ($matches[0] as $tag) {
            $attributes = array();
            if (preg_match_all('#([a-z][a-z0-9_:-]*)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))#i', $tag, $pairs, PREG_SET_ORDER)) {
                foreach ($pairs as $pair) {
                    $value = isset($pair[5]) && $pair[5] !== '' ? $pair[5] : (isset($pair[4]) && $pair[4] !== '' ? $pair[4] : $pair[3]);
                    $attributes[strtolower($pair[1])] = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
                }
            }
            if ((isset($attributes['width']) && (int) $attributes['width'] === 1) || (isset($attributes['height']) && (int) $attributes['height'] === 1)) {
                continue;
            }
            $candidates = array();
            foreach (array('data-src', 'data-lazy-src', 'data-original', 'src') as $name) {
                if (!empty($attributes[$name])) {
                    $candidates[] = $attributes[$name];
                }
            }
            if (!empty($attributes['srcset'])) {
                $first = explode(',', $attributes['srcset']);
                $first = preg_split('/\s+/', trim($first[0]));
                $candidates[] = $first[0];
            }
            foreach ($candidates as $candidate) {
                $url = SimpleRssFeedReaderText::safeUrl($candidate, $base);
                if ($url !== '' && !self::isTrackingPixel($url)) {
                    $urls[] = $url;
                    break;
                }
            }
        }
        return $urls;
    }

    protected static function isTrackingPixel($url)
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);
        return $host === 'feeds.feedburner.com' || strpos($path, '/~r/') !== false || strpos($path, '/~ff/') !== false;
    }

    protected static function uniqueUrls($urls)
    {
        $out = array();
        foreach (self::youtubeMaxResolution($urls) as $url) {
            if ($url !== '' && !in_array($url, $out)) {
                $out[] = $url;
            }
        }
        return $out;
    }

    /**
     * YouTube thumbnails (hqdefault, mqdefault, sddefault, default) get the video's maxresdefault.jpg in front of
     * them: the largest image, which YouTube has for most (HD) videos; the original stays as the fallback.
     */
    protected static function youtubeMaxResolution($urls)
    {
        $out = array();
        foreach ($urls as $url) {
            if (preg_match('#^(https?://i\d*\.ytimg\.com/vi/[A-Za-z0-9_-]+/)(?:hq|mq|sd)?default\.jpg(?:\?.*)?$#', $url, $m)) {
                $out[] = $m[1].'maxresdefault.jpg';
            }
            $out[] = $url;
        }
        return $out;
    }

    /**
     * An RSS <guid> usable as a link: only when it's a permalink and an http(s) URL.
     */
    protected static function permalinkGuid($entry)
    {
        if (!$entry->guid) {
            return '';
        }
        $attributes = $entry->guid->attributes();
        $guid = self::text($entry->guid);
        if (strtolower(trim((string) $attributes['isPermaLink'])) === 'false' || !preg_match('#^https?://#i', $guid)) {
            return '';
        }
        return $guid;
    }

    /**
     * Atom text constructs: type="xhtml" keeps the markup inside the wrapping <div>; text and html as given.
     */
    protected static function atomContent($node)
    {
        if (!$node) {
            return '';
        }
        $attributes = $node->attributes();
        if (strtolower((string) $attributes['type']) === 'xhtml') {
            $divs = $node->children('http://www.w3.org/1999/xhtml');
            $xml = count($divs) ? $divs[0]->asXML() : $node->asXML();
            $xml = preg_replace('#^<[^>]+>|</[^>]+>$#', '', trim((string) $xml));
            return trim((string) $xml);
        }
        return self::text($node);
    }

    /**
     * Category names: plain text, duplicates (case-insensitive) removed, feed order kept.
     */
    protected static function categories($names)
    {
        $out = array();
        $seen = array();
        foreach ($names as $name) {
            $name = SimpleRssFeedReaderText::plainText($name);
            $key = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
            if ($name !== '' && !isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $name;
            }
        }
        return $out;
    }

    protected static function texts($nodes)
    {
        $out = array();
        foreach ($nodes as $node) {
            $out[] = (string) $node;
        }
        return $out;
    }

    protected static function text($node)
    {
        return trim((string) $node);
    }

    protected static function timestamp($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return 0;
        }
        $time = strtotime($value);
        return ($time === false || $time < 0) ? 0 : $time;
    }
}
