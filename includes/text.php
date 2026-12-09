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
 * Text helpers: date format translation, word limiting, HTML sanitising, URL validation and escaping.
 * Pure PHP (no Joomla API), so it behaves the same on every Joomla version.
 */
class SimpleRssFeedReaderText
{
    /** strftime() conversion specifiers mapped to date() format characters */
    protected static $strftimeMap = array(
        'a' => 'D', 'A' => 'l', 'd' => 'd', 'e' => 'j', 'j' => 'z', 'u' => 'N', 'w' => 'w',
        'U' => 'W', 'V' => 'W', 'W' => 'W',
        'b' => 'M', 'h' => 'M', 'B' => 'F', 'm' => 'm', 'y' => 'y', 'Y' => 'Y', 'G' => 'o', 'C' => 'y', 'g' => 'y',
        'H' => 'H', 'k' => 'G', 'I' => 'h', 'l' => 'g', 'M' => 'i', 'p' => 'A', 'P' => 'a',
        'r' => 'h:i:s A', 'R' => 'H:i', 'S' => 's', 'T' => 'H:i:s', 'X' => 'H:i:s', 'z' => 'O', 'Z' => 'T',
        'c' => 'D M j H:i:s Y', 'D' => 'm/d/y', 'F' => 'Y-m-d', 'x' => 'm/d/y', 's' => 'U',
        'n' => "\n", 't' => "\t", '%' => '%',
    );

    /** Tags kept by sanitizeHtml() */
    protected static $allowedTags = array('p', 'br', 'a', 'b', 'strong', 'i', 'em', 'u', 'ul', 'ol', 'li', 'blockquote', 'span');

    /** Tags removed together with their content */
    protected static $droppedTags = array(
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'noscript', 'template',
        'svg', 'math', 'form', 'input', 'button', 'select', 'textarea', 'head', 'title', 'meta', 'link', 'base',
        'audio', 'video', 'canvas', 'img', 'picture', 'source', 'map',
    );

    /**
     * Convert a strftime()-style format (as stored by v4 and older) to a date() format.
     * Formats without a '%' are returned unchanged.
     */
    public static function translateDateFormat($format)
    {
        $format = (string) $format;
        if (strpos($format, '%') === false) {
            return $format;
        }
        $out = '';
        $length = strlen($format);
        for ($i = 0; $i < $length; $i++) {
            $char = $format[$i];
            if ($char === '%' && $i + 1 < $length) {
                $code = $format[++$i];
                if (isset(self::$strftimeMap[$code])) {
                    $out .= self::$strftimeMap[$code];
                }
                continue;
            }
            if ($char === '\\') {
                $out .= '\\\\';
            } elseif (ctype_alpha($char)) {
                $out .= '\\'.$char;
            } else {
                $out .= $char;
            }
        }
        return $out;
    }

    /**
     * Limit plain text to a number of words (multibyte-safe).
     */
    public static function limitWords($text, $limit, $end = '[&#8230;]')
    {
        $text = trim((string) $text);
        $limit = (int) $limit;
        if ($text === '' || $limit <= 0) {
            return $text;
        }
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (!$words || count($words) <= $limit) {
            return $text;
        }
        return implode(' ', array_slice($words, 0, $limit)).$end;
    }

    /**
     * HTML to plain text. Strips tags twice around entity decoding, so encoded markup
     * (&lt;script&gt;) can never turn back into tags later.
     */
    public static function plainText($html)
    {
        $text = strip_tags((string) $html);
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = strip_tags($text);
        $text = str_replace("\xC2\xA0", ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text);
        return trim((string) $text);
    }

    /**
     * A title as literal text: entities decoded (also double-encoded ones), whitespace collapsed. Tags are kept as text.
     */
    public static function titleText($title)
    {
        $text = html_entity_decode(html_entity_decode((string) $title, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
        $text = str_replace("\xC2\xA0", ' ', $text);
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Allowlist HTML sanitiser. Keeps simple formatting and safe links, drops everything else.
     */
    public static function sanitizeHtml($html)
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }
        if (!class_exists('DOMDocument')) {
            return self::e(self::plainText($html));
        }

        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $doc->loadHTML('<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div id="srfr-root">'.$html.'</div></body></html>', defined('LIBXML_NONET') ? LIBXML_NONET : 0);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            return self::e(self::plainText($html));
        }
        $root = $doc->getElementById('srfr-root');
        if (!$root) {
            $xpath = new DOMXPath($doc);
            $nodes = $xpath->query('//div[@id="srfr-root"]');
            $root = $nodes->length ? $nodes->item(0) : null;
        }
        if (!$root) {
            return self::e(self::plainText($html));
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= self::renderNode($child);
        }
        return trim($out);
    }

    protected static function renderNode($node)
    {
        if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
            // strip_tags: escaped markup in the text (&lt;script&gt;) must not become tags if an old override decodes entities
            return htmlspecialchars(strip_tags($node->nodeValue), ENT_NOQUOTES, 'UTF-8');
        }
        if ($node->nodeType !== XML_ELEMENT_NODE) {
            return '';
        }

        $tag = strtolower($node->nodeName);
        if (in_array($tag, self::$droppedTags)) {
            return '';
        }

        $inner = '';
        foreach ($node->childNodes as $child) {
            $inner .= self::renderNode($child);
        }

        if (!in_array($tag, self::$allowedTags)) {
            return $inner;
        }
        if ($tag === 'br') {
            return '<br />';
        }

        $attributes = '';
        if ($tag === 'a') {
            $href = self::safeUrl($node->getAttribute('href'));
            if ($href === '') {
                return $inner;
            }
            $attributes .= ' href="'.self::e($href).'"';
            $title = trim(str_replace(array('"', "'", '<', '>', '`'), '', $node->getAttribute('title')));
            if ($title !== '') {
                $attributes .= ' title="'.self::e($title).'"';
            }
            $attributes .= ' target="_blank" rel="noopener noreferrer"';
        }

        return '<'.$tag.$attributes.'>'.$inner.'</'.$tag.'>';
    }

    /**
     * Return an absolute http(s) URL, or '' if the URL is unsafe or cannot be resolved.
     * Relative URLs are resolved against $base.
     */
    public static function safeUrl($url, $base = '')
    {
        $url = trim((string) $url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return '';
        }
        // Encode characters that could close an HTML attribute, even if an old override decodes entities once
        $url = str_replace(array(' ', '"', "'", '<', '>', '`'), array('%20', '%22', '%27', '%3C', '%3E', '%60'), $url);

        if (substr($url, 0, 2) === '//') {
            $url = 'https:'.$url;
        } elseif (!preg_match('#^[a-z][a-z0-9+.\-]*:#i', $url)) {
            // relative URL
            $base = self::safeUrl($base);
            if ($base === '' || $url[0] === '#') {
                return '';
            }
            $parts = parse_url($base);
            $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
            if ($url[0] === '/') {
                $url = $origin.$url;
            } else {
                $path = isset($parts['path']) ? $parts['path'] : '/';
                $dir = substr($path, 0, strrpos($path, '/') + 1);
                $url = $origin.($dir === '' ? '/' : $dir).$url;
            }
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return '';
        }
        if (!parse_url($url, PHP_URL_HOST)) {
            return '';
        }
        return $url;
    }

    /**
     * Escape for HTML, keeping existing entities (for admin-entered text such as "More &raquo;").
     */
    public static function eKeep($string)
    {
        return htmlspecialchars((string) $string, ENT_QUOTES, 'UTF-8', false);
    }

    /**
     * Escape for HTML text and attribute output.
     */
    public static function e($string)
    {
        return htmlspecialchars((string) $string, ENT_QUOTES, 'UTF-8');
    }
}
