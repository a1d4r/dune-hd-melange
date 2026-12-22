<?php
// The HTTP client of the plugin (mel_http_*): GET, GETs at once, POST, JSON to the API of AIOStreams (mel_user_req), the
// headers and the first bytes of a stream URL. Tests define their own mel_http_* first. Required by main.php only: the
// settings page has its own mel_http_get (cgi/lib/rows.php). PHP 5.3.6, curl, firmware API only.

// --- The HTTP client.

// The reply of a GET done on handle $ch (mel_http_opts, its body in $sink), $fail: its curl error as
// "curl <errno>: <text>" ('' none) -> array(HTTP code, body, err, connected) as mel_http_get.
/**
 * @param resource $ch
 * @param string $fail
 * @param MelHttpSink $sink
 * @return array{int, string, string, bool}
 */
function mel_http_reply($ch, $fail, $sink)
{
    // 0 until the TCP connection is made (PHP 5.3 has no CURLINFO_PRIMARY_IP).
    return mel_http_reply_of(intval(curl_getinfo($ch, CURLINFO_HTTP_CODE)), curl_getinfo($ch, CURLINFO_CONNECT_TIME) > 0,
        $fail, $sink);
}

// The path of the requests of a step for its line of the log: "par <n>" (mel_http_get_many, $par at most at once),
// "seq" (one by one: no curl_multi, or it failed), both, '' none.
/**
 * @param int $par
 * @param int $seq
 * @return string
 */
function mel_http_mark($par, $seq)
{
    return implode(', ', array_merge($par ? array("par $par") : array(), $seq ? array('seq') : array()));
}

// Tests define their own mel_http_get().
if (!function_exists('mel_http_get'))
{
    // -> array(HTTP code, body); $err is set on a transport error, to
    // MEL_HTTP_TOO_BIG (body '') when the decoded body passes $max bytes.
    // $connected: a connection was made (a timeout before it is no slow reply).
    // $connect, $total: s, as mel_http_opts. While its host or the DNS is taken for down none sent to a host name, $err
    // MEL_NET_DNS_ERR (mel_net_dns_skip); a timeout of the resolver noted (mel_net_dns_note).
    function mel_http_get($url, &$err, $connect = 10, $total = 30, $max = 0, &$connected = null)
    {
        $connected = false;
        $err = mel_net_dns_skip($url);
        if ($err !== '')
            return array(0, '');
        $sink = new MelHttpSink($max);
        $ch = curl_init($url);
        $set = curl_setopt_array($ch, mel_http_opts($connect, $total, $sink));
        // PHP 5.3 stops at a refused option: no WRITEFUNCTION, the body would go to stdout.
        if (!$set)
        {
            curl_close($ch);
            $err = 'curl options refused';
            return array(0, '');
        }
        $t = microtime(true);
        $ok = curl_exec($ch);
        list($code, $body, $err, $connected) = mel_http_reply($ch, $ok === false ? 'curl ' . curl_errno($ch) . ': ' .
            curl_error($ch) : '', $sink);
        curl_close($ch);
        mel_net_dns_note($err, microtime(true) - $t, $url);
        return array($code, $body);
    }
}

// Tests define their own mel_http_get_many().
if (!function_exists('mel_http_get_many'))
{
    // The GETs $reqs (key => array(url, connect, total, max) as of mel_http_get) at once (mel_net_multi of net.php) ->
    // key => array(HTTP code, body, err, connected, s it took) as mel_http_get, in the order of $reqs; null: no
    // curl_multi (old firmware), or it failed now (add, exec; from then on none in this php_server, one line of the
    // log): the caller asks one by one (mel_http_get). The callers keep to MEL_HTTP_PAR.
    /**
     * @param array<array-key, array{string, float|int, float|int, int}> $reqs
     * @return array<array-key, array{int, string, string, bool, float}>|null
     */
    function mel_http_get_many($reqs)
    {
        // Not cut: a sign for the caller to keep to it.
        if (count($reqs) > MEL_HTTP_PAR && !MelHttp::$multi_off && function_exists('curl_multi_init'))
            mel_log(sprintf('http: %d requests at once, over MEL_HTTP_PAR (%d)', count($reqs), MEL_HTTP_PAR));
        $sinks = array();
        $q = array();
        foreach ($reqs as $k => $r)
        {
            $sinks[$k] = new MelHttpSink($r[3]);
            $q[$k] = array($r[0], mel_http_opts($r[1], $r[2], $sinks[$k]), $r[2]);
        }
        $why = '';
        $res = mel_net_multi($q, $why);
        if ($res === null)
        {
            if ($why !== '')
                mel_log("http: curl_multi failed ($why), one by one from now on");
            return null;
        }
        $out = array();
        foreach ($res as $k => $x)
        {
            $out[$k] = $x['errno'] === -1 ? array(0, '', $x['err'], false, 0.0) :
                mel_http_reply_of($x['code'], $x['connected'], $x['err'], $sinks[$k]) + array(4 => $x['t']);
        }
        return $out;
    }
}

// Tests define their own mel_http_post().
if (!function_exists('mel_http_post'))
{
    // POST of the form $fields with the cookies $cookie ('' for none) ->
    // array(HTTP code, body (its first 64 KB), cookies of the reply as
    // "name=value; ..."). $err is set on a transport error. No redirects, no
    // Referer or Origin (qBittorrent checks them against its host), no
    // "Expect: 100-continue" (a long magnet). $no_verify: mel_net_tls (the
    // no_verify of the server).
    function mel_http_post($url, $fields, $cookie, &$err, $connect = 3, $total = 15, $no_verify = false)
    {
        $body = '';
        $cookies = array();
        $ch = curl_init($url);
        $set = curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields, '', '&'),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => $cookie !== '' ? array('Expect:', "Cookie: $cookie") : array('Expect:'),
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$cookies)
            {
                if (preg_match('/^Set-Cookie:\s*([A-Za-z0-9_.\-]+=[\x21\x23-\x2b\x2d-\x3a\x3c-\x5b\x5d-\x7e]*)/i', $line, $m))
                    $cookies[] = $m[1];
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body)
            {
                if (strlen($body) < 65536)
                    $body .= substr($chunk, 0, 65536 - strlen($body));
                return strlen($chunk);
            }) + mel_net_opts(array(CURLOPT_CONNECTTIMEOUT => $connect, CURLOPT_TIMEOUT => $total),
                'Melange-Dune/' . MEL_VERSION, $no_verify));
        if (!$set)
        {
            curl_close($ch);
            $err = 'curl options refused';
            return array(0, '', '');
        }
        $ok = curl_exec($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $err = $ok === false ? 'curl ' . curl_errno($ch) . ': ' . curl_error($ch) : '';
        curl_close($ch);
        return array($code, $err !== '' ? '' : $body, implode('; ', $cookies));
    }
}

// Tests define their own mel_http_json().
if (!function_exists('mel_http_json'))
{
    // $method (POST, PUT with the JSON $json; GET, $json null) of an API of
    // AIOStreams (/api/v1/user by mel_user_req) with Basic auth of $auth
    // (array(uuid, password), null none) -> array(HTTP code, body). $err is set
    // on a transport error, to MEL_HTTP_TOO_BIG (body '') when the decoded body
    // passes $max bytes. As the page sends it (cgi/lib/aio_sync.php): the
    // headers of mel_conf_api_headers, no redirects, the User-Agent of
    // mel_fetch, gzip. While its host or the DNS is taken for down as mel_http_get.
    function mel_http_json($url, $json, &$err, $connect, $total, $max, $method = 'POST', $auth = null)
    {
        $err = mel_net_dns_skip($url);
        if ($err !== '')
            return array(0, '');
        $body = '';
        $over = false;
        $h = mel_conf_api_headers($json, $auth);
        $opts = mel_net_opts(array(CURLOPT_CONNECTTIMEOUT => $connect, CURLOPT_TIMEOUT => $total),
            'AIOStreams-DuneClient/' . MEL_VERSION) + array(
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => $h,
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body, &$over, $max)
            {
                if (strlen($body) + strlen($chunk) > $max)
                {
                    $over = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            });
        if ($method === 'POST')
            $opts[CURLOPT_POST] = true;
        elseif ($method !== 'GET')
            $opts[CURLOPT_CUSTOMREQUEST] = $method;
        if ($json !== null)
            $opts[CURLOPT_POSTFIELDS] = $json;
        $ch = curl_init($url);
        if (!curl_setopt_array($ch, $opts))
        {
            curl_close($ch);
            $err = 'curl options refused';
            return array(0, '');
        }
        $t = microtime(true);
        $ok = curl_exec($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $err = $over ? MEL_HTTP_TOO_BIG : ($ok === false ? 'curl ' . curl_errno($ch) . ': ' . curl_error($ch) : '');
        curl_close($ch);
        mel_net_dns_note($err, microtime(true) - $t, $url);
        return array($code, $err !== '' ? '' : $body);
    }
}

// A request to /api/v1/user of the server $base as the page sends it
// (mel_cgi_aio_req): $method (POST, PUT of $json; GET, $json null - its address
// by mel_conf_user_url) with Basic auth of $auth (array(uuid, password), null
// none) by mel_http_json, $connect and $total s -> array(curl errno (-1: none
// known), HTTP code, mel_conf_decode of the body; null: not JSON or over
// MEL_CONF_API_MAX). The request of mel_conf_create of the quick setup and
// of mel_conf_migrate (mel_mig_req).
/**
 * @param string $base
 * @param string $method
 * @param string|null $json
 * @param array{string, string}|null $auth
 * @param int $connect
 * @param int $total
 * @return array{int, int, mixed}
 */
function mel_user_req($base, $method, $json, $auth, $connect = 5, $total = MEL_CONF_API_TIMEOUT)
{
    list($code, $body) = mel_http_json(mel_conf_user_url("$base/api/v1/user", $method), $json, $err, $connect, $total,
        MEL_CONF_API_MAX, $method, $auth);
    if ($err !== '' && $err !== MEL_HTTP_TOO_BIG)
        return array(preg_match('/^curl ([0-9]+):/', $err, $m) ? intval($m[1]) : -1, 0, null);
    return array(0, $code, $body !== '' ? mel_conf_decode($body) : null);
}

// Tests define their own mel_http_peek().
if (!function_exists('mel_http_peek'))
{
    // GET of a stream URL for its status and headers only -> array(HTTP
    // code, Location as sent or '', Content-Type or '', Content-Length or -1).
    // No redirects; the transfer stops at the end of the headers, the body (a
    // video) is never read. $err is set on a transport error. While its host or the DNS is taken for down as mel_http_get.
    function mel_http_peek($url, &$err, $connect = 5, $total = 30)
    {
        $err = mel_net_dns_skip($url);
        if ($err !== '')
            return array(0, '', '', -1);
        $code = 0;
        $loc = '';
        $type = '';
        $len = -1;
        $done = false;
        $ch = curl_init($url);
        // The User-Agent of mel_fetch: the add-ons see the same client.
        $set = curl_setopt_array($ch, mel_net_opts(array(CURLOPT_CONNECTTIMEOUT => $connect,
            CURLOPT_TIMEOUT => $total), 'AIOStreams-DuneClient/' . MEL_VERSION) + array(
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$code, &$loc, &$type, &$len, &$done)
            {
                // A status line starts a response (also after "100 Continue").
                if (preg_match('~^HTTP/\S+\s+([0-9]{3})~', $line, $m))
                {
                    $code = intval($m[1]);
                    $loc = '';
                    $type = '';
                    $len = -1;
                }
                else if ($loc === '' && preg_match('/^Location:[ \t]*(.*)$/is', $line, $m))
                    $loc = rtrim($m[1], " \t\r\n");
                else if ($type === '' && preg_match('/^Content-Type:[ \t]*(.*)$/is', $line, $m))
                    $type = rtrim($m[1], " \t\r\n");
                else if ($len < 0 && preg_match('/^Content-Length:[ \t]*([0-9]+)[ \t\r\n]*$/i', $line, $m))
                    $len = intval($m[1]);
                else if (rtrim($line, "\r\n") === '' && $code >= 200)
                {
                    // End of the final headers: a short count aborts the transfer.
                    $done = true;
                    return 0;
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk)
            {
                return 0;
            }));
        if (!$set)
        {
            curl_close($ch);
            $err = 'curl options refused';
            return array(0, '', '', -1);
        }
        $t = microtime(true);
        $ok = curl_exec($ch);
        $err = $ok === false && !$done ? 'curl ' . curl_errno($ch) . ': ' . curl_error($ch) : '';
        curl_close($ch);
        mel_net_dns_note($err, microtime(true) - $t, $url);
        return $err !== '' ? array(0, '', '', -1) : array($code, $loc, $type, $len);
    }
}

// Tests define their own mel_http_range().
if (!function_exists('mel_http_range'))
{
    // GET of the first $max bytes of a stream URL -> array(HTTP code, the body,
    // its first $max bytes). A server without Range sends the whole file (200):
    // the transfer stops at $max all the same. $auth: "login:password" of Basic
    // auth ('' none), no redirects then: curl sends it to another port of the
    // host. $err is set on a transport error, the code and the bytes that came
    // are returned all the same. While its host or the DNS is taken for down as mel_http_get.
    function mel_http_range($url, $max, &$err, $connect, $total, $auth = '')
    {
        $err = mel_net_dns_skip($url);
        if ($err !== '')
            return array(0, '');
        $body = '';
        $full = false;
        $ch = curl_init($url);
        // The User-Agent of mel_http_peek.
        $opts = mel_net_opts(array(CURLOPT_CONNECTTIMEOUT => $connect, CURLOPT_TIMEOUT => $total),
            'AIOStreams-DuneClient/' . MEL_VERSION) + array(
            CURLOPT_RANGE => '0-' . ($max - 1),
            CURLOPT_FOLLOWLOCATION => $auth === '',
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body, &$full, $max)
            {
                $body .= substr($chunk, 0, $max - strlen($body));
                if (strlen($body) < $max)
                    return strlen($chunk);
                // A short count aborts the transfer: curl 23, not an error here.
                $full = true;
                return 0;
            });
        if ($auth !== '')
        {
            $opts[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
            $opts[CURLOPT_USERPWD] = $auth;
        }
        if (!curl_setopt_array($ch, $opts))
        {
            curl_close($ch);
            $err = 'curl options refused';
            return array(0, '');
        }
        $t = microtime(true);
        $ok = curl_exec($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $err = $ok === false && !$full ? 'curl ' . curl_errno($ch) . ': ' . curl_error($ch) : '';
        curl_close($ch);
        mel_net_dns_note($err, microtime(true) - $t, $url);
        return array($code, $body);
    }
}
