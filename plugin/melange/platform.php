<?php
// tmp_dir of php_server (mel_tmp_dir) and a shell in the background (mel_sh_bounded, mel_exec_env, mel_sh_bg),
// shared by all of Melange. Functions only, nothing run at load: required by main.php before links_bg.php, and by
// links_bg.php, library.php and send_log.php themselves (bg/lib_map.php, with no DuneSystem). PHP 5.3.6.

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
