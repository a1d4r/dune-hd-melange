<?php
// The settings page (cgi/settings.php): the request and the reply - the
// parameters, the language, the log line (stderr and the log of the page),
// the headers and the body of a reply; curl - the one request of the page
// (mel_cgi_curl), redirects.

define('MEL_CGI_MAX_BODY', 262144);
// The log of the page (mel_cgi_log) in the run dir, next to melange.log: started over above its limit.
define('MEL_CGI_PAGE_LOG', 'melange_page.log');
define('MEL_CGI_PAGE_LOG_MAX', 262144);

// The language of the page: 'ru' or 'en', by mel_cgi_lang() on the first
// text (null: not yet).
$MEL_CGI_LANG = null;

// The text in the language of the page.
function mel_cgi_l($ru, $en)
{
    if ($GLOBALS['MEL_CGI_LANG'] === null)
        $GLOBALS['MEL_CGI_LANG'] = mel_cgi_lang();
    return $GLOBALS['MEL_CGI_LANG'] === 'en' ? $en : $ru;
}

// The language of the Dune (interface_language of settings.properties, read
// as the firmware does: dunelib/config_utils.php): russian -> ru, any other
// -> en; no such file -> the first language of the browser (ru* -> ru, other
// -> en); none -> ru.
function mel_cgi_lang()
{
    $f = getenv('FS_PREFIX') . '/config/settings.properties';
    $cfg = array();
    clearstatcache();
    if (is_file($f) && is_readable($f) && filesize($f) <= 65536)
    {
        foreach (explode("\n", (string) file_get_contents($f, false, null, 0, 65536)) as $line)
        {
            $p = strpos($line, '=');
            if ($p !== false && substr($line, 0, 1) !== '#')
                $cfg[trim(substr($line, 0, $p))] = trim(substr($line, $p + 1));
        }
    }
    $l = isset($cfg['interface_language']) ? $cfg['interface_language'] : '';
    if ($l === 'custom')
        $l = isset($cfg['noncustom_interface_language']) ? $cfg['noncustom_interface_language'] : '';
    if ($l !== '')
        return $l === 'russian' ? 'ru' : 'en';
    $al = isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) && is_string($_SERVER['HTTP_ACCEPT_LANGUAGE']) ?
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '';
    if (preg_match('/^\s*([A-Za-z]{1,8})/', $al, $m))
        return strtolower($m[1]) === 'ru' ? 'ru' : 'en';
    return 'ru';
}

function mel_cgi_param($arr, $key)
{
    if (!isset($arr[$key]) || !is_string($arr[$key]))
        return '';
    return get_magic_quotes_gpc() ? stripslashes($arr[$key]) : $arr[$key];
}

// A file of the shell's run dir; with an empty FS_PREFIX (older models) /tmp/run.
function mel_cgi_run_path($file)
{
    return getenv('FS_PREFIX') . '/tmp/run/' . $file;
}

// A line of the log of the page appended, by a handle checked: this runs as root, and the run dir may be
// writable by others. The file must be a regular one of this process, with one link and no rights of the group
// and others, and the path still its inode after the open (no symlink or hard link put there); a new one is
// made 0600. Above MEL_CGI_PAGE_LOG_MAX the file starts over. Under a lock; a failure of any step is silent.
function mel_cgi_page_log($msg)
{
    static $tz = false;
    // php-cgi has no date.timezone.
    if (!$tz)
        $tz = date_default_timezone_set('UTC');
    $f = mel_cgi_run_path(MEL_CGI_PAGE_LOG);
    clearstatcache();
    $ls = @lstat($f);
    if ($ls !== false && ($ls['mode'] & 0170000) !== 0100000)
        return;
    $um = umask(077);
    // 'r+': never makes or cuts a file put there in between.
    $fp = @fopen($f, $ls !== false ? 'r+b' : 'xb');
    umask($um);
    if (!is_resource($fp))
        return;
    clearstatcache();
    $ls = @lstat($f);
    $st = fstat($fp);
    if ($ls !== false && $st !== false && ($ls['mode'] & 0170000) === 0100000 && $ls['ino'] === $st['ino'] &&
        $ls['dev'] === $st['dev'] && $st['nlink'] === 1 && ($st['mode'] & 077) === 0 &&
        (!function_exists('posix_geteuid') || $st['uid'] === posix_geteuid()) && flock($fp, LOCK_EX))
    {
        // The size under the lock: another request may have written.
        $st = fstat($fp);
        if ($st !== false && ($st['size'] <= MEL_CGI_PAGE_LOG_MAX || ftruncate($fp, 0)) && fseek($fp, 0, SEEK_END) === 0)
            fwrite($fp, MEL_CGI_NAME . ' settings: ' . gmdate('H:i:s') . " $msg\n");
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

// A reason for the CGI log and the log of the page (melange_page.log of the
// log download); never a value of the form.
function mel_cgi_log($msg)
{
    file_put_contents('php://stderr', MEL_CGI_NAME . " settings: $msg\n");
    mel_cgi_page_log($msg);
}

function mel_cgi_headers($code, $type)
{
    $reasons = array(303 => 'See Other', 403 => 'Forbidden', 404 => 'Not Found', 405 => 'Method Not Allowed',
        500 => 'Internal Server Error');
    // php-cgi turns it into a first-line "Status:", the only one busybox httpd reads.
    if (isset($reasons[$code]))
        header("HTTP/1.0 $code " . $reasons[$code]);
    header("Content-Type: $type; charset=utf-8");
    header('Cache-Control: no-store');
    // The token is in the URL.
    header('Referrer-Policy: no-referrer');
}

function mel_cgi_send($code, $type, $body)
{
    mel_cgi_headers($code, $type);
    echo $body;
    exit(0);
}

// JSON for the script of the page; never a value of the form (passwords).
function mel_cgi_json($code, $data)
{
    mel_cgi_send($code, 'application/json', json_encode($data));
}

function mel_cgi_forbidden()
{
    mel_cgi_send(403, 'text/plain', "403 Forbidden\n");
}

// Location of a redirect -> the address it points to (relative to $base).
function mel_cgi_location($base, $loc)
{
    if (preg_match('~^[A-Za-z][A-Za-z0-9+.\-]*:~', $loc))
        return $loc;
    preg_match('~^([^:]+:)//([^/]*)~', $base, $m);
    if (substr($loc, 0, 2) === '//')
        return $m[1] . $loc;
    if (substr($loc, 0, 1) === '/')
        return $m[0] . $loc;
    return substr($base, 0, strrpos($base, '/') + 1) . $loc;
}

// The curl options shared by mel_cgi_curl and mel_cgi_speed_get (cgi/lib/speed.php): no redirects, the schemas
// $proto, the timeouts (s), the User-Agent, the headers and the firmware CA bundle (checked unless $no_verify);
// $low: array(bytes per second, s) of the low speed limit or null. -> array of curl options.
function mel_cgi_curl_opts($proto, $connect, $total, $ua, $headers, $no_verify = false, $low = null)
{
    $opt = array(
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => $proto,
        CURLOPT_CONNECTTIMEOUT => $connect,
        CURLOPT_TIMEOUT => $total,
        CURLOPT_USERAGENT => $ua,
        CURLOPT_HTTPHEADER => $headers);
    if ($low !== null)
    {
        $opt[CURLOPT_LOW_SPEED_LIMIT] = $low[0];
        $opt[CURLOPT_LOW_SPEED_TIME] = $low[1];
    }
    return $opt + mel_net_tls($no_verify === true);
}

// The one curl request of the page, no redirects followed: $o - method
// ('GET' by default; POST, PUT), body (of a POST or PUT), headers (the request
// headers), connect, total (timeouts, s; 3 and 8 by default), max (the body
// read at most, MEL_CGI_MAX_BODY by default), ua (User-Agent,
// Melange-Dune/<version> by default), gzip (any Content-Encoding), no_verify
// (false by default; true: the certificate is not checked, mel_net_tls - only
// of a server of "Download to server" with its no_verify) ->
// array(errno: curl errno, 0 also when cut, -1 its options refused; code:
// HTTP code; body; cut: over max (curl 23), the start is there; location:
// Location of the reply; cookies: its Set-Cookie as "a=b; c=d"; error: the
// text of curl; connected: a connection was made).
function mel_cgi_curl($url, $o)
{
    $o += array('method' => 'GET', 'body' => null, 'headers' => array(), 'connect' => 3, 'total' => 8,
        'max' => MEL_CGI_MAX_BODY, 'ua' => 'Melange-Dune/' . MEL_VERSION, 'gzip' => false, 'no_verify' => false);
    $max = $o['max'];
    $body = '';
    $loc = '';
    $cookies = array();
    $opt = array(
        CURLOPT_WRITEFUNCTION => function ($ch, $data) use (&$body, $max)
        {
            // A different length aborts the transfer (curl 23).
            if (strlen($body) + strlen($data) > $max)
                return 0;
            $body .= $data;
            return strlen($data);
        },
        CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$loc, &$cookies)
        {
            if (preg_match('/^Location:\s*(.*?)\s*$/i', $line, $m))
                $loc = $m[1];
            if (preg_match('/^Set-Cookie:\s*([A-Za-z0-9_.\-]+=[\x21\x23-\x2b\x2d-\x3a\x3c-\x5b\x5d-\x7e]*)/i', $line, $m))
                $cookies[] = $m[1];
            return strlen($line);
        }) + mel_cgi_curl_opts(CURLPROTO_HTTP | CURLPROTO_HTTPS, $o['connect'], $o['total'], $o['ua'], $o['headers'],
            $o['no_verify'] === true);
    if ($o['gzip'])
        $opt[CURLOPT_ENCODING] = '';
    if ($o['method'] === 'POST')
        $opt[CURLOPT_POST] = true;
    elseif ($o['method'] !== 'GET')
        $opt[CURLOPT_CUSTOMREQUEST] = $o['method'];
    if ($o['method'] !== 'GET')
        $opt[CURLOPT_POSTFIELDS] = $o['body'];
    $ch = curl_init($url);
    if (!curl_setopt_array($ch, $opt))
    {
        curl_close($ch);
        return array('errno' => -1, 'code' => 0, 'body' => '', 'cut' => false, 'location' => '', 'cookies' => '',
            'error' => 'curl options refused', 'connected' => false);
    }
    $ok = curl_exec($ch);
    $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    // 0 until the TCP connection is made (PHP 5.3 has no CURLINFO_PRIMARY_IP).
    $connected = curl_getinfo($ch, CURLINFO_CONNECT_TIME) > 0;
    curl_close($ch);
    $cut = $ok === false && $errno === 23;
    return array('errno' => $ok === false && !$cut ? $errno : 0, 'code' => $code, 'body' => $body, 'cut' => $cut,
        'location' => $loc, 'cookies' => implode('; ', $cookies), 'error' => $error, 'connected' => $connected);
}

// One request of the checks of a server, a key, JacRed: POST of $fields
// (null: GET) with the cookies $cookie (or the request headers $headers
// instead), the body up to $max -> the reply of mel_cgi_curl. 3 s to connect,
// 8 s in all. $no_verify: no_verify of mel_cgi_curl - of the check of
// qBittorrent alone (mel_cgi_qbt_check), a key or JacRed never.
function mel_cgi_srv_req($url, $fields, $cookie, $headers = null, $max = MEL_CGI_MAX_BODY, $no_verify = false)
{
    // As mel_http_post of the plugin: no Referer or Origin, no Expect.
    return mel_cgi_curl($url, array(
        'method' => is_array($fields) ? 'POST' : 'GET',
        'body' => is_array($fields) ? http_build_query($fields, '', '&') : null,
        'headers' => is_array($headers) ? $headers : ($cookie !== '' ? array('Expect:', "Cookie: $cookie") : array('Expect:')),
        'connect' => 3,
        'total' => 8,
        'max' => $max,
        'ua' => 'Melange-Dune/' . MEL_VERSION,
        'no_verify' => $no_verify));
}

// $what: the service at the address for "connection refused", '' for a client.
function mel_cgi_srv_net($errno, $what = '')
{
    if ($errno === 7)
        return sprintf(mel_cgi_l('Нет связи: соединение отклонено — %s по этому адресу не запущен?',
            'No connection: refused - is %s running at this address?'), $what !== '' ? $what : mel_cgi_l('клиент', 'the client'));
    if ($errno === 28)
        return mel_cgi_l('Нет связи: сервер не ответил вовремя', 'No connection: the server did not answer in time');
    if ($errno === 6)
        return mel_cgi_l('Нет связи: имя сервера не найдено', 'No connection: the server name was not found');
    return $errno === -1 ? mel_cgi_l('Нет связи (curl не настроен)', 'No connection (curl not set up)') :
        mel_cgi_l('Нет связи', 'No connection') . " (curl $errno)";
}

// post_max_size of php.ini in bytes ("8K").
function mel_cgi_post_max()
{
    $v = trim((string) ini_get('post_max_size'));
    $n = intval($v);
    $u = strtoupper(substr($v, -1));
    return $u === 'K' ? $n * 1024 : ($u === 'M' ? $n * 1048576 : ($u === 'G' ? $n * 1073741824 : $n));
}
