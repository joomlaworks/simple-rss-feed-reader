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

require_once dirname(__FILE__).'/text.php';

/**
 * Small HTTP client: parallel fetching with cURL (multi), PHP streams as fallback.
 * Never changes PHP's default stream context.
 */
class SimpleRssFeedReaderHttp
{
    /** Total time limit per request, in seconds */
    public $timeout = 10;

    /** Connection time limit, in seconds (capped by $timeout) */
    public $connectTimeout = 5;

    /** Maximum response size in bytes */
    public $maxBytes = 10485760;

    /** User agent sent with every request */
    public $userAgent = 'Mozilla/5.0 (compatible; SimpleRSSFeedReader/5.0; +https://www.joomlaworks.net)';

    /** Use PHP streams even if cURL is available (mostly for tests) */
    public $forceStreams = false;

    /**
     * Refuse private, loopback, link-local and reserved addresses, also after redirects (for URLs taken from
     * feed content, e.g. images). Redirects are then followed one hop at a time and each IP is pinned.
     */
    public $blockPrivate = false;

    /** Maximum redirects followed */
    public $maxRedirects = 5;

    /** host:port => IP pins for the current fetch (cURL) */
    protected $pins = array();

    /** cURL error codes caused by TLS certificate verification */
    protected static $sslErrors = array(51, 58, 60, 77, 83);

    /**
     * Fetch several URLs at once.
     *
     * @param   array  $urls  URLs, keys are preserved in the result
     *
     * @return  array  key => array('ok' => bool, 'status' => int, 'body' => string, 'error' => string)
     */
    public function fetchMany(array $urls)
    {
        $results = array();
        $pending = array();
        foreach ($urls as $key => $url) {
            $url = trim((string) $url);
            if (!preg_match('#^https?://#i', $url)) {
                $results[$key] = $this->result(false, 0, '', 'Unsupported URL');
                continue;
            }
            $pending[$key] = $url;
        }

        if ($pending) {
            $fetched = $this->blockPrivate ? $this->fetchCheckedHops($pending) : $this->fetchRaw($pending);
            foreach ($fetched as $key => $result) {
                $results[$key] = $result;
            }
        }

        // keep the caller's order
        $ordered = array();
        foreach ($urls as $key => $url) {
            $ordered[$key] = $results[$key];
        }
        return $ordered;
    }

    protected function fetchRaw(array $urls)
    {
        return ($this->forceStreams || !function_exists('curl_multi_init')) ? $this->fetchWithStreams($urls) : $this->fetchWithCurl($urls);
    }

    /**
     * Fetch with every hop's address checked: redirects are followed here, not by cURL/streams.
     */
    protected function fetchCheckedHops(array $urls)
    {
        $results = array();
        $current = $urls;
        for ($hop = 0; $current && $hop <= $this->maxRedirects; $hop++) {
            $this->pins = array();
            $allowed = array();
            foreach ($current as $key => $url) {
                $ip = $this->allowedAddress($url);
                if ($ip === false) {
                    $results[$key] = $this->result(false, 0, '', 'Blocked address: '.parse_url($url, PHP_URL_HOST));
                    continue;
                }
                $port = parse_url($url, PHP_URL_PORT);
                $port = $port ? $port : (stripos($url, 'https://') === 0 ? 443 : 80);
                $this->pins[strtolower(parse_url($url, PHP_URL_HOST)).':'.$port] = $ip;
                $allowed[$key] = $url;
            }
            $next = array();
            foreach ($allowed ? $this->fetchRaw($allowed) : array() as $key => $result) {
                if (in_array($result['status'], array(301, 302, 303, 307, 308)) && !empty($result['location'])) {
                    $location = SimpleRssFeedReaderText::safeUrl($result['location'], $allowed[$key]);
                    if ($location !== '') {
                        $next[$key] = $location;
                        continue;
                    }
                }
                $results[$key] = $result;
            }
            $current = $next;
        }
        foreach ($current as $key => $url) {
            $results[$key] = $this->result(false, 0, '', 'Too many redirects');
        }
        $this->pins = array();
        return $results;
    }

    /**
     * The public IP a URL's host resolves to, or false if it's private/reserved or doesn't resolve.
     */
    protected function allowedAddress($url)
    {
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        if ($host === '') {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::isPublicIp($host) ? $host : false;
        }
        $ips = @gethostbynamel($host);
        if (!$ips) {
            return false;
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return false;
            }
        }
        return $ips[0];
    }

    /**
     * Is this a public (globally routable) IP address?
     */
    public static function isPublicIp($ip)
    {
        $ip = trim((string) $ip, '[]');
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        // IPv4-mapped IPv6 (::ffff:a.b.c.d): judge the IPv4 address
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $match)) {
            $ip = $match[1];
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);
            $ranges = array(
                array('0.0.0.0', 8), array('10.0.0.0', 8), array('100.64.0.0', 10), array('127.0.0.0', 8),
                array('169.254.0.0', 16), array('172.16.0.0', 12), array('192.0.0.0', 24), array('192.168.0.0', 16),
                array('198.18.0.0', 15), array('224.0.0.0', 3),
            );
            foreach ($ranges as $range) {
                $mask = -1 << (32 - $range[1]);
                if (($long & $mask) === (ip2long($range[0]) & $mask)) {
                    return false;
                }
            }
            return true;
        }
        // IPv6: loopback, unspecified, unique local (fc00::/7), link-local (fe80::/10), multicast (ff00::/8)
        $packed = inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        $first = ord($packed[0]);
        if ($packed === str_repeat("\0", 15)."\1" || $packed === str_repeat("\0", 16)) {
            return false;
        }
        return !(($first & 0xFE) === 0xFC || ($first === 0xFE && (ord($packed[1]) & 0xC0) === 0x80) || $first === 0xFF);
    }

    protected function result($ok, $status, $body, $error)
    {
        return array('ok' => (bool) $ok, 'status' => (int) $status, 'body' => (string) $body, 'error' => (string) $error);
    }

    protected function fetchWithCurl(array $urls)
    {
        $multi = curl_multi_init();
        $handles = array();
        $buffers = array();
        foreach ($urls as $key => $url) {
            $buffers[$key] = '';
            $handles[$key] = $this->curlHandle($url, true, $buffers, $key);
            curl_multi_add_handle($multi, $handles[$key]);
        }

        $running = 0;
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running && curl_multi_select($multi, 1.0) === -1) {
                usleep(100000);
            }
        } while ($running && $status === CURLM_OK);

        // Map each handle to its result code
        $codes = array();
        while ($info = curl_multi_info_read($multi)) {
            foreach ($handles as $key => $handle) {
                if ($info['handle'] === $handle) {
                    $codes[$key] = $info['result'];
                }
            }
        }

        $results = array();
        $retry = array();
        foreach ($handles as $key => $handle) {
            $errno = isset($codes[$key]) ? (int) $codes[$key] : curl_errno($handle);
            $results[$key] = $this->curlResult($handle, $errno, $buffers[$key]);
            if (in_array($errno, self::$sslErrors)) {
                $retry[$key] = $urls[$key];
            }
            curl_multi_remove_handle($multi, $handle);
            $this->closeHandle($handle);
        }
        curl_multi_close($multi);

        // Old servers with outdated CA bundles: retry certificate failures once, without verification, for this request only
        foreach ($retry as $key => $url) {
            $buffers[$key] = '';
            $handle = $this->curlHandle($url, false, $buffers, $key);
            curl_exec($handle);
            $results[$key] = $this->curlResult($handle, curl_errno($handle), $buffers[$key]);
            $this->closeHandle($handle);
        }

        return $results;
    }

    protected function curlHandle($url, $verify, &$buffers, $key)
    {
        $max = $this->maxBytes;
        $handle = curl_init($url);
        curl_setopt($handle, CURLOPT_HEADER, false);
        curl_setopt($handle, CURLOPT_USERAGENT, $this->userAgent);
        curl_setopt($handle, CURLOPT_HTTPHEADER, array('Accept: application/rss+xml, application/atom+xml, application/feed+json, application/xml;q=0.9, text/xml;q=0.9, image/*;q=0.8, */*;q=0.5'));
        curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, max(1, min((int) $this->connectTimeout, (int) $this->timeout)));
        curl_setopt($handle, CURLOPT_TIMEOUT, max(1, (int) $this->timeout));
        curl_setopt($handle, CURLOPT_ENCODING, '');
        curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, $verify);
        curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, $verify ? 2 : 0);
        if (defined('CURLOPT_PROTOCOLS')) {
            curl_setopt($handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            curl_setopt($handle, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        if ($this->blockPrivate) {
            // redirects are followed (and checked) by fetchCheckedHops(); connect only to the checked IP
            curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false);
            if ($this->pins && defined('CURLOPT_RESOLVE')) {
                $resolve = array();
                foreach ($this->pins as $hostPort => $ip) {
                    $resolve[] = $hostPort.':'.(strpos($ip, ':') !== false ? '['.$ip.']' : $ip);
                }
                curl_setopt($handle, CURLOPT_RESOLVE, $resolve);
            }
        } else {
            // Following redirects can be refused on old setups with open_basedir; the request then simply fails on a redirect
            @curl_setopt($handle, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($handle, CURLOPT_MAXREDIRS, (int) $this->maxRedirects);
        }
        curl_setopt($handle, CURLOPT_WRITEFUNCTION, function ($ch, $data) use (&$buffers, $key, $max) {
            if (strlen($buffers[$key]) + strlen($data) > $max) {
                return 0; // abort: response too large
            }
            $buffers[$key] .= $data;
            return strlen($data);
        });
        return $handle;
    }

    protected function curlResult($handle, $errno, $body)
    {
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        if ($errno) {
            $error = $errno === 23 ? 'Response larger than '.$this->maxBytes.' bytes' : curl_error($handle);
            return $this->result(false, $status, $errno === 23 ? '' : $body, $error !== '' ? $error : 'cURL error '.$errno);
        }
        $ok = $status >= 200 && $status < 300 && $body !== '';
        $result = $this->result($ok, $status, $ok ? $body : '', $ok ? '' : 'HTTP status '.$status);
        if ($status >= 300 && $status < 400) {
            $result['location'] = (string) curl_getinfo($handle, CURLINFO_REDIRECT_URL);
        }
        return $result;
    }

    protected function closeHandle($handle)
    {
        // curl_close() is a no-op since PHP 8.0 and deprecated in 8.5
        if (PHP_VERSION_ID < 80000) {
            curl_close($handle);
        }
    }

    protected function fetchWithStreams(array $urls)
    {
        $results = array();
        foreach ($urls as $key => $url) {
            $results[$key] = $this->streamFetch($url, true);
            if (!$results[$key]['ok'] && $results[$key]['status'] === 0 && stripos($url, 'https://') === 0 && stripos($results[$key]['error'], 'certificate') !== false) {
                $results[$key] = $this->streamFetch($url, false);
            }
        }
        return $results;
    }

    protected function streamFetch($url, $verify)
    {
        $context = stream_context_create(array(
            'http' => array(
                'method'          => 'GET',
                'user_agent'      => $this->userAgent,
                'header'          => "Accept: application/rss+xml, application/atom+xml, application/feed+json, application/xml;q=0.9, text/xml;q=0.9, */*;q=0.5\r\n",
                'timeout'         => max(1, (int) $this->timeout),
                'follow_location' => $this->blockPrivate ? 0 : 1,
                'max_redirects'   => $this->blockPrivate ? 1 : (int) $this->maxRedirects,
                'ignore_errors'   => true,
            ),
            'ssl' => array(
                'verify_peer'      => $verify,
                'verify_peer_name' => $verify,
            ),
        ));

        $error = '';
        // collect every warning: the certificate failure is reported before the final "failed to open stream"
        set_error_handler(function ($no, $message) use (&$error) {
            $error .= ($error === '' ? '' : ' ').$message;
            return true;
        });
        $start = microtime(true);
        $body = file_get_contents($url, false, $context, 0, $this->maxBytes + 1);
        restore_error_handler();

        if (function_exists('http_get_last_response_headers')) {
            $headers = http_get_last_response_headers();
        } else {
            // read through get_defined_vars(): naming the variable directly is deprecated (compile time) in PHP 8.5
            $vars = get_defined_vars();
            $headers = isset($vars['http_response_header']) ? $vars['http_response_header'] : array();
        }
        $status = 0;
        $location = '';
        foreach ((array) $headers as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $match)) {
                $status = (int) $match[1]; // the last status line wins (after redirects)
                $location = '';
            } elseif (stripos($header, 'Location:') === 0) {
                $location = trim(substr($header, 9));
            }
        }
        if ($this->blockPrivate && $status >= 300 && $status < 400) {
            $result = $this->result(false, $status, '', 'Redirect');
            $result['location'] = $location;
            return $result;
        }

        if ($body === false) {
            return $this->result(false, $status, '', $error !== '' ? $error : 'Request failed');
        }
        if (strlen($body) > $this->maxBytes) {
            return $this->result(false, $status, '', 'Response larger than '.$this->maxBytes.' bytes');
        }
        if (microtime(true) - $start > $this->timeout + 1) {
            return $this->result(false, $status, '', 'Timed out');
        }
        $ok = $status >= 200 && $status < 300 && $body !== '';
        return $this->result($ok, $status, $body, $ok ? '' : ($error !== '' ? $error : 'HTTP status '.$status));
    }
}
