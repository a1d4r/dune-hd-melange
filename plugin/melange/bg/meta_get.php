<?php
// The meta of the title under the focus of the search screen in a process of its own: php-cgi of the firmware
// (`php-cgi -q -c bg bg/meta_get.php`), started by php_server (mel_srch_meta_start, search_meta.php) with the request in
// the environment (MEL_BG_URL, MEL_BG_CONNECT, MEL_BG_TOTAL, MEL_BG_MAX: as mel_cat_req; MEL_BG_NODES: the objects and
// lists of a reply decoded at most, MEL_CAT_MAX_NODES) and the file of its reply (MEL_BG_RES, in tmp_dir; MEL_BG_NICE 1:
// nice in the command): one GET, mel_net_get_reply of net.php. The meta of a series may take megabytes, its episodes
// (videos) nearly all of them: they are dropped here, php_server gets the short rest. The body written: {"meta": {...}},
// {"meta":null} (MEL_SRCH_META_NONE) for a null or an empty meta (the server does not know the title), '' for a reply
// not of this form or not of status 200. No DuneSystem, no hd_print, no log here: php_server logs the reply it takes.

$mel_dir = dirname(dirname(__FILE__));
require $mel_dir . '/common.php';
require $mel_dir . '/net.php';
// No nice in the command (MEL_BG_NICE not 1, mel_srch_meta_start): lowered here, as nice -n 19 (as bg/lib_map.php).
if (getenv('MEL_BG_NICE') !== '1' && function_exists('proc_nice'))
    proc_nice(19);
$r = mel_net_get_reply(strval(getenv('MEL_BG_URL')), floatval(getenv('MEL_BG_CONNECT')),
    floatval(getenv('MEL_BG_TOTAL')), intval(getenv('MEL_BG_MAX')));
$body = $r[1];
$r[1] = '';
if ($r[0] === 200 && $r[2] === '' &&
    substr_count($body, '{') + substr_count($body, '[') <= intval(getenv('MEL_BG_NODES')))
{
    $j = json_decode($body, true);
    if (is_array($j) && array_key_exists('meta', $j) && ($j['meta'] === null || is_array($j['meta'])))
    {
        unset($j['meta']['videos']);
        $r[1] = strval(json_encode(array('meta' => $j['meta'] ? $j['meta'] : null)));
    }
}
exit(mel_net_put_file($r, strval(getenv('MEL_BG_RES'))) ? 0 : 1);
