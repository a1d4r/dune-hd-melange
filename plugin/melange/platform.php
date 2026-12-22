<?php
// Shared by all of Melange in php_server: tmp_dir (mel_tmp_dir), a shell in the background (mel_sh_bounded,
// mel_exec_env, mel_sh_bg), the language of the shell (mel_catv_lang), a field of input (mel_catv_in) and the start of
// php-cgi (mel_pg_bg_can, mel_pg_bg_exec, mel_pg_bg_env: the pass of links_bg.php, the page of pick.php, the
// search of search_bg.php, the meta of search_meta.php). No DuneSystem at load:
// required by main.php before links_bg.php, and by links_bg.php, library.php and send_log.php themselves
// (bg/lib_map.php too). Not in common.php: DuneSystem is not there in the CGI of the settings page. PHP 5.3.6.

// --- tmp_dir (php_server).

// tmp_dir of php_server, no '/' at its end; '' none. The one way to it of every file of Melange there.
/**
 * @return string
 */
function mel_tmp_dir()
{
    return isset(DuneSystem::$properties['tmp_dir_path']) ? rtrim(strval(DuneSystem::$properties['tmp_dir_path']), '/') : '';
}

// --- A shell in the background (the pass of links_bg.php, the check of a file of library.php, the send of
// send_log.php).

// Script $body (sh -c, POSIX) with its lifetime bound inside, with no timeout(1) (that of busybox before 1.30 takes
// "-t N", toybox "-s KILL N"; which one PATH finds is not known): a watcher in the background kills the script (kill -9
// at $s s, by steps of sleep 1); the script done, it kills the watcher (no kill of a pid reused later). The sleep 1 of
// the watcher of that moment is left, 1 s at most (a kill of a sleep of its own would miss the one forked but not
// started yet). A process $body waits for is not killed: an orphan then, done by itself.
/**
 * @param int $s
 * @param string $body
 * @return string
 */
function mel_sh_bounded($s, $body)
{
    return '( for i in ' . implode(' ', range(1, $s)) . '; do sleep 1; done; kill -9 $$ ) & w=$!; ' . $body . '; kill $w';
}

// Command $cmd run by exec with $env (name => value: the paths, the request) in the environment for it only (putenv,
// taken out after exec()): not in the command, where escapeshellarg of PHP 5.3 in the locale C drops the bytes of a
// Cyrillic path, and a secret not in the command line -> the exit code of the shell.
/**
 * @param string $cmd
 * @param array<string, string> $env
 * @return int
 */
function mel_exec_env($cmd, $env)
{
    foreach ($env as $k => $v)
        putenv("$k=$v");
    $lines = array();
    $rc = -1;
    exec($cmd, $lines, $rc);
    foreach (array_keys($env) as $k)
        putenv($k);
    return $rc;
}

// Script $sh by sh -c in the background with $env (mel_exec_env): stdin, stdout and stderr redirected, one '&' - exec()
// does not wait for it -> the exit code of the shell (0: started).
/**
 * @param string $sh
 * @param array<string, string> $env
 * @return int
 */
function mel_sh_bg($sh, $env)
{
    return mel_exec_env('sh -c ' . escapeshellarg($sh) . ' </dev/null >/dev/null 2>&1 &', $env);
}

// --- The shell: its language, a field of input.

// ru or en, as the settings page reads it (cgi/lib/http.php).
/**
 * @return string
 */
function mel_catv_lang()
{
    $f = getenv('FS_PREFIX') . '/config/settings.properties';
    $text = is_file($f) ? strval(file_get_contents($f, false, null, 0, 65536)) : '';
    $l = preg_match('/^interface_language[ \t]*=[ \t]*(\w+)/m', $text, $m) ? $m[1] : '';
    if ($l === 'custom')
        $l = preg_match('/^noncustom_interface_language[ \t]*=[ \t]*(\w+)/m', $text, $m) ? $m[1] : '';
    return $l === 'russian' ? 'ru' : 'en';
}

/**
 * @param stdClass $in
 * @param string $k
 * @return string
 */
function mel_catv_in($in, $k)
{
    return isset($in->$k) && is_string($in->$k) ? $in->$k : '';
}

// --- php-cgi in the background (the pass of links_bg.php, the page of pick.php).

// php-cgi of the firmware (as the CGI of the settings page, www/cgi-bin/settings), and the folder of nice and timeout
// (toybox; not in $FS_PREFIX/bin). Tests may define them first.
if (!defined('MEL_PG_BG_PHP'))
    define('MEL_PG_BG_PHP', getenv('FS_PREFIX') . '/firmware_ext/php/php-cgi');
if (!defined('MEL_PG_BG_BIN'))
    define('MEL_PG_BG_BIN', '/system/bin');
// The folder of the scripts of php-cgi (MEL_PG_BG_SCRIPT of the pass, that of the page of pick.php) and of their
// php.ini (max_execution_time 0: php-cgi has 30 s by default).
define('MEL_PG_BG_DIR', dirname(__FILE__) . '/bg');
// The last bytes of the output of php-cgi (MEL_PG_BG_OUT: its fatal error, a notice) in the line of a pass that died or
// failed.
define('MEL_PG_BG_OUT_TAIL', 200);

// Can php_server start php-cgi with script $script of MEL_PG_BG_DIR (the pass of links_bg.php, the page of pick.php):
// '' yes, else why not - no exec, no tmp_dir, no php-cgi, no script (or no php.ini of the folder). No log, nothing
// kept: those are of the caller.
/**
 * @param string $script
 * @return string
 */
function mel_pg_bg_can($script)
{
    $tmp = mel_tmp_dir();
    if (!mel_can_exec())
        return 'no exec';
    if ($tmp === '' || (!is_dir($tmp) && !mkdir($tmp, 0755, true)))
        return 'no tmp_dir';
    if (!is_file(MEL_PG_BG_PHP))
        return 'no php-cgi';
    if (!is_file(MEL_PG_BG_DIR . '/' . $script) || !is_file(MEL_PG_BG_DIR . '/php.ini'))
        return 'no script';
    return '';
}

// The command of the pass (exec of mel_pg_bg_start; the page of pick.php too): nice 19 (php_server is at -10, its child
// too) and timeout KILL past $kill s of the folder $bin, each only when there (with no nice the pass lowers itself, proc_nice; 19 over the -10 of php_server:
// 9 in all, device r25); the paths in the environment (escapeshellarg of PHP 5.3 in the locale C drops
// the bytes of a Cyrillic path); stdin, stdout and stderr redirected and one '&', no $! nor $(...): exec does not wait.
/**
 * @param string $bin
 * @param int $kill
 * @return string
 */
function mel_pg_bg_cmd($bin, $kill)
{
    return 'X=Y ' . (is_file("$bin/nice") ? "$bin/nice -n 19 " : '') .
        (is_file("$bin/timeout") ? "$bin/timeout -s KILL " . $kill . ' ' : '') .
        '"$MEL_BG_PHP" -q -c "$MEL_BG_INI" "$MEL_BG_SCRIPT" >>"$MEL_BG_OUT" 2>&1 </dev/null &';
}

// The command of mel_pg_bg_cmd (timeout KILL past $kill s) run by exec with $env (name => value: the paths, the request)
// in the environment for it only -> the exit code of the shell (0: started; it does not wait).
/**
 * @param array<string, string> $env
 * @param int $kill
 * @return int
 */
function mel_pg_bg_exec($env, $kill)
{
    return mel_exec_env(mel_pg_bg_cmd(MEL_PG_BG_BIN, $kill), $env);
}

// The environment of a job of php-cgi in the background (bg/pick_get.php, bg/search_get.php, bg/meta_get.php): the paths
// of php-cgi, its folder and the script, nice, the timeouts of mel_cat_req, the reply file $res and the file of the output of php-cgi
// and timeout $out ('' not kept: /dev/null), on top of the request of the job $req (name => value, the URLs): in the
// environment only, not in the command line.
/**
 * @param string $script
 * @param string $res
 * @param float|int $connect
 * @param float|int $total
 * @param int $max
 * @param array<string, string> $req
 * @param string $out
 * @return array<string, string>
 */
function mel_pg_bg_env($script, $res, $connect, $total, $max, $req = array(), $out = '')
{
    return $req + array('MEL_BG_CONNECT' => strval($connect), 'MEL_BG_TOTAL' => strval($total),
        'MEL_BG_MAX' => strval($max), 'MEL_BG_RES' => $res, 'MEL_BG_NICE' => is_file(MEL_PG_BG_BIN . '/nice') ? '1' : '0',
        'MEL_BG_PHP' => MEL_PG_BG_PHP, 'MEL_BG_INI' => MEL_PG_BG_DIR, 'MEL_BG_SCRIPT' => MEL_PG_BG_DIR . '/' . $script,
        'MEL_BG_OUT' => $out !== '' ? $out : '/dev/null');
}

// The last MEL_PG_BG_OUT_TAIL bytes of the output of php-cgi (file $name of tmp_dir: MEL_PG_BG_OUT of the pass, that of
// the page of pick.php), its lines joined by " | ", for a line of the log -> '; out: ...', '' for none. No titles
// there: the errors of PHP and of timeout, the paths of the plugin.
/**
 * @param string $name
 * @return string
 */
function mel_pg_bg_out_tail($name)
{
    $f = mel_tmp_dir() . '/' . $name;
    $size = is_file($f) ? intval(filesize($f)) : 0;
    $tail = $size > 0 ? strval(file_get_contents($f, false, null, max(0, $size - MEL_PG_BG_OUT_TAIL))) : '';
    $tail = strval(preg_replace('/\s*[\r\n]+\s*/', ' | ', trim($tail)));
    return $tail !== '' ? "; out: $tail" : '';
}
