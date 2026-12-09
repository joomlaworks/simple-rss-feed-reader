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
            $fetched = ($this->forceStreams || !function_exists('curl_multi_init')) ? $this->fetchWithStreams($pending) : $this->fetchWithCurl($pending);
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
        curl_setopt($handle, CURLOPT_HTTPHEADER, array('Accept: application/rss+xml, application/atom+xml, application/xml;q=0.9, text/xml;q=0.9, image/*;q=0.8, */*;q=0.5'));
        curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, max(1, min((int) $this->connectTimeout, (int) $this->timeout)));
        curl_setopt($handle, CURLOPT_TIMEOUT, max(1, (int) $this->timeout));
        curl_setopt($handle, CURLOPT_ENCODING, '');
        curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, $verify);
        curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, $verify ? 2 : 0);
        if (defined('CURLOPT_PROTOCOLS')) {
            curl_setopt($handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            curl_setopt($handle, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        // Following redirects can be refused on old setups with open_basedir; the request then simply fails on a redirect
        @curl_setopt($handle, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($handle, CURLOPT_MAXREDIRS, 5);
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
        return $this->result($ok, $status, $body, $ok ? '' : 'HTTP status '.$status);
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
                'header'          => "Accept: application/rss+xml, application/atom+xml, application/xml;q=0.9, text/xml;q=0.9, */*;q=0.5\r\n",
                'timeout'         => max(1, (int) $this->timeout),
                'follow_location' => 1,
                'max_redirects'   => 5,
                'ignore_errors'   => true,
            ),
            'ssl' => array(
                'verify_peer'      => $verify,
                'verify_peer_name' => $verify,
            ),
        ));

        $error = '';
        set_error_handler(function ($no, $message) use (&$error) {
            $error = $message;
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
        foreach ((array) $headers as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $match)) {
                $status = (int) $match[1]; // the last status line wins (after redirects)
            }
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
