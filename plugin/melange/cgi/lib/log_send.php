<?php
// The settings page (cgi/settings.php): POST a=log_send - the log of the download (mel_cgi_log_write of log.php)
// gzipped and sent to the log box of Melange as a raw body, the code of the log given back. The same for the
// phone and the plugin (it calls this action of its own CGI on 127.0.0.1).

if (!defined('MEL_CGI_LOG_SEND_URL'))
    define('MEL_CGI_LOG_SEND_URL', 'https://melange-logs.kompotik.com/v1/logs');
// The gzipped log at most: the limit of the server.
define('MEL_CGI_LOG_SEND_MAX', 3145728);

// "Что случилось" of the form: control chars to spaces, trimmed, at most 500 chars; not UTF-8 -> ''.
function mel_cgi_log_send_what($s)
{
    if (!preg_match('//u', $s))
        return '';
    $s = trim((string) preg_replace('~[\x00-\x1F\x7F\x{80}-\x{9F}]~u', ' ', $s));
    return mb_substr($s, 0, 500, 'UTF-8');
}

// The text of an error for the phone and the Dune; $status - the HTTP code of the server (server).
function mel_cgi_log_send_msg($err, $status)
{
    if ($err === 'net')
        return mel_cgi_l('Нет связи с сервером Melange. Проверьте интернет и попробуйте ещё раз.',
            'No connection to the Melange server. Check your internet connection and try again.');
    if ($err === 'tls')
        return mel_cgi_l('Не удалось проверить сертификат сервера. Проверьте дату и время на Дюне.',
            'Could not check the server certificate. Check the date and time on the Dune.');
    if ($err === 'limit')
        return mel_cgi_l('Лог уже отправляли несколько раз. Попробуйте позже.',
            'The log has already been sent several times. Try again later.');
    if ($err === 'big')
        return mel_cgi_l('Лог слишком большой для отправки. Скачайте его на странице настроек.',
            'The log is too big to send. Download it on the settings page.');
    if ($err === 'build')
        return mel_cgi_l('Не удалось собрать лог.', 'Could not build the log.');
    return sprintf(mel_cgi_l('Сервер Melange не принял лог (HTTP %d). Попробуйте позже.',
        'The Melange server did not accept the log (HTTP %d). Try again later.'), $status);
}

// The reply of mel_cgi_curl -> array(code, days) of a log taken, else the error: limit (429), big (413) - whatever
// the curl error (Caddy replies 413 in the middle of the upload and closes the connection: curl 55, 56), tls (curl
// 35, 51, 58, 60), net (no reply), server (any other status, a reply not of the box, a code of another form).
function mel_cgi_log_send_reply($r)
{
    if ($r['code'] === 429)
        return 'limit';
    if ($r['code'] === 413)
        return 'big';
    if (in_array($r['errno'], array(35, 51, 58, 60), true))
        return 'tls';
    if ($r['errno'] !== 0 || $r['code'] === 0)
        return 'net';
    $j = $r['code'] === 201 && !$r['cut'] ? json_decode($r['body'], true) : null;
    if (!is_array($j) || !isset($j['code']) || !is_string($j['code']) ||
        !preg_match('~^[2-9A-HJ-NP-Z]{4}-[2-9A-HJ-NP-Z]{2}$~D', $j['code']))
        return 'server';
    return array($j['code'], isset($j['days']) && is_int($j['days']) && $j['days'] > 0 ? $j['days'] : 0);
}

// The log built, gzipped and sent ($what: "Что случилось" as mel_cgi_log_send_what gives it, '' - none; $from: dune
// or phone) -> array(ok: true, code, days) | array(ok: false, err: net|tls|limit|big|server|build, status: the HTTP
// code of the server or 0, msg). A line of the log of the page, never $what.
function mel_cgi_log_send($dir, $what, $from)
{
    $t0 = microtime(true);
    // In memory up to 16 MB (the log is at most about 7.3 MB), past it a temp file: there may be none on the Dune.
    $fp = @fopen('php://temp/maxmemory:16777216', 'w+b');
    if ($fp)
        mel_cgi_log_write($dir, $fp);
    $log = $fp && rewind($fp) ? stream_get_contents($fp) : false;
    if ($fp)
        fclose($fp);
    $gz = is_string($log) ? gzencode($log, 6) : false;
    $line = "log_send: from $from, ";
    if (!is_string($gz))
    {
        mel_cgi_log($line . 'build');
        return array('ok' => false, 'err' => 'build', 'status' => 0, 'msg' => mel_cgi_log_send_msg('build', 0));
    }
    $line .= sprintf('built %d bytes in %d ms, gz %d, ', strlen($log), (microtime(true) - $t0) * 1000, strlen($gz));
    if (strlen($gz) > MEL_CGI_LOG_SEND_MAX)
    {
        mel_cgi_log($line . 'big');
        return array('ok' => false, 'err' => 'big', 'status' => 0, 'msg' => mel_cgi_log_send_msg('big', 0));
    }
    $t = mel_versions_text();
    $h = array('Content-Type: application/gzip', 'Expect:', 'X-Melange-Version: ' . MEL_VERSION);
    foreach (array('Model' => 'product', 'Firmware' => 'firmware_version') as $k => $f)
    {
        $v = mel_versions_field($t, $f);
        if ($v !== '')
            $h[] = "X-Melange-$k: $v";
    }
    $h[] = "X-Melange-From: $from";
    if ($what !== '')
        $h[] = 'X-Melange-What: ' . rawurlencode($what);
    $t1 = microtime(true);
    // A raw body, not multipart: a field of CURLOPT_POSTFIELDS as an array that starts with "@" is a file to curl of
    // PHP 5.3, and this runs as root.
    $r = mel_cgi_curl(MEL_CGI_LOG_SEND_URL, array('method' => 'POST', 'body' => $gz, 'headers' => $h,
        'connect' => 10, 'total' => 60, 'max' => 4096));
    $got = mel_cgi_log_send_reply($r);
    $line .= sprintf('HTTP %d in %d ms, ', $r['code'], (microtime(true) - $t1) * 1000);
    if (is_array($got))
    {
        mel_cgi_log($line . $got[0]);
        return array('ok' => true, 'code' => $got[0], 'days' => $got[1]);
    }
    $st = $got === 'net' || $got === 'tls' ? 0 : $r['code'];
    mel_cgi_log($line . $got . ($r['errno'] !== 0 ? " (curl {$r['errno']})" : ''));
    return array('ok' => false, 'err' => $got, 'status' => $st, 'msg' => mel_cgi_log_send_msg($got, $st));
}

// POST a=log_send&ajax=1 (what: "Что случилось", from: dune | phone) -> JSON of mel_cgi_log_send.
function mel_cgi_log_send_post($dir)
{
    $from = mel_cgi_param($_POST, 'from') === 'dune' ? 'dune' : 'phone';
    mel_cgi_json(200, mel_cgi_log_send($dir, mel_cgi_log_send_what(mel_cgi_param($_POST, 'what')), $from));
}
