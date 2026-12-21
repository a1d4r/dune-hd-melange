<?php
// The local https -> http proxy of the player: the built-in player of the Realtek boxes (rtd* firmware: RTD1295,
// RTD1395, RTD1619, Android 7 and 9) plays http files but not https ones, and Debrid redirects http to https. mel_play
// gives the player http://127.0.0.1:MEL_PX_PORT/s/<id>/<name> in place of the https link of the CDN of Debrid; the link
// is in the id file <tmp_dir>/px/<id> (0600), never in the address or a log. The proxy is bin/mel_proxy of the zip (Go,
// armv7; its source: tools/mel-proxy of the repository), copied to <tmp_dir>/px (the +x of a zip is lost; /tmp is not
// noexec) and started by exec in the background, as the pass of links_bg.php; it exits by itself after MEL_PX_IDLE with
// no request. Anything failed (no binary, chmod, exec, no answer to /ping): a line of the log, the link as it is (with
// MEL_PX_EXO on Realtek (rtd*) in any mode but "off": a bare https link does not play there); a start with no answer is
// not tried again for MEL_PX_FAIL_S.
// The mode: "https_proxy" of settings.json (no field on the settings page) - "auto" (the default): "on" on a firmware
// of Realtek (rtd*, MEL_PX_PLATFORM), else "off"; "exo": the link as it is with MEL_PX_EXO (ExoPlayer, as Dune HD
// advise for Realtek, 09.12.2026), no proxy; "on": through the proxy; "off": the link as it is. Needs main.php
// (mel_log), settings_files.php (mel_write_file, mel_data_dir), view_setup.php (mel_setup_rand_hex).

// The port of the proxy on 127.0.0.1. Tests may define it first.
if (!defined('MEL_PX_PORT'))
    define('MEL_PX_PORT', 8977);
// The platform of the firmware, FS_PREFIX in front: rtd* on Realtek (rtd1295_android7, rtd1395_android7,
// rtd1619_android9), s905x3_android9, generic and others elsewhere.
if (!defined('MEL_PX_PLATFORM'))
    define('MEL_PX_PLATFORM', '/firmware/config/android_platform.txt');
// The binary in the zip and in <tmp_dir>/px; the folder of the id files and the log of the proxy there.
define('MEL_PX_BIN', 'mel_proxy');
define('MEL_PX_DIR', 'px');
define('MEL_PX_LOG', 'proxy.log');
// The log of the proxy over this many bytes: moved to proxy.log.old at its next start.
define('MEL_PX_LOG_MAX', 1048576);
// The proxy exits after this long with no request (3 h: a long pause in the player); killed past MEL_PX_KILL_S
// since its last request anyway (the timer of the proxy itself: a viewing over 24 h extends it, a hung request ends):
// "Смотреть" with the proxy alive does not start another one, the next "Смотреть" after its exit starts it again
// (mel_px_ensure).
define('MEL_PX_IDLE', '3h');
define('MEL_PX_KILL_S', 86400);
// Ms to wait for the answer of a proxy just started.
define('MEL_PX_START_MS', 2000);
// A start with no answer: its why in this file of the folder of the proxy (tmpfs: gone at a reboot), no new start for
// MEL_PX_FAIL_S s after it.
define('MEL_PX_FAILED', 'start.failed');
define('MEL_PX_FAIL_S', 600);
// The pid file the proxy writes in the folder of the id files at its start (0600, Go main.go): a hung proxy (no /ping)
// that still holds the port is stopped by it before a new start (mel_px_stop).
define('MEL_PX_PID', 'proxy.pid');
// The hosts of the links played through the proxy (and their subdomains): Real-Debrid and TorBox.
define('MEL_PX_HOSTS', 'real-debrid.com,tb-cdn.st,torbox.app');
// The id files older than this many s go when a new one is written.
define('MEL_PX_ID_TTL', 86400);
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
    $tmp = mel_tmp_dir();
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

// The firmware is of Realtek (rtd*).
/**
 * @return bool
 */
function mel_px_rtd()
{
    return strpos(mel_px_platform(), 'rtd') === 0;
}

// The mode for the links of Debrid: "on" (the proxy), "exo" (ExoPlayer) or "off"; "auto" - "on" on a firmware of
// Realtek (rtd*), else "off".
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

// $url played not through the proxy: with MEL_PX_EXO on Realtek (rtd*) when https_proxy is not "off" and $url is https
// (an http one too with $http: it may redirect to https) - a bare https link stands there, ExoPlayer plays it; else as
// it is.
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

// $url of a row its precheck unclear ($why; no redirect to the CDN seen, the link of AIOStreams): on Realtek (rtd*) an
// https one with MEL_PX_EXO (its host is no host of the proxy), an http one too unless the precheck got a 2xx (no
// answer or a 3xx: it may redirect to https of Debrid; a 2xx is the body of the host itself, plain http the player of
// Realtek plays), said in the log (mel_px_fallback); else as it is.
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

// The binary of the zip copied to the folder of the proxy (again when its bytes differ: every armv7 -s -w build is
// 6684832 bytes and a zip may keep its time, so the size is only a quick check before md5; md5 once at a start, not
// per link), chmod 0755 -> its path; '' and $why on failure.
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
    $copy = !is_file($dst) || filesize($dst) !== filesize($src);
    if (!$copy)
    {
        $sum = @md5_file($src);
        $copy = $sum === false || @md5_file($dst) !== $sum;
    }
    if ($copy)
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
    // A refused connection (no proxy yet) and a timeout of a hung one are no warnings of the log.
    set_error_handler('mel_px_quiet');
    $fp = fsockopen('127.0.0.1', MEL_PX_PORT, $no, $err, 0.3);
    if (!$fp)
    {
        restore_error_handler();
        return false;
    }
    stream_set_timeout($fp, 1);
    fwrite($fp, "GET /ping HTTP/1.0\r\nHost: 127.0.0.1\r\n\r\n");
    // fgets, not stream_get_contents: in PHP 5.3 the latter ignores the stream timeout and waits for the close of a
    // hung proxy (no answer to /ping). One ~1 s deadline for the whole answer: each fgets gets only what is left.
    $end = microtime(true) + 1;
    $r = '';
    for ($i = 0; $i < 16; $i++)
    {
        $left = $end - microtime(true);
        if ($left <= 0)
            break;
        $left = max($left, 0.001);
        stream_set_timeout($fp, (int) $left, (int) (($left - floor($left)) * 1000000));
        $l = fgets($fp, 1024);
        if (!is_string($l))
            break;
        $r .= $l;
        if (strpos($r, 'mel_proxy ok') !== false)
            break;
    }
    fclose($fp);
    restore_error_handler();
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

// The command that starts the proxy (mel_px_env first), $dns "ip:53" or '': its output to its log, stdin, stdout
// and stderr redirected, one '&' - exec does not wait (as mel_pg_bg_cmd).
/**
 * @param string $dns
 * @return string
 */
function mel_px_cmd($dns)
{
    return 'X=Y SSL_CERT_FILE="$MEL_PX_CA" "$MEL_PX_BIN" -l 127.0.0.1:' . MEL_PX_PORT .
        ' -dir "$MEL_PX_DIR" -idle ' . MEL_PX_IDLE . ' -allow ' . MEL_PX_HOSTS . ' -kill ' . MEL_PX_KILL_S . 's' .
        ($dns !== '' ? " -dns $dns" : '') . ' >>"$MEL_PX_OUT" 2>&1 </dev/null &';
}

// The pid of the proxy from its pid file (MEL_PX_PID) in the folder $d, 0 none or not a number.
/**
 * @param string $d
 * @return int
 */
function mel_px_pid($d)
{
    $f = "$d/" . MEL_PX_PID;
    clearstatcache();
    if ($d === '' || is_link($f) || !is_file($f))
        return 0;
    set_error_handler('mel_px_quiet');
    $s = trim(strval(file_get_contents($f, false, null, 0, 32)));
    restore_error_handler();
    return preg_match('~^[1-9][0-9]{0,6}\z~', $s) ? intval($s) : 0;
}

// Is $pid the proxy of the folder $d: its /proc/<pid>/cmdline names the binary $d/mel_proxy (of our uid: another
// user's process is not readable here and not ours to kill).
/**
 * @param int $pid
 * @param string $d
 * @return bool
 * @phpstan-impure
 */
function mel_px_pid_is_proxy($pid, $d)
{
    if ($pid <= 1 || $d === '')
        return false;
    $f = "/proc/$pid/cmdline";
    // The process may end between is_file and the read: no warning of the handler (it is read again in mel_px_stop).
    set_error_handler('mel_px_quiet');
    $s = is_file($f) ? file_get_contents($f) : false;
    restore_error_handler();
    return is_string($s) && strpos($s, rtrim($d, '/') . '/' . MEL_PX_BIN) !== false;
}

// Stops the proxy of the pid file of the folder $d, only if it is ours (mel_px_pid_is_proxy): kill -9 as the watcher
// of links_bg.php (no posix_kill: posix may be absent in PHP 5.3), waits up to 500 ms for it to go, its pid file then
// goes too. -> its pid, 0 none or not killed.
/**
 * @param string $d
 * @return int
 */
function mel_px_stop($d)
{
    $pid = mel_px_pid($d);
    if (!mel_px_pid_is_proxy($pid, $d))
        return 0;
    @exec('kill -9 ' . $pid . ' 2>/dev/null');
    for ($i = 0; $i < 50 && mel_px_pid_is_proxy($pid, $d); $i++)
        usleep(10000);
    if (mel_px_pid_is_proxy($pid, $d))
        return 0;
    if (mel_px_pid($d) === $pid)
        @unlink("$d/" . MEL_PX_PID);
    return $pid;
}

// The proxy started (the binary installed, an old proxy of its pid file that answers no /ping stopped, its log moved
// aside over MEL_PX_LOG_MAX), waited for its /ping up to MEL_PX_START_MS -> it answers; $why when not. No answer:
// remembered in MEL_PX_FAILED, no start for MEL_PX_FAIL_S.
/**
 * @param string $why
 * @param-out string $why
 * @return bool
 */
function mel_px_start(&$why)
{
    $t = microtime(true);
    $d = mel_px_tmp();
    $mark = $d !== '' ? "$d/" . MEL_PX_FAILED : '';
    clearstatcache();
    $ago = $mark !== '' && !is_link($mark) && is_file($mark) ? time() - intval(filemtime($mark)) : -1;
    if ($ago >= 0 && $ago < MEL_PX_FAIL_S)
    {
        $why = "start failed $ago s ago (" . trim(strval(@file_get_contents($mark, false, null, 0, 300))) .
            '), next try in ' . (MEL_PX_FAIL_S - $ago) . ' s';
        return false;
    }
    $bin = mel_px_install($why);
    if ($bin === '')
        return false;
    if (!mel_can_exec())
    {
        $why = 'no exec';
        return false;
    }
    // An old proxy that answers no /ping (mel_px_ensure) may still hold the port: it goes before the new one.
    mel_px_stop(dirname($bin));
    $log = dirname($bin) . '/' . MEL_PX_LOG;
    if (is_file($log) && filesize($log) > MEL_PX_LOG_MAX)
    {
        // chmod before the rename: the moved log may be 0666 from an older version.
        @chmod($log, 0600);
        @rename($log, "$log.old");
    }
    $dns = mel_px_dns();
    mel_px_env($bin);
    $out = array();
    $rc = -1;
    // The log is written by the proxy alone: 0600 (umask 077 for a new one, chmod for an old 0666).
    $um = umask(077);
    @exec(mel_px_cmd($dns), $out, $rc);
    umask($um);
    clearstatcache();
    if (!is_link($log) && is_file($log))
        @chmod($log, 0600);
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

// The proxy answers: it did, or it is started now (mel_px_start).
/**
 * @param string $why
 * @param-out string $why
 * @return bool
 */
function mel_px_ensure(&$why)
{
    $why = '';
    return mel_px_ping() || mel_px_start($why);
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
    $exec = mel_can_exec();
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
