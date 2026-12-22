<?php
// HTTP clients shared by the plugin (php_server) and the settings page
// (cgi/settings.php, php-cgi as root): TorrServer, the Transmission RPC,
// the Web API of Synology Download Station, MeTube, Lampac, the loop of curl_multi (mel_net_multi: mel_http_get_many of
// http_client.php, mel_lp_get_many), the mark of a DNS that does not answer (MelHttp), the body of a GET (MelHttpSink),
// the options and the reply of a GET of mel_http_get (mel_http_opts, mel_http_reply_of: http_client.php and the GET
// below) and one GET to a file in a process of its own, php-cgi started by php_server (mel_net_get_file of
// bg/pick_get.php, mel_net_put_file of bg/meta_get.php).
// Plain PHP 5.3: no firmware API, no logging here but at the end of a call of php_server (mel_net_call_end).
// Needs common.php (MEL_VERSION, MEL_CA_BUNDLE); tests define their own
// mel_ts_call(), mel_trm_call(), mel_syn_call(), mel_mt_call(), mel_lp_get() and mel_lp_get_many().
// Types in the PHPDoc (MelServer): phpstan-types.neon of the repository.

// The Transmission RPC address of a stored server address: no path ->
// /transmission/rpc; .../transmission (its base) and the web UI path copied
// from a browser (.../transmission/web) -> .../transmission/rpc; any other
// path as typed (its own rpc-url, a reverse proxy).
/**
 * @param string $url
 * @return string
 */
function mel_trm_rpc($url)
{
    $path = (string) preg_replace('~^[a-z]+://[^/]*~', '', $url);
    if ($path === '')
        return "$url/transmission/rpc";
    if (substr($path, -13) === '/transmission')
        return "$url/rpc";
    if (substr($path, -17) === '/transmission/web')
        return substr($url, 0, -4) . '/rpc';
    return $url;
}

// The curl options of the certificate check of a request to a server of
// "Download to server": against MEL_CA_BUNDLE, with its host name; $no_verify
// (no_verify of mel_server_conf: a self-signed certificate) - neither is
// checked. Only a request to a server of "Download to server", with the
// no_verify of that server: no other request of the plugin goes unchecked.
/**
 * @param bool $no_verify
 * @return array<int, mixed>
 */
function mel_net_tls($no_verify)
{
    return array(CURLOPT_CAINFO => MEL_CA_BUNDLE, CURLOPT_SSL_VERIFYPEER => !$no_verify,
        CURLOPT_SSL_VERIFYHOST => $no_verify ? 0 : 2);
}

// The curl options common to the clients of a server (mel_trm_call, mel_mt_call, mel_syn_call, mel_ts_call, mel_lp_opts,
// mel_http_opts, mel_http_post, mel_http_json, mel_http_peek, mel_http_range): http and https only, the User-Agent
// $ua, the timeout options $time (whole s or mel_net_time_opts) and the certificate checked by mel_net_tls
// ($no_verify of the server). Redirects, the body and its WRITEFUNCTION, headers, POST and auth are of the client.
// Clients of the plugin only (net.php, main.php): the settings page has its own (mel_cgi_curl_opts in cgi/lib/http.php,
// cgi/lib/speed.php).
/**
 * @param array<int, mixed> $time
 * @param string $ua
 * @param bool $no_verify
 * @return array<int, mixed>
 */
function mel_net_opts($time, $ua, $no_verify = false)
{
    return array(CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_USERAGENT => $ua) + $time +
        mel_net_tls($no_verify);
}

// curl errno $errno says the certificate of the server is not taken: 60 (not
// trusted: a self-signed one), 51 (not of this host name).
/**
 * @param int $errno
 * @return bool
 */
function mel_net_cert_errno($errno)
{
    return $errno === 60 || $errno === 51;
}

// nginx (DSM too) to plain http on its https port: HTTP 400 with this page; a server in Go (TorrServer with its own
// https, Caddy): with this line.
/**
 * @param int $code
 * @param string $body
 * @return bool
 */
function mel_net_https_port($code, $body)
{
    return $code === 400 && (stripos($body, 'plain HTTP request was sent to HTTPS port') !== false ||
        stripos($body, 'Client sent an HTTP request to an HTTPS server') !== false);
}

// https to the plain http port of a server: curl 35 for the address $url of
// https, and by its text $error (of curl_error, "curl N: " before it or not)
// the reply was no TLS: OpenSSL 1.0 "unknown protocol", 1.1 and later "wrong
// version number". Another 35, one with no text too, is a failed handshake.
/**
 * @param string $url
 * @param int $errno
 * @param string $error
 * @return bool
 */
function mel_net_http_port($url, $errno, $error)
{
    return $errno === 35 && stripos($url, 'https://') === 0 &&
        preg_match('/unknown protocol|wrong version number/i', $error) === 1;
}

// Tests define their own mel_trm_call().
if (!function_exists('mel_trm_call'))
{
    // POST of the JSON $json to the Transmission RPC of server $srv
    // (mel_server_conf; mel_trm_rpc of its url), HTTP Basic when it has a
    // login -> array(code: HTTP code, body: its first 64 KB ('' on a
    // transport error), err: the transport error ('' none), errno: curl errno
    // (0 none, -1 its options refused), sid: whether that request went with a
    // session id). Its CSRF: the first request goes without
    // X-Transmission-Session-Id, a 409 handing one -> once more with it; a
    // second 409 (or one without an id) is returned as is. http and https, no
    // redirects, no "Expect: 100-continue"; the certificate by mel_net_tls of
    // its no_verify. No log here: never the password,
    // the Authorization or the session id there. The plugin and the check of
    // the settings page.
    /**
     * @param MelServer $srv
     * @param string $json
     * @param int $connect
     * @param int $total
     * @return MelTrmReply
     */
    function mel_trm_call($srv, $json, $connect, $total)
    {
        $sid = '';
        while (true)
        {
            $body = '';
            $got = '';
            $h = array('Expect:', 'Content-Type: application/json');
            if ($sid !== '')
                $h[] = "X-Transmission-Session-Id: $sid";
            $opts = array(
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $json,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTPHEADER => $h,
                CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$got)
                {
                    if (preg_match('/^X-Transmission-Session-Id:[ \t]*([\x21-\x7e]{1,200})[ \t\r\n]*$/i', $line, $m))
                        $got = $m[1];
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body)
                {
                    if (strlen($body) < 65536)
                        $body .= substr($chunk, 0, 65536 - strlen($body));
                    return strlen($chunk);
                }) + mel_net_opts(array(CURLOPT_CONNECTTIMEOUT => $connect, CURLOPT_TIMEOUT => $total),
                    'Melange-Dune/' . MEL_VERSION, $srv['no_verify']);
            if ($srv['user'] !== '')
            {
                $opts[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
                $opts[CURLOPT_USERPWD] = "{$srv['user']}:{$srv['pass']}";
            }
            $ch = curl_init(mel_trm_rpc($srv['url']));
            if (!curl_setopt_array($ch, $opts))
            {
                curl_close($ch);
                return array('code' => 0, 'body' => '', 'err' => 'curl options refused', 'errno' => -1,
                    'sid' => $sid !== '');
            }
            $ok = curl_exec($ch);
            $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
            $errno = $ok === false ? curl_errno($ch) : 0;
            $err = $ok === false ? "curl $errno: " . curl_error($ch) : '';
            curl_close($ch);
            if ($err !== '' || $code !== 409 || $got === '' || $sid !== '')
                return array('code' => $code, 'body' => $err !== '' ? '' : $body, 'err' => $err, 'errno' => $errno,
                    'sid' => $sid !== '');
            $sid = $got;
        }
    }
}

// Tests define their own mel_mt_call().
if (!function_exists('mel_mt_call'))
{
    // $method GET or POST (of the JSON $json; null with GET) to path $path (/add, /version) of the MeTube server $srv
    // (mel_server_conf; the path of its url kept before it: its URL_PREFIX or a reverse proxy), HTTP Basic when it
    // has a login (MeTube has no login of its own: that of a proxy in front of it) -> array(code: HTTP code, body: its
    // first 64 KB ('' on a transport error), err: the transport error ('' none), errno: curl errno (0 none, -1 its
    // options refused), sent: the request went - curl got to its transfer (CURLINFO_PRETRANSFER_TIME), not so of a
    // time out of the connection). http and https, no redirects, no "Expect: 100-continue"; the certificate by
    // mel_net_tls of its no_verify. No log here: never the password nor the Authorization there. The plugin and the
    // check of the settings page.
    /**
     * @param MelServer $srv
     * @param string $method
     * @param string $path
     * @param string|null $json
     * @param int $connect
     * @param int $total
     * @return MelMtReply
     */
    function mel_mt_call($srv, $method, $path, $json, $connect, $total)
    {
        $body = '';
        $h = array('Expect:');
        $opts = array(
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body)
            {
                if (strlen($body) < 65536)
                    $body .= substr($chunk, 0, 65536 - strlen($body));
                return strlen($chunk);
            }) + mel_net_opts(array(CURLOPT_CONNECTTIMEOUT => $connect, CURLOPT_TIMEOUT => $total),
                'Melange-Dune/' . MEL_VERSION, $srv['no_verify']);
        if ($method === 'POST')
        {
            $h[] = 'Content-Type: application/json';
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = (string) $json;
        }
        $opts[CURLOPT_HTTPHEADER] = $h;
        if ($srv['user'] !== '')
        {
            $opts[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
            $opts[CURLOPT_USERPWD] = "{$srv['user']}:{$srv['pass']}";
        }
        $ch = curl_init($srv['url'] . $path);
        if (!curl_setopt_array($ch, $opts))
        {
            curl_close($ch);
            return array('code' => 0, 'body' => '', 'err' => 'curl options refused', 'errno' => -1, 'sent' => false);
        }
        $ok = curl_exec($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $errno = $ok === false ? curl_errno($ch) : 0;
        $err = $ok === false ? "curl $errno: " . curl_error($ch) : '';
        $sent = $err === '' || floatval(curl_getinfo($ch, CURLINFO_PRETRANSFER_TIME)) > 0;
        curl_close($ch);
        return array('code' => $code, 'body' => $err !== '' ? '' : $body, 'err' => $err, 'errno' => $errno,
            'sent' => $sent);
    }
}

// A bigger reply of Synology is cut there (the list of its tasks: ~1-2 KB a task).
define('MEL_SYN_MAX_BYTES', 1048576);

// Tests define their own mel_syn_call().
if (!function_exists('mel_syn_call'))
{
    // GET ($post null) or POST of the form $post (name => value) to the Web
    // API of a Synology -> array(code: HTTP code, body: its first
    // MEL_SYN_MAX_BYTES ('' on a transport error), err: the transport error
    // ('' none), errno: curl errno (0 none, -1 its options refused)). The
    // form by rawurlencode: its v1 API reads "+" as a plus. http and https,
    // no redirects, no "Expect: 100-continue"; $no_verify: mel_net_tls (the
    // no_verify of its server). No log here: the form carries the password or
    // the sid. The plugin and the settings page.
    /**
     * @param string $url
     * @param array<string, string>|null $post
     * @param int $connect
     * @param int $total
     * @param bool $no_verify
     * @return MelSynCall
     */
    function mel_syn_call($url, $post, $connect, $total, $no_verify = false)
    {
        $body = '';
        $opts = array(
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => array('Expect:'),
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body)
            {
                if (strlen($body) < MEL_SYN_MAX_BYTES)
                    $body .= substr($chunk, 0, MEL_SYN_MAX_BYTES - strlen($body));
                return strlen($chunk);
            }) + mel_net_opts(array(CURLOPT_CONNECTTIMEOUT => $connect, CURLOPT_TIMEOUT => $total),
                'Melange-Dune/' . MEL_VERSION, $no_verify);
        if (!is_null($post))
        {
            $f = array();
            foreach ($post as $k => $v)
                $f[] = rawurlencode($k) . '=' . rawurlencode($v);
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = implode('&', $f);
        }
        $ch = curl_init($url);
        if (!curl_setopt_array($ch, $opts))
        {
            curl_close($ch);
            return array('code' => 0, 'body' => '', 'err' => 'curl options refused', 'errno' => -1);
        }
        $ok = curl_exec($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $errno = $ok === false ? curl_errno($ch) : 0;
        $err = $ok === false ? "curl $errno: " . curl_error($ch) : '';
        curl_close($ch);
        return array('code' => $code, 'body' => $err !== '' ? '' : $body, 'err' => $err, 'errno' => $errno);
    }
}

// A request of mel_syn_call read as the Web API answers (HTTP 200, JSON
// {"success":true,"data":...} or {"success":false,"error":{"code":N}}) ->
// array(ok: success, data: its data (array() none), api_err: its error code
// (0 none), err: the transport error ('' none), errno: of curl (0 none), http:
// HTTP code, body). Neither ok, api_err nor err: not a reply of the Web API (a
// wrong address). $no_verify: as of mel_syn_call.
/**
 * @param string $url
 * @param array<string, string>|null $post
 * @param int $connect
 * @param int $total
 * @param bool $no_verify
 * @return MelSynReply
 */
function mel_syn_req($url, $post, $connect, $total, $no_verify = false)
{
    $r = mel_syn_call($url, $post, $connect, $total, $no_verify);
    $out = array('ok' => false, 'data' => array(), 'api_err' => 0, 'err' => $r['err'], 'errno' => $r['errno'], 'http' => $r['code'],
        'body' => $r['body']);
    $j = $r['err'] === '' && $r['code'] === 200 ? json_decode($r['body'], true) : null;
    if (!is_array($j) || !isset($j['success']) || !is_bool($j['success']))
        return $out;
    $out['ok'] = $j['success'];
    if ($j['success'] && isset($j['data']) && is_array($j['data']))
        $out['data'] = $j['data'];
    if (!$j['success'] && isset($j['error']) && is_array($j['error']) && isset($j['error']['code']) && is_int($j['error']['code']))
        $out['api_err'] = $j['error']['code'];
    return $out;
}

// The reply $r (mel_syn_req, mel_syn_api) in a word, for the log and the
// detail of an error: ok | the transport error (curl N: ...) | error N (of the
// API) | HTTP N (not a reply of the Web API) | no api (mel_syn_api sent
// nothing).
/**
 * @param MelSynReply $r
 * @return string
 */
function mel_syn_text($r)
{
    if ($r['err'] !== '')
        return $r['err'];
    if ($r['ok'])
        return 'ok';
    if ($r['api_err'])
        return "error {$r['api_err']}";
    return $r['http'] ? "HTTP {$r['http']}" : 'no api';
}

// The APIs of the Synology $srv (mel_server_conf; its url is the base,
// /webapi/... is added here) by SYNO.API.Info, no login -> array(the reply
// of mel_syn_req, name => array(path under /webapi/, max: its last version))
// of SYNO.API.Auth, SYNO.DownloadStation.Task (v1), SYNO.DownloadStation2.Task
// and SYNO.DownloadStation.Info: those it has.
/**
 * @param MelServer $srv
 * @param int $connect
 * @param int $total
 * @return array{0: MelSynReply, 1: MelSynApis}
 */
function mel_syn_query($srv, $connect, $total)
{
    $r = mel_syn_req($srv['url'] . '/webapi/query.cgi?api=SYNO.API.Info&version=1&method=query&query=' .
        'SYNO.API.Auth,SYNO.DownloadStation.Task,SYNO.DownloadStation2.Task,SYNO.DownloadStation.Info', null, $connect, $total,
        $srv['no_verify']);
    $apis = array();
    foreach ($r['data'] as $k => $a)
    {
        if (is_string($k) && is_array($a) && isset($a['path']) && is_string($a['path']) && isset($a['maxVersion']) &&
            is_int($a['maxVersion']) && preg_match('~^[A-Za-z0-9_.\-]+(?:/[A-Za-z0-9_.\-]+)*\z~', $a['path']) &&
            strpos($a['path'], '..') === false)
            $apis[$k] = array('path' => $a['path'], 'max' => $a['maxVersion']);
    }
    return array($r, $apis);
}

// Method $method of the API $api (version $version, the fields $args) of
// the Synology $srv at its path of $apis (mel_syn_query), with the sid of a
// login ('' none) -> the reply of mel_syn_req; an API not in $apis: no
// request, a reply with neither ok, api_err nor err, http 0 ("no api" of
// mel_syn_text).
/**
 * @param MelServer $srv
 * @param MelSynApis $apis
 * @param string $api
 * @param int $version
 * @param string $method
 * @param array<string, string> $args
 * @param string $sid
 * @param int $connect
 * @param int $total
 * @return MelSynReply
 */
function mel_syn_api($srv, $apis, $api, $version, $method, $args, $sid, $connect, $total)
{
    if (!isset($apis[$api]))
        return array('ok' => false, 'data' => array(), 'api_err' => 0, 'err' => '', 'errno' => 0, 'http' => 0, 'body' => '');
    $f = array('api' => $api, 'version' => strval($version), 'method' => $method) + $args;
    if ($sid !== '')
        $f['_sid'] = $sid;
    return mel_syn_req("{$srv['url']}/webapi/{$apis[$api]['path']}", $f, $connect, $total, $srv['no_verify']);
}

// The version of SYNO.API.Auth to log in and out with (as Sonarr).
/**
 * @param MelSynApis $apis
 * @return int
 */
function mel_syn_auth_version($apis)
{
    return isset($apis['SYNO.API.Auth']) && $apis['SYNO.API.Auth']['max'] >= 6 ? 6 : 2;
}

// Login of $srv to the session DownloadStation -> array(the reply of
// mel_syn_api, the sid ('' none)). Its error codes: mel_syn_login_why. No
// session is kept: mel_syn_logout after the work.
/**
 * @param MelServer $srv
 * @param MelSynApis $apis
 * @param int $connect
 * @param int $total
 * @return array{0: MelSynReply, 1: string}
 */
function mel_syn_login($srv, $apis, $connect, $total)
{
    $r = mel_syn_api($srv, $apis, 'SYNO.API.Auth', mel_syn_auth_version($apis), 'login', array('account' => $srv['user'],
        'passwd' => $srv['pass'], 'session' => 'DownloadStation', 'format' => 'sid'), '', $connect, $total);
    $sid = $r['ok'] && isset($r['data']['sid']) && is_string($r['data']['sid']) ? $r['data']['sid'] : '';
    return array($r, $sid);
}

// Why the login of the reply $r (mel_syn_login) was refused, by its error
// code: 'login' (400 a wrong login or password, 401 the account is off),
// 'app' (402 no right to Download Station), 'otp' (the 2-step verification:
// 403 of the user, 406 required for all), 'blocked' (407: DSM blocks the
// address after wrong passwords, the right one too), '' (none of these).
/**
 * @param MelSynReply $r
 * @return string
 */
function mel_syn_login_why($r)
{
    $why = array(400 => 'login', 401 => 'login', 402 => 'app', 403 => 'otp', 406 => 'otp', 407 => 'blocked');
    return isset($why[$r['api_err']]) ? $why[$r['api_err']] : '';
}

// The end of the session $sid of mel_syn_login.
/**
 * @param MelServer $srv
 * @param MelSynApis $apis
 * @param string $sid
 * @param int $connect
 * @param int $total
 * @return MelSynReply
 */
function mel_syn_logout($srv, $apis, $sid, $connect, $total)
{
    return mel_syn_api($srv, $apis, 'SYNO.API.Auth', mel_syn_auth_version($apis), 'logout', array('session' => 'DownloadStation'),
        $sid, $connect, $total);
}

// A bigger reply is not read (a pack of thousands of files is ~1 MB).
define('MEL_TS_MAX_BYTES', 4194304);
// err of mel_ts_call for a reply over MEL_TS_MAX_BYTES.
define('MEL_TS_TOO_BIG', 'reply over ' . MEL_TS_MAX_BYTES . ' bytes');

// The handshake of TLS (an https TorrServer, 06.12.2026): the connection of mel_ts_call gets this many s, and its $total
// goes over them. OpenSSL 1.0.1u of the Dune: TLS 1.2 only, no resumption - DNS and 3 RTT before the request (the
// preload of 0.3 s and the 1 s of /echo were spent there: a VPS of RTT 90 ms and more); 2 s hold an RTT of ~0.5 s.
define('MEL_TS_TLS_S', 2);

// The s mel_ts_call waits at most for $total of the TorrServer at $url: of https MEL_TS_TLS_S more ("Проверить" says it).
/**
 * @param string $url
 * @param int|float $total
 * @return int|float
 */
function mel_ts_wait_s($url, $total)
{
    return strncasecmp($url, 'https://', 8) === 0 ? MEL_TS_TLS_S + $total : $total;
}

// Tests define their own mel_ts_call().
if (!function_exists('mel_ts_call'))
{
    // GET ($post null) or POST of JSON $post to TorrServer -> array(code:
    // HTTP code, body ('' on a transport error), err: the transport error (''
    // none), errno: curl errno, 0 none, -1 its options refused, sent: the
    // request went, as of mel_mt_call). http and
    // https (the certificate against MEL_CA_BUNDLE, as of the other clients), no redirects; the errors of TorrServer have an empty body: the code
    // tells. $auth: "login:password" for Basic auth (0.45.0), '' none. The
    // plugin and the check of the settings page. $total (s): a fraction (the preload, MEL_TS_PRE_S) or https in ms
    // with no signals where curl has them, as mel_http_opts; else whole s, rounded up; https: MEL_TS_TLS_S over
    // it. $feed: each chunk of the body goes to it as it comes, none kept (body ''), no MEL_TS_MAX_BYTES; it returns
    // false - the read stops there, no err (the list of the section, mel_tsl_load).
    /**
     * @param string $url
     * @param string|null $post
     * @param int|float $total
     * @param string $auth
     * @param callable|null $feed
     * @return MelTsReply
     */
    function mel_ts_call($url, $post, $total = 2, $auth = '', $feed = null)
    {
        $body = '';
        $over = false;
        $stop = false;
        $ch = curl_init($url);
        // https: MEL_TS_TLS_S for the connection, $total over them (mel_ts_wait_s); http: 1 s, $total in all.
        $tls = strncasecmp($url, 'https://', 8) === 0;
        $all = mel_ts_wait_s($url, $total);
        $ms = ($tls || $total != floor($total)) && defined('CURLOPT_TIMEOUT_MS') && defined('CURLOPT_CONNECTTIMEOUT_MS') &&
            defined('CURLOPT_NOSIGNAL');
        $time = $ms ? array(CURLOPT_NOSIGNAL => true,
            CURLOPT_CONNECTTIMEOUT_MS => max(1, intval(($tls ? MEL_TS_TLS_S : min(1, $total)) * 1000)),
            CURLOPT_TIMEOUT_MS => max(1, intval($all * 1000))) :
            array(CURLOPT_CONNECTTIMEOUT => $tls ? MEL_TS_TLS_S : 1, CURLOPT_TIMEOUT => intval(ceil($all)));
        $opts = mel_net_opts($time, 'Melange-Dune/' . MEL_VERSION) + array(
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => array('Expect:', 'Content-Type: application/json'),
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body, &$over, &$stop, $feed)
            {
                if ($feed !== null)
                {
                    if (call_user_func($feed, $chunk) !== false)
                        return strlen($chunk);
                    $stop = true;
                    return 0;
                }
                if (strlen($body) + strlen($chunk) > MEL_TS_MAX_BYTES)
                {
                    $over = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            });
        if (!is_null($post))
        {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = $post;
        }
        if ($auth !== '')
        {
            $opts[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
            $opts[CURLOPT_USERPWD] = $auth;
        }
        if (!curl_setopt_array($ch, $opts))
        {
            curl_close($ch);
            return array('code' => 0, 'body' => '', 'err' => 'curl options refused', 'errno' => -1, 'sent' => false);
        }
        $ok = curl_exec($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $errno = $stop ? 0 : curl_errno($ch);
        $err = $over ? MEL_TS_TOO_BIG :
            ($ok === false && !$stop ? "curl $errno: " . curl_error($ch) : '');
        $sent = $err === '' || floatval(curl_getinfo($ch, CURLINFO_PRETRANSFER_TIME)) > 0;
        curl_close($ch);
        return array('code' => $code, 'body' => $err !== '' ? '' : $body, 'err' => $err, 'errno' => $errno,
            'sent' => $sent);
    }
}

// TorrServe Silo at $base (the address of TorrServer)? A server written anew with another API (no /echo: 404 there,
// as of any program), not supported. Its open GET /api/system/ping answers 200 {"status":"ok"} (by the sources of
// Silo.3). One request by mel_ts_call, $total s. Called from mel_ts_what (after a 404 of /echo), from the read of the
// list and from the step "get" (ts_list.php): a TorrServer MatriX and one that is down get no request.
/**
 * @param string $base
 * @param int|float $total
 * @return bool
 */
function mel_ts_silo($base, $total)
{
    $r = mel_ts_call("$base/api/system/ping", null, $total);
    if ($r['err'] !== '' || $r['code'] !== 200)
        return false;
    // The answer of Silo is 15 bytes; a long body is not parsed (megabytes of JSON would end the memory of PHP).
    if (strlen($r['body']) > 256)
        return false;
    $j = json_decode($r['body'], true);
    return is_array($j) && isset($j['status']) && $j['status'] === 'ok';
}

// What answers at TorrServer address $base: GET <base>/echo (mel_ts_call, $total s, no login), then, only for an HTTP 404
// answer (Silo has no /echo), GET /api/system/ping (mel_ts_silo, $total s): 'matrix' - 200 "MatriX.<version>" (the rule of
// the settings page check, one for all callers), 'silo' - TorrServe Silo, 'other' - another program answered (a code or a
// body not MatriX), 'silent' - no answer (transport error, a cut body). -> array(what, the reply r, ver - the trimmed
// body up to 64 bytes for a 200 answer, else '', ping - the seconds of the ping or null when none was sent).
/**
 * @param string $base
 * @param int|float $total
 * @return array{what: string, r: MelTsReply, ver: string, ping: float|null}
 */
function mel_ts_what($base, $total)
{
    $r = mel_ts_call("$base/echo", null, $total);
    $err = $r['err'];
    $code = $r['code'];
    $ver = $err === '' && $code === 200 ? trim(substr($r['body'], 0, 64)) : '';
    $ping = null;
    if ($err !== '')
        $what = 'silent';
    else if ($code === 200 && preg_match('/^MatriX\.[0-9A-Za-z.\-]{1,20}\z/', $ver))
        $what = 'matrix';
    else if ($code === 404)
    {
        $t = microtime(true);
        $silo = mel_ts_silo($base, $total);
        $ping = microtime(true) - $t;
        $what = $silo ? 'silo' : 'other';
    }
    else
        $what = 'other';
    return array('what' => $what, 'r' => $r, 'ver' => $ver, 'ping' => $ping);
}

// Requests at once at most (mel_net_multi: mel_http_get_many of http_client.php, mel_lp_get_many): the catalog
// server allows
// 180 a minute, the dunemdb API as many; Lampac answers 5 balancers at once in the time of the slowest (a server without
// a cache: 0.2-0.7 s each).
define('MEL_HTTP_PAR', 5);

// s no request to a host goes after its name did not resolve in time, by any name after a second one did
// (mel_net_dns_note). curl of the Dune waits for its resolver thread past its own timeout (getaddrinfo, ~10-50 s with a
// DNS that does not answer), and php_server with the remote waits too; outages of the DNS of a router last minutes.
// Past it one request tries again.
define('MEL_NET_DNS_DOWN_S', 60);
// s a failed resolve (curl 6 "could not resolve", curl 28 "Resolving timed out") took at least to be a timeout of the
// resolver: an answer "no such name" comes within a second, a DNS that does not answer takes 5 s a try (Android), and
// curl waits for its resolver thread past a short connect (the lazy meta from 0.5 s, the manifest 1 s): under it a
// first resolve, slow but live.
define('MEL_NET_DNS_SLOW_S', 4);
// err of a request not sent while its host or the DNS is taken for down (mel_net_dns_skip).
define('MEL_NET_DNS_ERR', 'curl 6: DNS not answering, not asked');

// curl_multi failed in this php_server (mel_net_multi): one by one since. The mark of a DNS that does not answer
// (mel_net_dns_note; memory of php_server, as MelCat::$down): dns_host, dns_host_at - the host whose name did not
// resolve in time and time() of it (a DNS of its own, a DDNS of JacRed or Lampac; '', 0 none); dns_down - time() a
// second host did within MEL_NET_DNS_DOWN_S of the first, or any within 2 * MEL_NET_DNS_DOWN_S of the last such mark
// (0 none): no host name asked. dns_on: the mark set and read;
// the settings page turns it off (a check there is a request of its own, not one of many). Outside the mark (their own
// curl, servers of the user, mostly by an IP address in his network): mel_ts_call, mel_trm_call, mel_syn_call,
// mel_mt_call, mel_http_post.
class MelHttp
{
    /** @var bool */
    public static $multi_off = false;
    /** @var int */
    public static $dns_down = 0;
    /** @var string */
    public static $dns_host = '';
    /** @var int */
    public static $dns_host_at = 0;
    /** @var bool */
    public static $dns_on = true;
}

// The host of $url, in lower case ('' none).
/**
 * @param string $url
 * @return string
 */
function mel_net_host($url)
{
    return strtolower(strval(parse_url($url, PHP_URL_HOST)));
}

// The host of $url needs no DNS: an IP address or localhost (TorrServer and the like on the network of the Dune).
/**
 * @param string $url
 * @return bool
 */
function mel_net_no_dns($url)
{
    $h = mel_net_host($url);
    return $h === 'localhost' || substr($h, 0, 1) === '[' || preg_match('/^[0-9]+(\.[0-9]+){3}$/D', $h) === 1;
}

// A mark of time() $t is on: within MEL_NET_DNS_DOWN_S (the clock set back: not trusted; 0 none).
/**
 * @param int $t
 * @return bool
 */
function mel_net_dns_fresh($t)
{
    $ago = time() - $t;
    return $t > 0 && $ago >= 0 && $ago < MEL_NET_DNS_DOWN_S;
}

// A request to $url while its host, or a second host, failed to resolve in time (MelHttp) -> MEL_NET_DNS_ERR: none
// sent; '' - send it (no such failure, the mark off, or no DNS needed: mel_net_no_dns).
/**
 * @param string $url
 * @return string
 */
function mel_net_dns_skip($url)
{
    if (!MelHttp::$dns_on || mel_net_no_dns($url))
        return '';
    return mel_net_dns_fresh(MelHttp::$dns_down) ||
        (mel_net_dns_fresh(MelHttp::$dns_host_at) && mel_net_host($url) === MelHttp::$dns_host) ? MEL_NET_DNS_ERR : '';
}

// A mark of time() $t was on at time() $at, or within $win s before it (the clock set back: not trusted; 0 none).
/**
 * @param int $t
 * @param int $at
 * @param int $win
 * @return bool
 */
function mel_net_dns_was($t, $at, $win)
{
    return $t > 0 && $t <= time() && $at - $t < $win;
}

// A request to $url failed with $err ("curl <errno>: <text>") in $s s: a timeout of the resolver (curl 28 "Resolving
// timed out" or curl 6, MEL_NET_DNS_SLOW_S and more) marks its host; one of another host sent within MEL_NET_DNS_DOWN_S
// of it (at its start: curl waits for the resolver up to ~50 s) - every host name (MelHttp::$dns_down), as does any
// sent within 2 * MEL_NET_DNS_DOWN_S of the last mark of every host name (a DNS still dead past it: one hang a minute,
// not two). "No such name" of a host does not.
/**
 * @param string $err
 * @param float $s
 * @param string $url
 * @return void
 */
function mel_net_dns_note($err, $s, $url)
{
    if (!MelHttp::$dns_on || $s < MEL_NET_DNS_SLOW_S || $err === MEL_NET_DNS_ERR ||
        (strpos($err, 'curl 28: Resolving timed out') !== 0 && strpos($err, 'curl 6:') !== 0))
        return;
    $h = mel_net_host($url);
    $at = time() - (int) $s;
    if ((mel_net_dns_was(MelHttp::$dns_host_at, $at, MEL_NET_DNS_DOWN_S) && $h !== MelHttp::$dns_host) ||
        mel_net_dns_was(MelHttp::$dns_down, $at, 2 * MEL_NET_DNS_DOWN_S))
        MelHttp::$dns_down = time();
    else
    {
        MelHttp::$dns_host = $h;
        MelHttp::$dns_host_at = time();
    }
}

// The internet as the shell sees it, of a call (internet_status of its context: "1", "0"; its network_monitor checks a
// host of its own every ~10 s) - off: "0", no optional request goes (mel_net_skip: the refresh of a copy, the lazy meta
// and pairs, the timer of "TV"); those of a key (a list of releases, a card or a screen with no copy, a search) go as
// before: a false "0" comes when only the host of the shell is down. "1", -2 (not known) or none: as before. skipped:
// what was not asked in the call (one line of the log at its end, mel_net_call_end); dns_at_start, dns_host_at_start:
// MelHttp::$dns_down, MelHttp::$dns_host_at at its start. Only php_server (MelFw::call_plugin of main.php).
class MelNet
{
    /** @var bool */
    public static $off = false;
    /** @var list<string> */
    public static $skipped = array();
    /** @var int */
    public static $dns_at_start = 0;
    /** @var int */
    public static $dns_host_at_start = 0;
}

// The start of a call of context $ctx (MelFw::call_plugin): MelNet of it.
/**
 * @param mixed $ctx
 * @return void
 */
function mel_net_call_start($ctx)
{
    MelNet::$off = is_object($ctx) && isset($ctx->internet_status) && is_scalar($ctx->internet_status) &&
        strval($ctx->internet_status) === '0';
    MelNet::$skipped = array();
    MelNet::$dns_at_start = MelHttp::$dns_down;
    MelNet::$dns_host_at_start = MelHttp::$dns_host_at;
}

// The optional request $what (its name in the log) with no internet (MelNet::$off): not sent -> true.
/**
 * @param string $what
 * @return bool
 */
function mel_net_skip($what)
{
    if (!MelNet::$off)
        return false;
    if (!in_array($what, MelNet::$skipped, true))
        MelNet::$skipped[] = $what;
    return true;
}

// No internet in the call of the shell (MelNet::$off): no optional request goes.
/**
 * @return bool
 */
function mel_net_off()
{
    return MelNet::$off;
}

// The end of a call: a line of what no internet left out (mel_net_skip), a line of a host whose name did not resolve
// in time in it and one of every host name (MelHttp, mel_net_dns_note). mel_log of main.php.
/**
 * @return void
 */
function mel_net_call_end()
{
    if (MelNet::$skipped)
        mel_log('no internet (shell): ' . implode(', ', MelNet::$skipped) . ', copy stays');
    if (MelHttp::$dns_host_at > 0 && MelHttp::$dns_host_at !== MelNet::$dns_host_at_start)
        mel_log(sprintf('http: host %s did not resolve in time, not asked for %d s', MelHttp::$dns_host,
            MEL_NET_DNS_DOWN_S));
    if (MelHttp::$dns_down > 0 && MelHttp::$dns_down !== MelNet::$dns_at_start)
        mel_log(sprintf('http: hosts of two names did not resolve in time, none asked by a name for %d s',
            MEL_NET_DNS_DOWN_S));
}

// The requests $reqs (key => array(URL, the options of curl (the body by WRITEFUNCTION), its total s)) at once by
// curl_multi -> key => array(errno: curl errno (0 none, -1 its options refused, 28 also no reply by the last guard, 6 of
// MEL_NET_DNS_ERR: not sent, mel_net_dns_skip; a timeout of the resolver noted, mel_net_dns_note),
// err: "curl <errno>: <text>" ('' none), code: HTTP code, connected: a connection was made, t: s it took), in the order
// of $reqs; null: no curl_multi (old firmware), or it failed now ($why: add, exec <rc>, no result; from then on none in
// this php_server, MelHttp::$multi_off; '' - none before) - the caller asks one by one and logs $why. The callers keep
// to MEL_HTTP_PAR. r25 (knowledge of its libphp5): no curl_multi_getcontent (it crashes PHP), the body by
// WRITEFUNCTION only, its callbacks get another handle as their first argument (never used); a new handle a request,
// none kept past the call (curl_close frees no handle that went through curl_multi there, the end of its last zval
// does).
/**
 * @param array<array-key, array{string, array<int, mixed>, float|int}> $reqs
 * @param string $why
 * @return array<array-key, array{errno: int, err: string, code: int, connected: bool, t: float}>|null
 */
function mel_net_multi($reqs, &$why)
{
    $why = '';
    if (MelHttp::$multi_off || !function_exists('curl_multi_init'))
        return null;
    $t0 = microtime(true);
    // curl_multi_init of PHP 5.3 has no failure of its own: a broken one fails at add or exec.
    $mh = curl_multi_init();
    $hs = array();
    $keys = array();
    $res = array();
    $wait = 0;
    foreach ($reqs as $k => $q)
    {
        $skip = mel_net_dns_skip($q[0]);
        if ($skip !== '')
        {
            $res[$k] = array('errno' => 6, 'err' => $skip, 'code' => 0, 'connected' => false, 't' => 0.0);
            continue;
        }
        $ch = curl_init($q[0]);
        // PHP 5.3 stops at a refused option: no WRITEFUNCTION, the body would go to stdout.
        if (!curl_setopt_array($ch, $q[1]))
        {
            curl_close($ch);
            $res[$k] = array('errno' => -1, 'err' => 'curl options refused', 'code' => 0, 'connected' => false, 't' => 0.0);
            continue;
        }
        if (curl_multi_add_handle($mh, $ch) !== 0)
        {
            curl_close($ch);
            foreach ($hs as $h)
            {
                curl_multi_remove_handle($mh, $h);
                curl_close($h);
            }
            curl_multi_close($mh);
            return mel_net_multi_off('add', $why);
        }
        $hs[$k] = $ch;
        $keys[(int) $ch] = $k;
        $wait = max($wait, $q[2]);
    }
    // A last guard past the timeouts of curl: the ones left then are timeouts of it.
    $end = $t0 + $wait + 2;
    $done = array();
    $bad = '';
    while (count($done) < count($hs))
    {
        do
            $rc = curl_multi_exec($mh, $active);
        while ($rc === CURLM_CALL_MULTI_PERFORM);
        if ($rc !== CURLM_OK)
        {
            $bad = "exec $rc";
            break;
        }
        // By $m['handle'] (right on r25), not by an argument of a callback.
        while (($m = curl_multi_info_read($mh)) !== false)
        {
            $id = (int) $m['handle'];
            if ($m['msg'] === CURLMSG_DONE && isset($keys[$id]) && !isset($done[$keys[$id]]))
                $done[$keys[$id]] = array(intval($m['result']), microtime(true) - $t0);
        }
        if (count($done) >= count($hs) || microtime(true) >= $end)
            break;
        if (!$active)
        {
            $bad = 'no result';
            break;
        }
        // Short: PHP 5.3.6 sleeps its whole timeout with no descriptor to wait for (the asynchronous resolver of a
        // host by its name).
        if (curl_multi_select($mh, 0.02) === -1)
            usleep(10000);
    }
    foreach ($bad === '' ? $hs : array() as $k => $h)
    {
        $no = isset($done[$k]) ? $done[$k][0] : 28;
        $res[$k] = array('errno' => $no, 'err' => !isset($done[$k]) ? 'curl 28: no reply in time' :
            ($no !== 0 ? "curl $no: " . curl_error($h) : ''), 'code' => intval(curl_getinfo($h, CURLINFO_HTTP_CODE)),
            // 0 until the TCP connection is made (PHP 5.3 has no CURLINFO_PRIMARY_IP).
            'connected' => curl_getinfo($h, CURLINFO_CONNECT_TIME) > 0,
            't' => isset($done[$k]) ? $done[$k][1] : microtime(true) - $t0);
        mel_net_dns_note($res[$k]['err'], $res[$k]['t'], $reqs[$k][0]);
    }
    foreach ($hs as $h)
    {
        curl_multi_remove_handle($mh, $h);
        curl_close($h);
    }
    curl_multi_close($mh);
    if ($bad !== '')
        return mel_net_multi_off($bad, $why);
    $out = array();
    foreach ($reqs as $k => $q)
        $out[$k] = $res[$k];
    return $out;
}

// curl_multi failed ($why: of the log): none from now on in this php_server. -> null.
/**
 * @param string $bad
 * @param string $why
 * @return null
 */
function mel_net_multi_off($bad, &$why)
{
    MelHttp::$multi_off = true;
    $why = $bad;
    return null;
}

// err of mel_lp_get for a reply over its $max bytes.
define('MEL_LP_TOO_BIG', 'reply over the size limit');
// $err of mel_http_get (http_client.php; that of the settings page, cgi/lib/rows.php) for a reply over its $max bytes.
define('MEL_HTTP_TOO_BIG', 'reply over the size limit');

// The body of a GET (mel_http_get, mel_http_get_many of http_client.php; mel_lp_get, mel_lp_get_many): its
// WRITEFUNCTION,
// $max bytes at most (0: no limit); hit - the reply came with "X-Invoke-Cache: HIT", miss - with "X-Invoke-Cache: MISS"
// (neither: no such header - ALPAC, some balancers of Lampac), loc - its Location ('' none; its
// HEADERFUNCTION, of Lampac only: lampac.php follows its own redirects). Its own object a request: inside curl_multi the callback of r25 gets another handle as its first argument
// (multi.c of its libphp5 built for another php_curl), so the handle there is never used.
class MelHttpSink
{
    /** @var string */
    public $body = '';
    /** @var bool */
    public $over = false;
    /** @var bool */
    public $hit = false;
    /** @var bool */
    public $miss = false;
    /** @var string */
    public $loc = '';
    /** @var int */
    public $max = 0;

    /**
     * @param int $max
     */
    public function __construct($max)
    {
        $this->max = $max;
    }

    // Not RETURNTRANSFER (curl_multi_getcontent of r25): a reply over $max stops loading here, a short count aborts
    // the transfer.
    /**
     * @param mixed $ch
     * @param string $chunk
     * @return int
     */
    public function write($ch, $chunk)
    {
        if ($this->max > 0 && strlen($this->body) + strlen($chunk) > $this->max)
        {
            $this->over = true;
            return 0;
        }
        $this->body .= $chunk;
        return strlen($chunk);
    }

    /**
     * @param mixed $ch
     * @param string $line
     * @return int
     */
    public function head($ch, $line)
    {
        // A status line starts a response (also after "100 Continue").
        if (preg_match('~^HTTP/\S+\s+[0-9]{3}~', $line))
            list($this->hit, $this->miss, $this->loc) = array(false, false, '');
        else if (preg_match('/^X-Invoke-Cache:[ \t]*HIT[ \t\r\n]*$/i', $line))
            $this->hit = true;
        else if (preg_match('/^X-Invoke-Cache:[ \t]*MISS[ \t\r\n]*$/i', $line))
            $this->miss = true;
        else if (preg_match('/^Location:[ \t]*(\S*)[ \t\r\n]*$/i', $line, $m))
            $this->loc = $m[1];
        return strlen($line);
    }
}

// The timeouts of curl of $connect, $total s (mel_http_opts, mel_lp_opts): whole s as they are; a fraction (the lazy meta
// in what is left of a tick, cp_meta.php; the episodes of the voices in the background, online_eps.php; what is left of
// it after a redirect) in ms where curl has them (r25), with no signals: by the alarm of the resolver one under 1 s fails
// at once; else whole s, rounded up.
/**
 * @param int|float $connect
 * @param int|float $total
 * @return array<int, mixed>
 */
function mel_net_time_opts($connect, $total)
{
    $ms = ($connect != floor($connect) || $total != floor($total)) && defined('CURLOPT_TIMEOUT_MS') &&
        defined('CURLOPT_CONNECTTIMEOUT_MS') && defined('CURLOPT_NOSIGNAL');
    return $ms ? array(CURLOPT_NOSIGNAL => true, CURLOPT_CONNECTTIMEOUT_MS => max(1, intval($connect * 1000)),
        CURLOPT_TIMEOUT_MS => max(1, intval($total * 1000))) :
        array(CURLOPT_CONNECTTIMEOUT => intval(ceil($connect)), CURLOPT_TIMEOUT => intval(ceil($total)));
}

// The options of a GET of Lampac (mel_lp_get) with its body to $sink: http and https, no redirects (an address of the
// page: its /version without type sends to another site; those to Lampac itself mel_lp_ask of lampac.php follows), gzip. $ua: the User-Agent ('' that of Melange; mel_lp_send).
// $connect, $total: s (mel_net_time_opts).
/**
 * @param int|float $connect
 * @param int|float $total
 * @param string $ua
 * @param MelHttpSink $sink
 * @return array<int, mixed>
 */
function mel_lp_opts($connect, $total, $ua, $sink)
{
    return mel_net_opts(mel_net_time_opts($connect, $total), $ua !== '' ? $ua : 'Melange-Dune/' . MEL_VERSION) + array(
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_ENCODING => '',
        CURLOPT_HTTPHEADER => array('Accept: application/json'),
        CURLOPT_HEADERFUNCTION => array($sink, 'head'),
        CURLOPT_WRITEFUNCTION => array($sink, 'write'));
}

// A reply of Lampac (MelLpReply) with its fields (mel_lp_get, mel_lp_reply_of).
/**
 * @param int $code
 * @param string $body
 * @param string $err
 * @param int $errno
 * @param bool $hit
 * @param bool $miss
 * @param string $loc
 * @return MelLpReply
 */
function mel_lp_reply_new($code, $body, $err = '', $errno = 0, $hit = false, $miss = false, $loc = '')
{
    return array('code' => $code, 'body' => $body, 'err' => $err, 'errno' => $errno, 'hit' => $hit, 'miss' => $miss,
        'loc' => $loc);
}

// A reply of Lampac of no answer $err (curl $errno): code 0, no body, no cache nor Location (MelLpReply).
/**
 * @param string $err
 * @param int $errno
 * @return MelLpReply
 */
function mel_lp_reply_fail($err, $errno)
{
    return mel_lp_reply_new(0, '', $err, $errno);
}

// The reply of a GET of Lampac done (HTTP $code, curl $errno, its error $fail: '' none) with its body in $sink ->
// MelLpReply (mel_lp_get).
/**
 * @param int $code
 * @param int $errno
 * @param string $fail
 * @param MelHttpSink $sink
 * @return MelLpReply
 */
function mel_lp_reply_of($code, $errno, $fail, $sink)
{
    $err = $sink->over ? MEL_LP_TOO_BIG : $fail;
    return mel_lp_reply_new($code, $err !== '' ? '' : $sink->body, $err, $sink->over ? 0 : $errno, $sink->hit,
        $sink->miss, $sink->loc);
}

// Tests define their own mel_lp_get().
if (!function_exists('mel_lp_get'))
{
    // GET of an API of Lampac (lampac.php) -> array(code: HTTP code, body:
    // the body ('' on a transport error or over $max bytes), err: the
    // transport error ('' none; MEL_LP_TOO_BIG over $max), errno: curl errno
    // (0 none, -1 its options refused), hit: the reply came with
    // "X-Invoke-Cache: HIT" (Lampac keeps errors too: no point asking again), miss: with "X-Invoke-Cache: MISS"
    // (neither: no such header), loc: its Location header ('' none)).
    // While its host or the DNS is taken for down none sent to a host name (mel_net_dns_skip: errno 6). As mel_lp_opts. No log here: the address and the tokens of a link never
    // go there. The plugin and the check of the settings page. $ua: the
    // User-Agent ('' that of Melange; mel_lp_send).
    /**
     * @param string $url
     * @param int|float $connect
     * @param int|float $total
     * @param int $max
     * @param string $ua
     * @return MelLpReply
     */
    function mel_lp_get($url, $connect, $total, $max, $ua = '')
    {
        $sink = new MelHttpSink($max);
        $skip = mel_net_dns_skip($url);
        if ($skip !== '')
            return mel_lp_reply_of(0, 6, $skip, $sink);
        $ch = curl_init($url);
        if (!curl_setopt_array($ch, mel_lp_opts($connect, $total, $ua, $sink)))
        {
            curl_close($ch);
            return mel_lp_reply_fail('curl options refused', -1);
        }
        $t = microtime(true);
        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $r = mel_lp_reply_of(intval(curl_getinfo($ch, CURLINFO_HTTP_CODE)), $errno,
            $ok === false ? "curl $errno: " . curl_error($ch) : '', $sink);
        curl_close($ch);
        mel_net_dns_note($r['err'], microtime(true) - $t, $url);
        return $r;
    }
}

// Tests define their own mel_lp_get_many().
if (!function_exists('mel_lp_get_many'))
{
    // The GETs $reqs (key => array(url, connect, total, max, ua) as of mel_lp_get) at once (mel_net_multi) -> key =>
    // array(the reply as of mel_lp_get, s it took), in the order of $reqs; null: no curl_multi ($why as mel_net_multi):
    // the caller asks one by one (mel_lp_get).
    /**
     * @param array<array-key, array{string, int|float, int|float, int, string}> $reqs
     * @param string $why
     * @return array<array-key, array{MelLpReply, float}>|null
     */
    function mel_lp_get_many($reqs, &$why)
    {
        $sinks = array();
        $q = array();
        foreach ($reqs as $k => $r)
        {
            $sinks[$k] = new MelHttpSink($r[3]);
            $q[$k] = array($r[0], mel_lp_opts($r[1], $r[2], $r[4], $sinks[$k]), $r[2]);
        }
        $res = mel_net_multi($q, $why);
        if ($res === null)
            return null;
        $out = array();
        foreach ($res as $k => $x)
            $out[$k] = array(mel_lp_reply_of($x['code'], $x['errno'], $x['err'], $sinks[$k]), $x['t']);
        return $out;
    }
}

// The options of a GET of mel_http_get and mel_http_get_many of http_client.php and of mel_net_get_file with its
// body to $sink. $connect, $total: s (mel_net_time_opts).
/**
 * @param float|int $connect
 * @param float|int $total
 * @param MelHttpSink $sink
 * @return array<int, mixed>
 */
function mel_http_opts($connect, $total, $sink)
{
    // A User-Agent starting with "AIOStreams" makes it add streamData.
    return mel_net_opts(mel_net_time_opts($connect, $total), 'AIOStreams-DuneClient/' . MEL_VERSION) + array(
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        // http(s) only, redirects too (as the settings page).
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_ENCODING => '',
        CURLOPT_HTTPHEADER => array('Accept: application/json'),
        CURLOPT_WRITEFUNCTION => array($sink, 'write'));
}

// The reply of a GET done (HTTP $code, $connected: a connection made, $fail: its curl error as "curl <errno>: <text>",
// '' none) with its body in $sink -> array(HTTP code, body, err, connected) as mel_http_reply of http_client.php.
/**
 * @param int $code
 * @param bool $connected
 * @param string $fail
 * @param MelHttpSink $sink
 * @return array{int, string, string, bool}
 */
function mel_http_reply_of($code, $connected, $fail, $sink)
{
    // Over $max with an error status: that HTTP error, not "too big".
    $err = $sink->over ? ($code === 200 ? MEL_HTTP_TOO_BIG : '') : $fail;
    return array($code, $err !== '' || $sink->over ? '' : $sink->body, $err, $connected);
}

// One GET of $url by a process of php_server: the options of mel_http_opts (the timeouts $connect, $total, $max bytes
// of the body at most; no mark of the DNS) -> array(HTTP code, body, err, connected, s it took) as a reply of
// mel_http_get_req (err as mel_http_reply_of: the curl error as "curl <errno>: <text>", MEL_HTTP_TOO_BIG of a 200 past
// $max, '' none; the body '' with an err or past $max).
/**
 * @param string $url
 * @param float|int $connect
 * @param float|int $total
 * @param int $max
 * @return array{int, string, string, bool, float}
 */
function mel_net_get_reply($url, $connect, $total, $max)
{
    $t = microtime(true);
    $sink = new MelHttpSink($max);
    $ch = curl_init($url);
    // PHP 5.3 stops at a refused option: no WRITEFUNCTION, the body would go to stdout.
    if (!curl_setopt_array($ch, mel_http_opts($connect, $total, $sink)))
        $fail = 'curl options refused';
    else
        $fail = curl_exec($ch) === false ? 'curl ' . curl_errno($ch) . ': ' . curl_error($ch) : '';
    $r = mel_http_reply_of(intval(curl_getinfo($ch, CURLINFO_HTTP_CODE)), curl_getinfo($ch, CURLINFO_CONNECT_TIME) > 0,
        $fail, $sink);
    curl_close($ch);
    unset($sink);
    return array($r[0], $r[1], $r[2], $r[3], round(microtime(true) - $t, 3));
}

// One GET of $url in a process of its own (bg/pick_get.php: the next page of «Что посмотреть», pick.php), as mel_http_get
// of the plugin asks it (mel_net_get_reply), its reply to file $path: a line of JSON (v 2, code, err: as
// mel_http_reply_of - the curl error as "curl <errno>: <text>", MEL_HTTP_TOO_BIG of a 200 past $max, '' none; connected,
// s it took), then the body ('' with an err or past $max). Written to $path.part, then renamed (whole for php_server).
// -> written.
/**
 * @param string $url
 * @param float|int $connect
 * @param float|int $total
 * @param int $max
 * @param string $path
 * @return bool
 */
function mel_net_get_file($url, $connect, $total, $max, $path)
{
    return mel_net_put_file(mel_net_get_reply($url, $connect, $total, $max), $path);
}

// The reply $r (as of mel_net_get_reply) to file $path, in the form of mel_net_get_file (bg/meta_get.php too, its body
// made short; read by mel_net_read_file). -> written.
/**
 * @param array{int, string, string, bool, float} $r
 * @param string $path
 * @return bool
 */
function mel_net_put_file($r, $path)
{
    $head = json_encode(array('v' => 2, 'code' => $r[0], 'err' => $r[2], 'connected' => $r[3], 's' => $r[4]));
    $data = $head . "\n" . $r[1];
    unset($r);
    $ok = is_string($head) && @file_put_contents("$path.part", $data) === strlen($data) && rename("$path.part", $path);
    if (!$ok && is_file("$path.part"))
        unlink("$path.part");
    return $ok;
}

// The reply in file $file (mel_net_put_file) of $max bytes at most, the file out -> array(HTTP code, body, err,
// connected, s) as a reply of mel_http_get_req; null not read (too big, no line of the reply).
/**
 * @param string $file
 * @param int $max
 * @return array{int, string, string, bool, float}|null
 */
function mel_net_read_file($file, $max)
{
    $size = intval(filesize($file));
    $raw = $size > 0 && $size <= $max ? strval(file_get_contents($file)) : '';
    unlink($file);
    $nl = strpos($raw, "\n");
    $h = $nl !== false ? json_decode(substr($raw, 0, $nl), true) : null;
    if (!is_array($h) || !isset($h['v'], $h['code'], $h['err'], $h['connected'], $h['s']) || $h['v'] !== 2 ||
        !is_int($h['code']) || !is_string($h['err']))
        return null;
    $body = strval(substr($raw, $nl + 1));
    unset($raw);
    return array($h['code'], $body, $h['err'], (bool) $h['connected'], floatval($h['s']));
}
