<?php
// The first pages of the search of Melange (bg/search_get.php) in a process of its own: php-cgi of the firmware
// (`php-cgi -q -c bg bg/search_get.php`), started by php_server (mel_srch_bg_start, search_bg.php) with the two URLs
// of the first pages (MEL_BG_URL_MOVIE, MEL_BG_URL_SERIES) and the rest of the request in the environment (not in
// argv: the query is in the URLs), the file of the reply MEL_BG_RES (tmp_dir; MEL_BG_NICE 1: nice in the command):
// both GETs at once by curl_multi with the options of net.php (CA bundle, SSL, timeouts; the body by WRITEFUNCTION:
// r25 has no curl_multi_getcontent), one by one if curl_multi is not there. The reply: the line of JSON {v 1, movie:
// {code, err, connected, s, len}, series: {...}} and the bodies (len bytes each), written to .part and renamed. No
// DuneSystem, no hd_print, no log here: php_server logs the reply it takes.

$mel_dir = dirname(dirname(__FILE__));
require $mel_dir . '/common.php';
require $mel_dir . '/net.php';
// No nice in the command (MEL_BG_NICE not 1, mel_srch_bg_start): lowered here, as nice -n 19 (as bg/lib_map.php).
if (getenv('MEL_BG_NICE') !== '1' && function_exists('proc_nice'))
    proc_nice(19);
$urls = array('movie' => strval(getenv('MEL_BG_URL_MOVIE')), 'series' => strval(getenv('MEL_BG_URL_SERIES')));
$file = strval(getenv('MEL_BG_RES'));
if ($urls['movie'] === '' || $urls['series'] === '' || $file === '')
    exit(1);
$connect = floatval(getenv('MEL_BG_CONNECT'));
$total = floatval(getenv('MEL_BG_TOTAL'));
$max = intval(getenv('MEL_BG_MAX'));
$sinks = array();
$reqs = array();
foreach ($urls as $type => $url)
{
    $sinks[$type] = new MelHttpSink($max);
    $reqs[$type] = array($url, mel_http_opts($connect, $total, $sinks[$type]), $total);
}
$why = '';
$res = mel_net_multi($reqs, $why);
$out = array();
if ($res !== null)
{
    foreach ($urls as $type => $url)
    {
        $x = $res[$type];
        $r = mel_http_reply_of(intval($x['code']), (bool) $x['connected'], strval($x['err']), $sinks[$type]);
        $out[$type] = array('code' => $r[0], 'err' => $r[2], 'connected' => $r[3], 's' => round(floatval($x['t']), 3),
            'body' => $r[1]);
    }
}
else
{
    // No curl_multi or it failed: one by one (as mel_http_get of main.php, whose functions are not here).
    foreach ($urls as $type => $url)
    {
        $t = microtime(true);
        $sink = $sinks[$type];
        $ch = curl_init($url);
        if (!curl_setopt_array($ch, mel_http_opts($connect, $total, $sink)))
            $fail = 'curl options refused';
        else
            $fail = curl_exec($ch) === false ? 'curl ' . curl_errno($ch) . ': ' . curl_error($ch) : '';
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $connected = curl_getinfo($ch, CURLINFO_CONNECT_TIME) > 0;
        curl_close($ch);
        $r = mel_http_reply_of($code, $connected, $fail, $sink);
        $out[$type] = array('code' => $r[0], 'err' => $r[2], 'connected' => $r[3],
            's' => round(microtime(true) - $t, 3), 'body' => $r[1]);
    }
}
$h = array('v' => 1);
$bodies = '';
foreach (array('movie', 'series') as $type)
{
    $body = strval($out[$type]['body']);
    $h[$type] = array('code' => intval($out[$type]['code']), 'err' => strval($out[$type]['err']),
        'connected' => (bool) $out[$type]['connected'], 's' => floatval($out[$type]['s']), 'len' => strlen($body));
    $bodies .= $body;
}
$head = json_encode($h);
if (!is_string($head))
    exit(1);
$data = $head . "\n" . $bodies;
$ok = @file_put_contents("$file.part", $data) === strlen($data) && rename("$file.part", $file);
if (!$ok && is_file("$file.part"))
    unlink("$file.part");
exit($ok ? 0 : 1);
