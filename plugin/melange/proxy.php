<?php
// The local https -> http proxy of the player (a probe): the built-in player of the Realtek RTD1619 boxes (Real Vision
// 4K and others, Android 9) plays http files but not https ones, and Debrid redirects http to https. mel_play gives the
// player http://127.0.0.1:MEL_PX_PORT/s/<id>/<name> in place of the https link of the CDN of Debrid; the link is in the
// id file <tmp_dir>/px/<id> (0600), never in the address or a log. The proxy is bin/mel_proxy of the zip (Go, armv7;
// its source: tools/mel-proxy of the repository), copied to <tmp_dir>/px (the +x of a zip is lost; /tmp is not noexec)
// and started by exec in the background, as the pass of links_bg.php; it exits by itself after MEL_PX_IDLE with no
// request. Anything failed (no binary, chmod, exec, no answer to /ping): a line of the log, the link as it is (with
// MEL_PX_EXO on rtd1619 in any mode but "off": a bare https link does not play there); a start with no answer is not
// tried again for MEL_PX_FAIL_S.
// The mode: "https_proxy" of settings.json (no field on the settings page) - "auto" (the default): "on" on a firmware
// of rtd1619 (MEL_PX_PLATFORM), else "off"; "exo": the link as it is with MEL_PX_EXO (ExoPlayer, as Dune HD advise for
// Realtek, 09.12.2026), no proxy; "on": through the proxy; "off": the link as it is. Needs main.php (mel_log,
// mel_write_file, mel_data_dir, mel_tr, mel_ask), links_bg.php (MEL_PG_BG_BIN: timeout), view_setup.php
// (mel_setup_rand_hex), card_trailer.php (mel_ct_clip).

// The port of the proxy on 127.0.0.1. Tests may define it first.
if (!defined('MEL_PX_PORT'))
    define('MEL_PX_PORT', 8977);
// The platform of the firmware, FS_PREFIX in front: "rtd1619_android9" on tv175u/y/j (s905x3_android9, generic on others).
if (!defined('MEL_PX_PLATFORM'))
    define('MEL_PX_PLATFORM', '/firmware/config/android_platform.txt');
// The binary in the zip and in <tmp_dir>/px; the folder of the id files and the log of the proxy there.
define('MEL_PX_BIN', 'mel_proxy');
define('MEL_PX_DIR', 'px');
define('MEL_PX_LOG', 'proxy.log');
// The log of the proxy over this many bytes: moved to proxy.log.old at its next start.
define('MEL_PX_LOG_MAX', 1048576);
// The proxy exits after this long with no request (3 h: a long pause in the player); killed past MEL_PX_KILL_S
// from its start anyway (timeout of the command): set at the start only, "Смотреть" with the proxy alive does not move
// it, the next "Смотреть" after the kill starts it again (mel_px_ensure).
define('MEL_PX_IDLE', '3h');
define('MEL_PX_KILL_S', 86400);
// Ms to wait for the answer of a proxy just started.
define('MEL_PX_START_MS', 2000);
// A start with no answer: its why in this file of the folder of the proxy (tmpfs: gone at a reboot), no new start for
// MEL_PX_FAIL_S s after it.
define('MEL_PX_FAILED', 'start.failed');
define('MEL_PX_FAIL_S', 600);
// The hosts of the links played through the proxy (and their subdomains): Real-Debrid and TorBox.
define('MEL_PX_HOSTS', 'real-debrid.com,tb-cdn.st,torbox.app');
// The id files older than this many s go when a new one is written.
define('MEL_PX_ID_TTL', 86400);
// "Проверка прокси": a public https file (30 MB) read whole by the selftest of each TLS mode (at most MEL_PX_TEST_S
// s each, killed 3 s later: handle_user_input has 60 s), then played through the proxy (its host in -allow of the
// proxy).
define('MEL_PX_TEST_HOST', 'test-videos.co.uk');
define('MEL_PX_TEST_URL', 'https://test-videos.co.uk/vids/bigbuckbunny/mkv/1080/Big_Buck_Bunny_1080_10s_30MB.mkv');
define('MEL_PX_TEST_S', 12);
// Ms for the check of a link through the proxy before the player (mel_px_check_link). Tests may define it first.
if (!defined('MEL_PX_CHECK_MS'))
    define('MEL_PX_CHECK_MS', 3000);
// The suffix of the URL for the player that has it play the file by ExoPlayer (engine:1; engine:2 - VLC).
define('MEL_PX_EXO', '|||dune_params|||engine:1');

// The folder of the proxy in tmp_dir, made 0700; '' none.
/**
 * @return string
 */
function mel_px_tmp()
{
    $tmp = isset(DuneSystem::$properties['tmp_dir_path']) ? rtrim(strval(DuneSystem::$properties['tmp_dir_path']), '/') : '';
    if ($tmp === '')
        return '';
    $d = "$tmp/" . MEL_PX_DIR;
    return is_dir($d) || @mkdir($d, 0700, true) ? $d : '';
}

// The first line of the platform file of the firmware, '' none.
/**
 * @return string
 */
function mel_px_platform()
{
    $f = getenv('FS_PREFIX') . MEL_PX_PLATFORM;
    clearstatcache();
    $t = !is_link($f) && is_file($f) ? strval(@file_get_contents($f, false, null, 0, 256)) : '';
    $l = explode("\n", $t);
    return trim($l[0]);
}

// "https_proxy" of settings.json: on, exo, off or auto (none, another value).
/**
 * @return string
 */
function mel_px_setting()
{
    $f = mel_data_dir() . '/' . MEL_SETTINGS_FILE;
    clearstatcache();
    $j = !is_link($f) && is_file($f) ? json_decode(strval(@file_get_contents($f, false, null, 0, MEL_SETTINGS_MAX)), true) :
        null;
    $v = is_array($j) && isset($j['https_proxy']) ? $j['https_proxy'] : '';
    return in_array($v, array('on', 'exo', 'off'), true) ? $v : 'auto';
}

// The firmware is of rtd1619 (the Realtek boxes).
/**
 * @return bool
 */
function mel_px_rtd()
{
    return strpos(mel_px_platform(), 'rtd1619') === 0;
}

// The mode for the links of Debrid: "on" (the proxy), "exo" (ExoPlayer) or "off"; "auto" - "on" on a firmware of
// rtd1619, else "off".
/**
 * @return string
 */
function mel_px_mode()
{
    $s = mel_px_setting();
    if ($s !== 'auto')
        return $s;
    return mel_px_rtd() ? 'on' : 'off';
}

// $url played not through the proxy: with MEL_PX_EXO on rtd1619 when https_proxy is not "off" and $url is https (an
// http one too with $http: it may redirect to https) - a bare https link stands there, ExoPlayer plays it; else as it is.
/**
 * @param string $url
 * @param bool $http
 * @return string
 */
function mel_px_direct($url, $http = false)
{
    return preg_match($http ? '~^https?://~i' : '~^https://~i', $url) && mel_px_rtd() && mel_px_setting() !== 'off' ?
        $url . MEL_PX_EXO : $url;
}

// $url of host $host played not through the proxy, as it failed ($why): mel_px_direct (with $http), said in the log.
/**
 * @param string $url
 * @param string $host
 * @param string $why
 * @param bool $http
 * @return string
 */
function mel_px_fallback($url, $host, $why, $http = false)
{
    $d = mel_px_direct($url, $http);
    mel_log("proxy: $why; $host played " . ($d !== $url ? 'with engine:1' : 'directly'));
    return $d;
}

// $url of a row its precheck unclear ($why; no redirect to the CDN seen, the link of AIOStreams): on rtd1619 an https
// one with MEL_PX_EXO (its host is no host of the proxy), an http one too unless the precheck got a 2xx (no answer or a
// 3xx: it may redirect to https of Debrid; a 2xx is the body of the host itself, plain http the player of Realtek
// plays), said in the log (mel_px_fallback); else as it is.
/**
 * @param string $url
 * @param string $why
 * @return string
 */
function mel_px_unclear($url, $why)
{
    $http = strncmp($why, 'HTTP 2', 6) !== 0;
    return mel_px_direct($url, $http) === $url ? $url :
        mel_px_fallback($url, strval(parse_url($url, PHP_URL_HOST)), "precheck unclear ($why)", $http);
}

// $url: https, no user or password, its host one of $hosts (a list of MEL_PX_HOSTS) or a subdomain of one.
/**
 * @param string $url
 * @param string $hosts
 * @return bool
 */
function mel_px_host_ok($url, $hosts)
{
    if (!preg_match('~^https://([A-Za-z0-9.-]+)(?::[0-9]+)?(?:[/?#]|\z)~', $url, $m))
        return false;
    $h = strtolower(rtrim($m[1], '.'));
    foreach (explode(',', $hosts) as $d)
    {
        if ($h === $d || substr($h, -strlen($d) - 1) === ".$d")
            return true;
    }
    return false;
}

// The binary of the zip copied to the folder of the proxy (again when its size or time differs), chmod 0755 ->
// its path; '' and $why on failure.
/**
 * @param string $why
 * @param-out string $why
 * @return string
 */
function mel_px_install(&$why)
{
    $why = '';
    $inst = isset(DuneSystem::$properties['install_dir_path']) ?
        rtrim(strval(DuneSystem::$properties['install_dir_path']), '/') : '';
    $src = "$inst/bin/" . MEL_PX_BIN;
    $d = mel_px_tmp();
    clearstatcache();
    if ($inst === '' || !is_file($src))
        $why = 'no binary in the zip';
    else if ($d === '')
        $why = 'no tmp_dir';
    if ($why !== '')
        return '';
    $dst = "$d/" . MEL_PX_BIN;
    if (!is_file($dst) || filesize($dst) !== filesize($src) || filemtime($dst) < filemtime($src))
    {
        // A new file renamed over it: a running proxy keeps the old one.
        $tmp = "$dst." . getmypid() . '.tmp';
        if (!@copy($src, $tmp) || !@rename($tmp, $dst))
        {
            if (is_file($tmp))
                @unlink($tmp);
            $why = 'copy to tmp_dir failed';
            return '';
        }
    }
    if (!@chmod($dst, 0755))
    {
        $why = 'chmod failed';
        return '';
    }
    return $dst;
}

// An error handler that drops the error (mel_px_ping).
/**
 * @return bool
 */
function mel_px_quiet()
{
    return true;
}

// Does the proxy answer /ping on 127.0.0.1:MEL_PX_PORT.
/**
 * @return bool
 */
function mel_px_ping()
{
    // A refused connection (no proxy yet) is no warning of the log.
    set_error_handler('mel_px_quiet');
    $fp = fsockopen('127.0.0.1', MEL_PX_PORT, $no, $err, 0.3);
    restore_error_handler();
    if (!$fp)
        return false;
    stream_set_timeout($fp, 1);
    fwrite($fp, "GET /ping HTTP/1.0\r\nHost: 127.0.0.1\r\n\r\n");
    $r = strval(stream_get_contents($fp, 1024));
    fclose($fp);
    return strpos($r, 'mel_proxy ok') !== false;
}

// An IPv4 address, else ''.
/**
 * @param string $ip
 * @return string
 */
function mel_px_ip($ip)
{
    $ip = trim($ip);
    return preg_match('~^(?:(?:25[0-5]|2[0-4][0-9]|1?[0-9]?[0-9])\.){3}(?:25[0-5]|2[0-4][0-9]|1?[0-9]?[0-9])\z~', $ip) ? $ip : '';
}

// The DNS server of the box for the resolver of Go (Android has no /etc/resolv.conf): net.dns1, else net.dns2 ->
// "ip:53", '' none.
/**
 * @return string
 */
function mel_px_dns()
{
    $out = array();
    @exec('getprop net.dns1 2>/dev/null; getprop net.dns2 2>/dev/null', $out);
    foreach ($out as $l)
    {
        if (mel_px_ip($l) !== '')
            return mel_px_ip($l) . ':53';
    }
    return '';
}

// The IP of $host by the resolver of the box (bionic), '' none.
/**
 * @param string $host
 * @return string
 */
function mel_px_resolve($host)
{
    return mel_px_ip(strval(@gethostbyname($host)));
}

// The environment of the commands of the proxy: its binary $bin, the folder of the id files, its log, the CA bundle
// of the firmware (FS_PREFIX in front: a process of its own has no mapping of the paths of PHP).
/**
 * @param string $bin
 * @return void
 */
function mel_px_env($bin)
{
    putenv('MEL_PX_BIN=' . $bin);
    putenv('MEL_PX_DIR=' . dirname($bin));
    putenv('MEL_PX_OUT=' . dirname($bin) . '/' . MEL_PX_LOG);
    putenv('MEL_PX_CA=' . getenv('FS_PREFIX') . MEL_CA_BUNDLE);
}

// "timeout -s KILL $s " of the firmware, '' none.
/**
 * @param int $s
 * @return string
 */
function mel_px_timeout($s)
{
    $t = MEL_PG_BG_BIN . '/timeout';
    return is_file($t) ? "$t -s KILL $s " : '';
}

// The command that starts the proxy (mel_px_env first), $dns "ip:53" or '': its output to its log, stdin, stdout
// and stderr redirected, one '&' - exec does not wait (as mel_pg_bg_cmd).
/**
 * @param string $dns
 * @return string
 */
function mel_px_cmd($dns)
{
    return 'X=Y SSL_CERT_FILE="$MEL_PX_CA" ' . mel_px_timeout(MEL_PX_KILL_S) . '"$MEL_PX_BIN" -l 127.0.0.1:' . MEL_PX_PORT .
        ' -dir "$MEL_PX_DIR" -idle ' . MEL_PX_IDLE . ' -allow ' . MEL_PX_HOSTS . ',' . MEL_PX_TEST_HOST .
        ($dns !== '' ? " -dns $dns" : '') . ' >>"$MEL_PX_OUT" 2>&1 </dev/null &';
}

// The proxy started (the binary installed, its log moved aside over MEL_PX_LOG_MAX), waited for its /ping up to
// MEL_PX_START_MS -> it answers; $why when not. No answer: remembered in MEL_PX_FAILED, no start for MEL_PX_FAIL_S
// (with $retry started anyway: "Проверка прокси").
/**
 * @param string $why
 * @param-out string $why
 * @param bool $retry
 * @return bool
 */
function mel_px_start(&$why, $retry = false)
{
    $t = microtime(true);
    $d = mel_px_tmp();
    $mark = $d !== '' ? "$d/" . MEL_PX_FAILED : '';
    clearstatcache();
    $ago = $mark !== '' && !is_link($mark) && is_file($mark) ? time() - intval(filemtime($mark)) : -1;
    if (!$retry && $ago >= 0 && $ago < MEL_PX_FAIL_S)
    {
        $why = "start failed $ago s ago (" . trim(strval(@file_get_contents($mark, false, null, 0, 300))) .
            '), next try in ' . (MEL_PX_FAIL_S - $ago) . ' s';
        return false;
    }
    $bin = mel_px_install($why);
    if ($bin === '')
        return false;
    $off = array_map('trim', explode(',', strval(ini_get('disable_functions'))));
    if (!function_exists('exec') || in_array('exec', $off, true))
    {
        $why = 'no exec';
        return false;
    }
    $log = dirname($bin) . '/' . MEL_PX_LOG;
    if (is_file($log) && filesize($log) > MEL_PX_LOG_MAX)
        @rename($log, "$log.old");
    $dns = mel_px_dns();
    mel_px_env($bin);
    $out = array();
    $rc = -1;
    @exec(mel_px_cmd($dns), $out, $rc);
    do
    {
        usleep(50000);
        if (mel_px_ping())
        {
            mel_log(sprintf('proxy: started in %d ms, dns %s', (microtime(true) - $t) * 1000, $dns !== '' ? $dns : 'none'));
            if ($ago >= 0)
                @unlink($mark);
            return true;
        }
    }
    while ((microtime(true) - $t) * 1000 < MEL_PX_START_MS);
    $why = 'no answer in ' . MEL_PX_START_MS . " ms after exec (rc $rc), see " . MEL_PX_LOG;
    if ($mark !== '')
        mel_write_file($mark, $why, 0600);
    return false;
}

// The proxy answers: it did, or it is started now (mel_px_start, $retry to it).
/**
 * @param string $why
 * @param-out string $why
 * @param bool $retry
 * @return bool
 */
function mel_px_ensure(&$why, $retry = false)
{
    $why = '';
    return mel_px_ping() || mel_px_start($why, $retry);
}

// The id file of $url (its first line; the second - the IP of its host by the resolver of the box, for the proxy to
// dial; none - the resolver of the proxy) -> the id; '' and $why on failure. The id files older than MEL_PX_ID_TTL go.
/**
 * @param string $url
 * @param string $why
 * @param-out string $why
 * @return string
 */
function mel_px_link($url, &$why)
{
    $why = '';
    $d = mel_px_tmp();
    $id = mel_setup_rand_hex();
    if ($d === '' || $id === '')
    {
        $why = $d === '' ? 'no tmp_dir' : 'no random bytes';
        return '';
    }
    foreach ((array) glob("$d/*") as $f)
    {
        if (is_string($f) && preg_match('~/[0-9a-f]{32}\z~', $f) && filemtime($f) < time() - MEL_PX_ID_TTL)
            @unlink($f);
    }
    $ip = preg_match('~^https://([A-Za-z0-9.-]+)~', $url, $m) ? mel_px_resolve($m[1]) : '';
    if (!mel_write_file("$d/$id", "$url\n$ip\n", 0600))
    {
        $why = 'id file not written';
        return '';
    }
    return $id;
}

// The address of id $id of $url for the player: the name of the file of its path (the player may look at the
// extension), "video.mkv" when it has none.
/**
 * @param string $id
 * @param string $url
 * @return string
 */
function mel_px_local($id, $url)
{
    $path = strval(parse_url($url, PHP_URL_PATH));
    $name = basename(rawurldecode($path));
    if (!preg_match('~^[^/\\\\\x00-\x1f]{1,150}\.[A-Za-z0-9]{2,4}\z~', $name))
        $name = 'video.mkv';
    return 'http://127.0.0.1:' . MEL_PX_PORT . "/s/$id/" . rawurlencode($name);
}

// The check of $local, the address of the proxy (mel_px_local), before the player: a GET "bytes=0-" the way the
// player asks (the proxy -> the CDN), only its status line read, at most MEL_PX_CHECK_MS. The proxy sends its headers
// with the first byte of the file, and the session of read-ahead it opens from the start of the file is there for the
// first request of the player. -> '' for 200 or 206, else why not.
/**
 * @param string $local
 * @return string
 */
function mel_px_check_link($local)
{
    $t = microtime(true);
    set_error_handler('mel_px_quiet');
    $fp = fsockopen('127.0.0.1', MEL_PX_PORT, $no, $err, 0.3);
    restore_error_handler();
    if (!$fp)
        return 'no connection';
    $path = strval(parse_url($local, PHP_URL_PATH));
    fwrite($fp, "GET $path HTTP/1.1\r\nHost: 127.0.0.1:" . MEL_PX_PORT . "\r\nRange: bytes=0-\r\nConnection: close\r\n\r\n");
    $left = max(MEL_PX_CHECK_MS / 1000 - (microtime(true) - $t), 0.001);
    stream_set_timeout($fp, (int) $left, (int) (($left - floor($left)) * 1000000));
    $line = fgets($fp, 256);
    $meta = stream_get_meta_data($fp);
    fclose($fp);
    if (is_string($line) && preg_match('~^HTTP/1\.[01] ([0-9]{3})~', $line, $m))
        return $m[1] === '200' || $m[1] === '206' ? '' : "HTTP {$m[1]}";
    return !empty($meta['timed_out']) ? 'no answer in ' . MEL_PX_CHECK_MS . ' ms' : 'closed with no answer';
}

// The URL of the player for the file $url of the CDN of Debrid (mel_play), its host of MEL_PX_HOSTS: by mel_px_mode,
// $url with MEL_PX_EXO ("exo"), through the proxy ("on"; anything failed, the check of the link through it too -
// mel_px_fallback), $url ("off"). Another host: mel_px_direct. The markers, the history and the log
// have $url itself.
/**
 * @param string $url
 * @return string
 */
function mel_px_play_url($url)
{
    $host = strval(parse_url($url, PHP_URL_HOST));
    if (!mel_px_host_ok($url, MEL_PX_HOSTS))
    {
        $d = mel_px_direct($url);
        if ($d !== $url)
            mel_log("exo: play with engine:1, host $host (not a host of the proxy)");
        return $d;
    }
    $mode = mel_px_mode();
    if ($mode === 'exo')
        mel_log("exo: play with engine:1, host $host");
    if ($mode !== 'on')
        return $mode === 'exo' ? $url . MEL_PX_EXO : $url;
    $why = '';
    $id = mel_px_ensure($why) ? mel_px_link($url, $why) : '';
    if ($id === '')
        return mel_px_fallback($url, $host, $why);
    $local = mel_px_local($id, $url);
    $t = microtime(true);
    $bad = mel_px_check_link($local);
    $ms = (int) round((microtime(true) - $t) * 1000);
    if ($bad !== '')
        return mel_px_fallback($url, $host, "link check failed ($bad, $ms ms)");
    mel_log("proxy: link check ok in $ms ms");
    mel_log('proxy: play via 127.0.0.1:' . MEL_PX_PORT . ', id ' . substr($id, 0, 6) . ", host $host");
    return $local;
}

// The lines of the environment for the proxy, once per php_server ("proxy-env: ..."), only in mode "on" (mel_px_mode):
// the CPU, the ABIs, the board, the SDK, the DNS servers, SELinux, the uid, the CPU features, the platform of the
// firmware and the mode, resolv.conf, /tmp of mount; the binary installed and its -h run. One exec for the commands.
/**
 * @return void
 */
function mel_px_env_log()
{
    if (mel_px_mode() !== 'on')
        return;
    $q = array('uname -m' => 'uname -m', 'abilist' => 'getprop ro.product.cpu.abilist',
        'board' => 'getprop ro.board.platform', 'sdk' => 'getprop ro.build.version.sdk', 'net.dns1' => 'getprop net.dns1',
        'net.dns2' => 'getprop net.dns2', 'getenforce' => 'getenforce', 'id' => 'id',
        'Features' => 'grep Features /proc/cpuinfo | head -n 1', 'resolv.conf' => 'ls -l /etc/resolv.conf',
        'mount /tmp' => "mount | grep ' /tmp ' | head -n 1");
    $cmd = array();
    foreach ($q as $k => $c)
        $cmd[] = "echo \"$k: \$( { $c; } 2>&1 )\"";
    $off = array_map('trim', explode(',', strval(ini_get('disable_functions'))));
    $exec = function_exists('exec') && !in_array('exec', $off, true);
    $out = array();
    if ($exec)
        @exec(implode('; ', $cmd), $out);
    foreach ($out as $l)
        mel_log('proxy-env: ' . substr($l, 0, 300));
    mel_log('proxy-env: android_platform.txt ' . (mel_px_platform() !== '' ? mel_px_platform() : 'none') .
        ', https_proxy ' . mel_px_setting() . ' -> on');
    $why = '';
    $bin = mel_px_install($why);
    if ($bin === '')
    {
        mel_log("proxy-env: binary: $why");
        return;
    }
    $out = array();
    $rc = -1;
    if ($exec)
    {
        mel_px_env($bin);
        @exec('X=Y "$MEL_PX_BIN" -h 2>&1', $out, $rc);
    }
    mel_log(sprintf('proxy-env: binary %d bytes, chmod ok, -h rc %d: %s', filesize($bin), $rc,
        $out ? substr(trim($out[0]), 0, 200) : '(no output)'));
}

// The selftest of the proxy in TLS mode $mode (aes, chacha): MEL_PX_TEST_URL read whole (at most MEL_PX_TEST_S s) by
// $bin (mel_px_env done) -> array(MiB/s or '', the line of the proxy).
/**
 * @param string $mode
 * @param string $dns
 * @param string $ip
 * @return array{string, string}
 */
function mel_px_selftest($mode, $dns, $ip)
{
    $out = array();
    $rc = -1;
    @exec('X=Y SSL_CERT_FILE="$MEL_PX_CA" ' . mel_px_timeout(MEL_PX_TEST_S + 3) . '"$MEL_PX_BIN" -selftest ' .
        escapeshellarg(MEL_PX_TEST_URL) . ' -mb 0 -limit ' . MEL_PX_TEST_S . "s -$mode -allow " . MEL_PX_TEST_HOST .
        ($dns !== '' ? " -dns $dns" : '') . ($ip !== '' ? ' -resolve ' . MEL_PX_TEST_HOST . "=$ip" : '') . ' 2>&1', $out, $rc);
    $line = '';
    foreach ($out as $l)
    {
        if (strpos($l, 'selftest') === 0)
            $line = trim($l);
    }
    if ($line === '')
        $line = "rc $rc, " . ($out ? substr(trim(implode(' | ', $out)), 0, 300) : 'no output');
    return array(preg_match('~, ([0-9.]+) MiB/s,~', $line, $m) ? $m[1] : '', $line);
}

// "Проверка прокси" of the popup menu of the Applications icon: the selftests of the two TLS modes (the log, the
// speeds in a window), then MEL_PX_TEST_URL by a button of the window: straight to ExoPlayer (MEL_PX_EXO; there with
// the proxy failed too) or through the proxy. On any box, whatever the mode of https_proxy.
/**
 * @return MelAction
 */
function mel_px_check()
{
    $lang = mel_catv_lang();
    $title = mel_tr($lang, 'px_check_title');
    mel_log('proxy: check from the popup menu');
    $exo = mel_btn(mel_tr($lang, 'px_check_exo'), 'k_icon_play',
        mel_ct_clip('aio.pxexo', 'Big Buck Bunny', $title, '', MEL_PX_TEST_URL . MEL_PX_EXO));
    $why = '';
    $bin = mel_px_install($why);
    if ($bin === '')
    {
        mel_log("proxy: check: $why");
        return mel_ask($title, array(str_replace('{why}', $why, mel_tr($lang, 'px_check_fail'))), 'k_icon_triangle-alert', 'err',
            array($exo, mel_btn_ok()));
    }
    mel_px_env($bin);
    $dns = mel_px_dns();
    $ip = mel_px_resolve(MEL_PX_TEST_HOST);
    mel_log('proxy: check: dns ' . ($dns !== '' ? $dns : 'none') . ', ' . MEL_PX_TEST_HOST . ' ' .
        ($ip !== '' ? 'resolved' : 'not resolved by the box'));
    $speed = array();
    foreach (array('aes', 'chacha') as $mode)
    {
        list($mb, $line) = mel_px_selftest($mode, $dns, $ip);
        mel_log("proxy: check $mode: $line");
        $speed[$mode] = $mb !== '' ? $mb : '—';
    }
    $parts = array(str_replace(array('{aes}', '{chacha}'), array($speed['aes'], $speed['chacha']),
        mel_tr($lang, 'px_check_speed')));
    // A start that failed of late does not stop it: the check is to try the proxy now.
    $id = mel_px_ensure($why, true) ? mel_px_link(MEL_PX_TEST_URL, $why) : '';
    $buttons = array($exo, mel_btn_ok());
    if ($id !== '')
    {
        mel_log('proxy: check: the test file via 127.0.0.1:' . MEL_PX_PORT . ', id ' . substr($id, 0, 6));
        $clip = mel_ct_clip('aio.pxcheck', 'Big Buck Bunny', $title, '', mel_px_local($id, MEL_PX_TEST_URL));
        $buttons = array($exo, mel_btn(mel_tr($lang, 'px_check_play'), 'k_icon_play', $clip), mel_btn_ok());
    }
    else
    {
        mel_log("proxy: check: $why");
        $parts[] = str_replace('{why}', $why, mel_tr($lang, 'px_check_fail'));
    }
    $parts[] = mel_tr($lang, 'px_check_log');
    return mel_ask($title, $parts, $id !== '' ? 'k_icon_circle-check' : 'k_icon_triangle-alert', $id !== '' ? 'ok' : 'warn',
        $buttons);
}
