<?php
// The next page of the wall of «Что посмотреть» in a process of its own: php-cgi of the firmware
// (`php-cgi -q -c bg bg/pick_get.php`), started by php_server (mel_pick_bg_start, pick.php) with the request in the
// environment (MEL_BG_URL, MEL_BG_CONNECT, MEL_BG_TOTAL, MEL_BG_MAX: as mel_cat_req) and the file of its reply
// (MEL_BG_RES, in tmp_dir; MEL_BG_NICE 1: nice in the command): one GET, mel_net_get_file of net.php. No DuneSystem,
// no hd_print, no log here: php_server logs the reply it takes.

$mel_dir = dirname(dirname(__FILE__));
require $mel_dir . '/common.php';
require $mel_dir . '/net.php';
// No nice in the command (MEL_BG_NICE not 1, mel_pick_bg_start): lowered here, as nice -n 19 (as bg/lib_map.php).
if (getenv('MEL_BG_NICE') !== '1' && function_exists('proc_nice'))
    proc_nice(19);
exit(mel_net_get_file(strval(getenv('MEL_BG_URL')), floatval(getenv('MEL_BG_CONNECT')),
    floatval(getenv('MEL_BG_TOTAL')), intval(getenv('MEL_BG_MAX')), strval(getenv('MEL_BG_RES'))) ? 0 : 1);
