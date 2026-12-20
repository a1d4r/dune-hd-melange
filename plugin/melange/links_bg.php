<?php
// The pairs of the titles of the library (mel_pg_lib_queue) in a process of its own: php-cgi of the firmware, started by
// php_server with exec (nice 19, timeout KILL; stdin, stdout and stderr redirected, one '&': exec does not wait for it -
// device r25, 7-14 ms), runs bg/lib_map.php: it reads the cards of the shell of a job file of tmp_dir and writes the
// pairs to a result file there. php_server only writes the pairs (wh_links.json): it takes the result at the next
// opening of a screen of rows or a tick of the main one (mel_pg_lib_work). While it runs, the step in php_server reads
// no card; with no php-cgi, no exec, or after a pass that died, the step as before (mel_pg_lib_step).
// php_server: needs links.php, library.php (mel_lib_index via mel_pg_lib_queue), main.php (mel_log, mel_write_file).
// php-cgi (bg/lib_map.php): mel_pg_bg_run only, with parse.php (mel_str) and links.php (mel_pg_shell_text,
// mel_pg_lib_pair: the reading of the step); no DuneSystem, no hd_print there.
// Also here, shared by all of Melange: tmp_dir of php_server (mel_tmp_dir) and a shell in the background (mel_sh_bounded,
// mel_exec_env, mel_sh_bg). Not in common.php: DuneSystem is not there in the CGI of the settings page.

// The files of tmp_dir: the job (php_server: the queue, movie_id => type, and the folders of the cards), the progress
// (the pass: its pid, how far, at most every MEL_PG_BG_PROGRESS_S s), the result (the pass: the pairs, the titles of
// none), the output of php-cgi and of timeout (of the last pass only).
define('MEL_PG_BG_JOB', 'lib_map_job.json');
define('MEL_PG_BG_PROG', 'lib_map_prog.json');
define('MEL_PG_BG_RES', 'lib_map_res.json');
define('MEL_PG_BG_OUT', 'lib_map.log');
// The pass stops itself past this many s (its result with what it read; the rest at the next start), killed past
// MEL_PG_BG_KILL_S (timeout of the command): a pass of ~3000 cards takes ~30 s (device r25: 8-12 ms a card).
if (!defined('MEL_PG_BG_WORK_S'))
    define('MEL_PG_BG_WORK_S', 240);
define('MEL_PG_BG_KILL_S', 300);
define('MEL_PG_BG_PROGRESS_S', 1.0);
// A pass is running while its progress is younger than this many s or its pid is alive; with no progress, this long
// after its start. Past it, with no result: it died (killed by the timeout, or no start at all).
define('MEL_PG_BG_STALE_S', 10);
// A bigger result is not read (~3000 pairs are ~300 KB).
define('MEL_PG_BG_RES_MAX', 2000000);
// The last bytes of the output of php-cgi (MEL_PG_BG_OUT: its fatal error, a notice) in the line of a pass that died or
// failed.
define('MEL_PG_BG_OUT_TAIL', 200);
// Lines of mel_log of a pass (a preg error of the seasons, mel_pg_parse_seasons) in its result, at most.
define('MEL_PG_BG_LOG_N', 5);
// php-cgi of the firmware (as the CGI of the settings page, www/cgi-bin/settings), and the folder of nice and timeout
// (toybox; not in $FS_PREFIX/bin). Tests may define them first.
if (!defined('MEL_PG_BG_PHP'))
    define('MEL_PG_BG_PHP', getenv('FS_PREFIX') . '/firmware_ext/php/php-cgi');
if (!defined('MEL_PG_BG_BIN'))
    define('MEL_PG_BG_BIN', '/system/bin');
// The script of the pass and the folder of its php.ini (max_execution_time 0: php-cgi has 30 s by default).
define('MEL_PG_BG_DIR', dirname(__FILE__) . '/bg');
define('MEL_PG_BG_SCRIPT', 'lib_map.php');

class MelPgBg
{
    // Why the pass cannot be used in this php_server: null not known yet, '' it can (mel_pg_bg_why); else the reason
    // of mel_pg_bg_can (no exec, no tmp_dir, no php-cgi, no script).
    /** @var string|null */
    public static $why = null;
    // Why the pass was turned off in this php_server after a failure: '' not off; the reason of the failure there
    // ('no job file', 'exec failed', 'failed', 'died'). The step instead.
    /** @var string */
    public static $off = '';
    // When this php_server started the pass (time()), 0 none.
    /** @var int */
    public static $start = 0;
}

// --- tmp_dir (php_server).

// tmp_dir of php_server, no '/' at its end; '' none. The one way to it of every file of Melange there.
/**
 * @return string
 */
function mel_tmp_dir()
{
    return isset(DuneSystem::$properties['tmp_dir_path']) ? rtrim(strval(DuneSystem::$properties['tmp_dir_path']), '/') : '';
}

// --- A shell in the background (the pass here, the check of a file of library.php, the send of send_log.php).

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

// --- The pass (php_server).

// The titles of the library at an opening of a screen of rows (r24, r25) or at a tick of the main one (r25): the result
// of a pass taken (mel_pg_bg_take); a pass running - nothing; else, with a queue (mel_pg_lib_queue), a pass started
// for it (mel_pg_bg_start). With no pass (mel_pg_bg_why, MelPgBg::$off, a pass that died, its start failed): the step
// of $ms as before (mel_pg_lib_step). No queue: nothing looked at but the files of tmp_dir. -> the queue not looked at
// by the step (for mel_pg_tick_why of the tick): a pass running - null (not asked); else those left (empty: none, or
// the step looked at all; a pass started: the queue whole).
/**
 * @param float $ms
 * @return array<string, string>|null
 */
function mel_pg_lib_work($ms)
{
    if (MelPgBg::$off === '' && (MelPgBg::$why === null || MelPgBg::$why === ''))
    {
        $st = mel_pg_bg_state();
        if ($st === 'running')
            return null;
        if ($st === 'done')
            mel_pg_bg_take();
        else if ($st === 'died')
            mel_pg_bg_died();
    }
    $q = mel_pg_lib_queue();
    if (!$q)
        return array();
    if (MelPgBg::$off === '' && mel_pg_bg_why() === '' && mel_pg_bg_start($q))
        return $q;
    return mel_pg_lib_step($ms, $q);
}

// Can php_server start the pass: '' yes, else why not (mel_pg_bg_can). Looked at once in php_server; a line of the log
// of why not.
/**
 * @return string
 */
function mel_pg_bg_why()
{
    if (MelPgBg::$why !== null)
        return MelPgBg::$why;
    $why = mel_pg_bg_can(MEL_PG_BG_SCRIPT);
    MelPgBg::$why = $why;
    if ($why !== '')
        mel_log("library: bg map: off, $why; the step instead");
    return $why;
}

// Can php_server start php-cgi with script $script of MEL_PG_BG_DIR (the pass here, the page of pick.php): '' yes, else
// why not - no exec, no tmp_dir, no php-cgi, no script (or no php.ini of the folder). No log, nothing kept: those are of
// the caller.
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

// The pass now: 'done' (its result there), 'running', 'died' (its progress old and its pid gone, or no progress
// MEL_PG_BG_STALE_S after its start), 'idle' (none).
/**
 * @return string
 */
function mel_pg_bg_state()
{
    $tmp = mel_tmp_dir();
    if ($tmp === '')
        return 'idle';
    clearstatcache();
    if (is_file("$tmp/" . MEL_PG_BG_RES))
        return 'done';
    $prog = "$tmp/" . MEL_PG_BG_PROG;
    if (is_file($prog))
    {
        $age = time() - intval(filemtime($prog));
        if ($age >= 0 && $age < MEL_PG_BG_STALE_S)
            return 'running';
        $p = json_decode(strval(file_get_contents($prog)), true);
        return is_array($p) && isset($p['pid']) && is_int($p['pid']) && mel_pg_bg_alive($p['pid']) ? 'running' : 'died';
    }
    if (MelPgBg::$start === 0)
        return 'idle';
    $ago = time() - MelPgBg::$start;
    return $ago >= 0 && $ago < MEL_PG_BG_STALE_S ? 'running' : 'died';
}

// Is the pass of pid $pid alive: its /proc of the script (its own uid: hidepid=2 hides only the processes of others).
/**
 * @param int $pid
 * @return bool
 */
function mel_pg_bg_alive($pid)
{
    $f = "/proc/$pid/cmdline";
    // The pass may end between is_file and the read: no file then, not a warning.
    $s = $pid > 0 && is_file($f) ? @file_get_contents($f) : false;
    return is_string($s) && strpos($s, MEL_PG_BG_SCRIPT) !== false;
}

// The folders of the cards of the shell for the pass: with FS_PREFIX in front first (php-cgi may not add it as PHP of
// php_server does), then as they are (MEL_PG_SHELL_DIR, MEL_PG_SHELL_DIR2: the order of mel_pg_shell_path).
/**
 * @return list<string>
 */
function mel_pg_bg_dirs()
{
    $fs = strval(getenv('FS_PREFIX'));
    $out = array();
    foreach ($fs !== '' ? array(MEL_PG_SHELL_DIR, MEL_PG_SHELL_DIR2) : array() as $d)
        $out[] = $fs . $d;
    foreach (array(MEL_PG_SHELL_DIR, MEL_PG_SHELL_DIR2) as $d)
        $out[] = $d;
    return array_values(array_unique($out));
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
function mel_pg_bg_cmd($bin = MEL_PG_BG_BIN, $kill = MEL_PG_BG_KILL_S)
{
    return 'X=Y ' . (is_file("$bin/nice") ? "$bin/nice -n 19 " : '') .
        (is_file("$bin/timeout") ? "$bin/timeout -s KILL " . $kill . ' ' : '') .
        '"$MEL_BG_PHP" -q -c "$MEL_BG_INI" "$MEL_BG_SCRIPT" >>"${MEL_BG_OUT:-/dev/null}" 2>&1 </dev/null &';
}

// The environment of a job of php-cgi in the background (bg/pick_get.php, bg/search_get.php): the paths of php-cgi, its
// folder and the script, nice, the timeouts of mel_cat_req, the reply file $res and, when kept ($out not ''), the file of
// the output of php-cgi and timeout (else /dev/null of the command), on top of the request of the job $req (name =>
// value, the URLs): in the environment only, not in the command line.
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
    $env = $req + array('MEL_BG_CONNECT' => strval($connect), 'MEL_BG_TOTAL' => strval($total),
        'MEL_BG_MAX' => strval($max), 'MEL_BG_RES' => $res, 'MEL_BG_NICE' => is_file(MEL_PG_BG_BIN . '/nice') ? '1' : '0',
        'MEL_BG_PHP' => MEL_PG_BG_PHP, 'MEL_BG_INI' => MEL_PG_BG_DIR, 'MEL_BG_SCRIPT' => MEL_PG_BG_DIR . '/' . $script);
    if ($out !== '')
        $env['MEL_BG_OUT'] = $out;
    return $env;
}

// The pass of the queue $q (mel_pg_lib_queue) started: the files of the last one out (its output too), the job written
// (with nice in the command or not), exec of mel_pg_bg_cmd; a line of the log: the titles, the ms of the start, no nice
// or timeout. Not written, exec failed: a line, no pass in this php_server (MelPgBg::$off). -> started.
/**
 * @param array<string, string> $q
 * @return bool
 */
function mel_pg_bg_start($q)
{
    $t = microtime(true);
    $tmp = mel_tmp_dir();
    foreach (array(MEL_PG_BG_RES, MEL_PG_BG_PROG, MEL_PG_BG_OUT) as $f)
    {
        if (is_file("$tmp/$f"))
            unlink("$tmp/$f");
    }
    $out = "$tmp/" . MEL_PG_BG_OUT;
    $job = json_encode(array('v' => 1, 'dirs' => mel_pg_bg_dirs(), 'q' => $q, 'nice' => is_file(MEL_PG_BG_BIN . '/nice')));
    if (!is_string($job) || !mel_write_file("$tmp/" . MEL_PG_BG_JOB, $job))
    {
        MelPgBg::$off = 'no job file';
        mel_log('library: bg map: off, the job not written; the step instead');
        return false;
    }
    $env = array('MEL_BG_TMP' => $tmp, 'MEL_BG_PHP' => MEL_PG_BG_PHP, 'MEL_BG_INI' => MEL_PG_BG_DIR,
        'MEL_BG_SCRIPT' => MEL_PG_BG_DIR . '/' . MEL_PG_BG_SCRIPT, 'MEL_BG_OUT' => $out);
    $rc = mel_pg_bg_exec($env);
    if ($rc !== 0)
    {
        MelPgBg::$off = 'exec failed';
        mel_log("library: bg map: off, exec rc $rc; the step instead");
        return false;
    }
    MelPgBg::$start = time();
    $no = array();
    foreach (array('nice', 'timeout') as $b)
    {
        if (!is_file(MEL_PG_BG_BIN . "/$b"))
            $no[] = "no $b";
    }
    mel_log(sprintf('library: bg map: start %d titles, %.0f ms%s', count($q), (microtime(true) - $t) * 1000,
        $no ? ', ' . implode(', ', $no) : ''));
    return true;
}

// The command of mel_pg_bg_cmd (timeout KILL past $kill s) run by exec with $env (name => value: the paths, the request)
// in the environment for it only -> the exit code of the shell (0: started; it does not wait).
/**
 * @param array<string, string> $env
 * @param int $kill
 * @return int
 */
function mel_pg_bg_exec($env, $kill = MEL_PG_BG_KILL_S)
{
    return mel_exec_env(mel_pg_bg_cmd(MEL_PG_BG_BIN, $kill), $env);
}

// The result of the pass taken, its files out: the pairs (mel_pg_link_put, as the step: one save, MelPgLinks::$rev
// once), the titles of none and of a pair not taken in MelPgLinks::$lib_seen; a line of the log: read, pairs, none, the
// ms of the pass (and where it stopped short), and its own lines. Not read (too big, not JSON, not of the pass): a line,
// nothing taken. -> the pairs taken.
/**
 * @return int
 */
function mel_pg_bg_take()
{
    $tmp = mel_tmp_dir();
    $f = "$tmp/" . MEL_PG_BG_RES;
    $size = is_file($f) ? filesize($f) : 0;
    $raw = $size > 0 && $size <= MEL_PG_BG_RES_MAX ? strval(file_get_contents($f)) : '';
    // The files out before the decode: a fatal error in it (memory) is not of every opening after.
    foreach (array(MEL_PG_BG_RES, MEL_PG_BG_PROG, MEL_PG_BG_JOB) as $x)
    {
        if (is_file("$tmp/$x"))
            unlink("$tmp/$x");
    }
    MelPgBg::$start = 0;
    $j = $raw !== '' ? json_decode($raw, true) : null;
    unset($raw);
    if (!is_array($j) || !isset($j['v']) || $j['v'] !== 1 || !isset($j['pairs'], $j['none']) || !is_array($j['pairs']) ||
        !is_array($j['none']))
    {
        mel_log(sprintf('library: bg map: a result not read, %d B', $size));
        return 0;
    }
    if (isset($j['err']) && is_string($j['err']) && $j['err'] !== '')
    {
        MelPgBg::$off = 'failed';
        mel_log('library: bg map: off, ' . substr($j['err'], 0, 80) . '; the step instead' . mel_pg_bg_out_tail());
        return 0;
    }
    $found = 0;
    $none = 0;
    $now = time();
    foreach ($j['pairs'] as $mid => $l)
    {
        $mid = strval($mid);
        if (mel_pg_link_put($mid, $l, false, false, false))
            $found++;
        else
        {
            MelPgLinks::$lib_seen[$mid] = $now;
            $none++;
        }
    }
    foreach ($j['none'] as $mid)
    {
        if (is_string($mid) && $mid !== '')
        {
            MelPgLinks::$lib_seen[$mid] = $now;
            $none++;
        }
    }
    if ($found)
    {
        mel_pg_rev_build();
        mel_pg_links_save();
    }
    $int = array();
    foreach (array('read', 'ms', 'done', 'total') as $k)
        $int[$k] = isset($j[$k]) && is_int($j[$k]) ? $j[$k] : 0;
    $stop = isset($j['stop']) && $j['stop'] === 'time' ?
        sprintf('; stopped at %d s, %d/%d', MEL_PG_BG_WORK_S, $int['done'], $int['total']) : '';
    mel_log(sprintf('progress: library cards (bg): %d read, %d pairs, %d none, %d ms%s', $int['read'], $found, $none,
        $int['ms'], $stop));
    foreach (isset($j['log']) && is_array($j['log']) ? array_slice($j['log'], 0, MEL_PG_BG_LOG_N) : array() as $line)
    {
        if (is_string($line))
            mel_log('library: bg map: ' . substr($line, 0, 200));
    }
    return $found;
}

// The pass died (mel_pg_bg_state): a line (how long it ran, how far, by its progress), its files out, no pass in this
// php_server (the step instead: not the same titles again and again).
/**
 * @return void
 */
function mel_pg_bg_died()
{
    $tmp = mel_tmp_dir();
    $prog = "$tmp/" . MEL_PG_BG_PROG;
    $p = is_file($prog) ? json_decode(strval(file_get_contents($prog)), true) : null;
    foreach (array(MEL_PG_BG_PROG, MEL_PG_BG_JOB) as $x)
    {
        if (is_file("$tmp/$x"))
            unlink("$tmp/$x");
    }
    MelPgBg::$start = 0;
    MelPgBg::$off = 'died';
    $n = array();
    foreach (array('s', 'done', 'total') as $k)
        $n[$k] = is_array($p) && isset($p[$k]) && is_int($p[$k]) ? $p[$k] : 0;
    mel_log((is_array($p) ? sprintf('library: bg map: died after %d s, %d/%d (killed by the timeout?); the step instead',
        $n['s'], $n['done'], $n['total']) : 'library: bg map: died, no progress; the step instead') . mel_pg_bg_out_tail());
}

// The last MEL_PG_BG_OUT_TAIL bytes of the output of php-cgi (file $name of tmp_dir: MEL_PG_BG_OUT of the pass, that of
// the page of pick.php), its lines joined by " | ", for a line of the log -> '; out: ...', '' for none. No titles
// there: the errors of PHP and of timeout, the paths of the plugin.
/**
 * @param string $name
 * @return string
 */
function mel_pg_bg_out_tail($name = MEL_PG_BG_OUT)
{
    $f = mel_tmp_dir() . '/' . $name;
    $size = is_file($f) ? intval(filesize($f)) : 0;
    $tail = $size > 0 ? strval(file_get_contents($f, false, null, max(0, $size - MEL_PG_BG_OUT_TAIL))) : '';
    $tail = strval(preg_replace('/\s*[\r\n]+\s*/', ' | ', trim($tail)));
    return $tail !== '' ? "; out: $tail" : '';
}

// --- The pass (php-cgi, bg/lib_map.php).

// $data to $path: a temp file of 0600 next to it, then rename (atomic for php_server). -> written.
/**
 * @param string $path
 * @param string $data
 * @return bool
 */
function mel_pg_bg_put($path, $data)
{
    $part = $path . '.' . getmypid() . '.part';
    $ok = file_put_contents($part, $data) === strlen($data) && chmod($part, 0600) && rename($part, $path);
    if (!$ok && is_file($part))
        unlink($part);
    return $ok;
}

// The pass over the job of tmp_dir $tmp (mel_pg_bg_start): for each title of its queue, in order, its card of the shell
// of the first of its folders that has it (mel_pg_shell_text), its pair as the step reads it (mel_pg_lib_pair), else
// none (no card, too big, no ids); none of its folders there - the error 'no card folders'. The progress at its start and every MEL_PG_BG_PROGRESS_S s; past $limit s (one card
// at least) it stops, the result with what it read. The result: v, pairs (movie_id => pair), none (movie_ids), read,
// done, total, ms, stop ('time' or ''), log (lines of mel_log of the functions of links.php), err (a bad job). ->
// the result written.
/**
 * @param string $tmp
 * @param float $limit
 * @return bool
 */
function mel_pg_bg_run($tmp, $limit = MEL_PG_BG_WORK_S)
{
    if (function_exists('set_time_limit'))
        set_time_limit(0);
    $t0 = microtime(true);
    if ($tmp === '' || !is_dir($tmp))
        return false;
    $f = "$tmp/" . MEL_PG_BG_JOB;
    $job = is_file($f) ? json_decode(strval(file_get_contents($f)), true) : null;
    $res = array('v' => 1, 'pairs' => array(), 'none' => array(), 'read' => 0, 'done' => 0, 'total' => 0, 'ms' => 0,
        'stop' => '', 'log' => array(), 'err' => '');
    if (!is_array($job) || !isset($job['v'], $job['q'], $job['dirs']) || $job['v'] !== 1 || !is_array($job['q']) ||
        !is_array($job['dirs']))
    {
        $res['err'] = 'a bad job';
        return mel_pg_bg_put("$tmp/" . MEL_PG_BG_RES, strval(json_encode($res)));
    }
    $dirs = array();
    foreach ($job['dirs'] as $d)
    {
        if (is_string($d) && $d !== '' && is_dir($d))
            $dirs[] = $d;
    }
    if (!$dirs)
    {
        // All would be none for a day (MelPgLinks::$lib_seen): the step of php_server instead, its paths.
        $res['err'] = 'no card folders';
        return mel_pg_bg_put("$tmp/" . MEL_PG_BG_RES, strval(json_encode($res)));
    }
    // No nice in the command (mel_pg_bg_cmd): lowered here, as nice -n 19.
    if (empty($job['nice']) && function_exists('proc_nice'))
        proc_nice(19);
    $prog = "$tmp/" . MEL_PG_BG_PROG;
    $res['total'] = count($job['q']);
    $p = array('pid' => getmypid(), 's' => 0, 'done' => 0, 'total' => $res['total']);
    mel_pg_bg_put($prog, strval(json_encode($p)));
    $last = microtime(true);
    $pairs = array();
    foreach ($job['q'] as $mid => $type)
    {
        $mid = strval($mid);
        $now = microtime(true);
        if ($res['done'] && $now - $t0 >= $limit)
        {
            $res['stop'] = 'time';
            break;
        }
        if ($now - $last >= MEL_PG_BG_PROGRESS_S)
        {
            $last = $now;
            $p['s'] = intval($now - $t0);
            $p['done'] = $res['done'];
            mel_pg_bg_put($prog, strval(json_encode($p)));
        }
        $text = mel_pg_shell_text($mid, $dirs);
        $l = null;
        if ($text !== '')
        {
            $res['read']++;
            $l = mel_pg_lib_pair($text, $type === 'movie' || $type === 'series' ? $type : '');
        }
        unset($text);
        if ($l)
            $pairs[$mid] = $l;
        else
            $res['none'][] = $mid;
        $res['done']++;
    }
    // An object even when empty: the movie_ids are the keys.
    $res['pairs'] = (object) $pairs;
    $res['ms'] = intval(round((microtime(true) - $t0) * 1000));
    $res['log'] = isset($GLOBALS['MEL_BG_LOG']) && is_array($GLOBALS['MEL_BG_LOG']) ? $GLOBALS['MEL_BG_LOG'] : array();
    $data = json_encode($res);
    return is_string($data) && mel_pg_bg_put("$tmp/" . MEL_PG_BG_RES, $data);
}
