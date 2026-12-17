<?php
// The settings page (cgi/settings.php): the log download - the header (Melange,
// the servers, the device, the files, the last boot), melange.log (of the run dir or of
// dune_plugin_logs/), the log of the page, the tails of the shell logs and pstore, masked;
// written to a stream (mel_cgi_log_write): the reply of a=log, the body of a=log_send (log_send.php).

// The log download: at most the last 3 MB of melange.log and 1 MB of each
// shell log (and file of pstore).
define('MEL_CGI_LOG_MAX', 3145728);
define('MEL_CGI_SHELL_LOG_MAX', 1048576);
// A line in place of one a mask lost (mel_cgi_mask_run, mel_cgi_log_mask_line).
define('MEL_CGI_LINE_HIDDEN', "(line hidden)\n");
// pstore of the last boot at the end of the log (mel_cgi_log_pstore).
require_once dirname(__FILE__) . '/pstore.php';

// stdout of php_server.
function mel_cgi_log_path()
{
    return mel_cgi_run_path(MEL_CGI_NAME . '.log');
}

// The log of php_server for the download -> array(file, its name in the header, redirected). With a folder
// dune_plugin_logs/ on the main drive the shell writes the logs of the plugins there: melange.log of the run dir
// keeps the lines of the start of php_server, the last of them "Starting logging to '<file>'". That file, if it is
// <FS_PREFIX or none>/tmp/mnt/.../dune_plugin_logs/melange.log (at most 4096 chars, no "", "." or ".." between),
// with no line but blank ones after it (else the switch failed: php_server writes to the run dir), opened as
// FS_PREFIX + its /tmp/mnt/... (as mel_cgi_run_path), a file (not a symlink) that can be read -> it,
// "melange.log (dune_plugin_logs)", true; else melange.log of the run dir, "melange.log", false.
function mel_cgi_log_src()
{
    $run = mel_cgi_log_path();
    $name = MEL_CGI_NAME . '.log';
    $to = '';
    $more = false;
    clearstatcache();
    $fp = is_link($run) ? false : @fopen($run, 'rb');
    // The line of the shell, after its "[pid] [thread] [time] "; not a line of mel_log. Bounded repeats only:
    // the PCRE of PHP 5.3.6 recurses per group repeat and crashes on a long line.
    while ($fp && ($line = fgets($fp)) !== false)
    {
        if (strpos($line, 'Starting logging to') !== false &&
            preg_match("~^(?:\\[[^\\]\r\n]*\\] ){0,8}Starting logging to '([^'\r\n]*)'~", $line, $mm))
        {
            $to = $mm[1];
            $more = false;
        }
        elseif ($to !== '' && trim($line) !== '')
            $more = true;
    }
    if ($fp)
        fclose($fp);
    $fs = (string) getenv('FS_PREFIX');
    $rest = $fs !== '' && strpos($to, "$fs/") === 0 ? (string) substr($to, strlen($fs)) : $to;
    // The length first: a path of megabytes split into its steps runs out of memory_limit.
    $long = strlen($to) > 4096;
    $seg = $long ? array() : explode('/', $rest);
    $n = count($seg);
    $ok = !$more && !$long && $n >= 6 && $seg[0] === '' && $seg[1] === 'tmp' && $seg[2] === 'mnt' &&
        $seg[$n - 2] === 'dune_plugin_logs' && $seg[$n - 1] === $name;
    for ($i = 3; $ok && $i < $n - 2; $i++)
        $ok = !in_array($seg[$i], array('', '.', '..'), true);
    $f = $fs . $rest;
    if ($ok && !is_link($f) && is_file($f) && is_readable($f))
        return array($f, "$name (dune_plugin_logs)", true);
    return array($run, $name, false);
}

// The log of dune_plugin_logs/ may keep the runs of php_server before this one (the rotation threshold is known,
// 3072000 bytes with rotation to .old; whether the shell appends to it between starts is still not known), of other settings the mask of these does not know: the offset of the last start line of Melange
// in $fp from where it is (mel_start_line, logged once per PHP server), $fp left there; none -> PHP_INT_MAX, all
// of it taken as of an earlier run.
function mel_cgi_log_run_start($fp)
{
    $pos = ftell($fp);
    $start = PHP_INT_MAX;
    while (($at = ftell($fp)) !== false && ($line = fgets($fp)) !== false)
        if (strpos($line, ' start: Melange ') !== false &&
            preg_match('~^(?:\[[^\]\r\n]*\] ){0,8}melange: \d\d:\d\d:\d\d start: Melange ~', $line))
            $start = $at;
    fseek($fp, $pos);
    return $start;
}

// The arguments of mel_mask_secrets by the settings $s (mel_settings_read, whole).
function mel_cgi_log_mask($s)
{
    // The own JacRed, chosen or not: its key and address never in the log.
    return array('base' => mel_manifest_base(mel_settings_manifest($s)), 'jrs' => mel_jacred_own_confs($s),
        'pw' => mel_settings_secrets($s), 'aio' => $s['aio_own_url'], 'hosts' => mel_settings_hosts($s));
}

// "Device: <product>, firmware <v>, app <v>, <platform>, FS_PREFIX set|empty"
// from versions.txt of the shell (mel_versions_text); no file -> "unknown", no field -> left out.
function mel_cgi_device()
{
    $t = mel_versions_text();
    $v = array();
    foreach (array('product', 'firmware_version', 'app_version', 'platform_kind') as $k)
        $v[$k] = mel_versions_field($t, $k);
    return 'Device: ' . ($v['product'] !== '' ? $v['product'] : 'unknown') .
        ($v['firmware_version'] !== '' ? ', firmware ' . $v['firmware_version'] : '') .
        ($v['app_version'] !== '' ? ', app ' . $v['app_version'] : '') .
        ($v['platform_kind'] !== '' ? ', ' . $v['platform_kind'] : '') .
        ', FS_PREFIX ' . ((string) getenv('FS_PREFIX') !== '' ? 'set' : 'empty');
}

// "Files: data dir uid 1000 0755, settings.json uid 1000 0600, web_token
// uid 1000 0600": the plugin (the owner of web_token) reads settings.json
// only if it may. lstat: a symlink is "a symlink", none is "none".
function mel_cgi_files($dir)
{
    $out = array();
    clearstatcache();
    foreach (array('data dir' => $dir, MEL_SETTINGS_FILE => "$dir/" . MEL_SETTINGS_FILE,
        MEL_TOKEN_FILE => "$dir/" . MEL_TOKEN_FILE) as $k => $f)
    {
        $st = @lstat($f);
        $out[] = "$k " . ($st === false ? 'none' : (($st['mode'] & 0170000) === 0120000 ? 'a symlink' :
            sprintf('uid %d %04o', $st['uid'], $st['mode'] & 07777)));
    }
    return 'Files: ' . implode(', ', $out);
}

// "Boot reason: …\nBoot history: …\n": getprop of the reason of the last boot and of its history, each line of
// [A-Za-z0-9_,.:-] (128 at most; else left out), 8 lines at most joined by " | "; none (exec off, no getprop, the
// property not given to the app) -> "unknown".
function mel_cgi_boot()
{
    $exec = mel_can_exec();
    $r = '';
    foreach (array('Boot reason' => 'sys.boot.reason', 'Boot history' => 'persist.sys.boot.reason.history') as $k => $p)
    {
        $o = array();
        // stderr away: "getprop: not found" is no value, nor a line of the log of the page.
        if ($exec)
            @exec("getprop $p 2>/dev/null", $o);
        $v = array();
        foreach ($o as $l)
        {
            $l = trim($l);
            if (count($v) < 8 && preg_match('~^[A-Za-z0-9_,.:-]{1,128}\z~', $l))
                $v[] = $l;
        }
        $r .= "$k: " . ($v ? implode(' | ', $v) : 'unknown') . "\n";
    }
    return $r;
}

// The private in the log download, three masks one over another:
// - mel_mask_secrets (mask.php), every line of every section: what Melange knows of its settings (the address and
//   the key of the AIOStreams config, of JacRed, of TorrServer, passwords; the secrets of the stream URLs);
// - mel_cgi_mask_shell (below), over it: the logs of the shell, of the proxy and pstore - the home network and the
//   box (serial, MACs, IPs, URLs, LAN hosts, logins and passwords, values of keys);
// - mel_cgi_pstore_mask (pstore.php), over both: pstore, more of pmsg.log (logcat of all the apps of the last boot);
//   its rules there.
// E-mails and the paths on network drives stay in shell.log: the shell writes them of what the user did with the
// Dune (the film played and its share), what a bug report needs. pmsg.log is of apps Melange knows nothing of, its
// tail is for the reason of a reboot only: there they go.
//
// A line of shell.log, after mel_mask_secrets, with the home network and the
// box hidden: the serial number of the Dune, MACs, network URLs
// and IPs (mel_mask_net_steps of mask.php: IPv6 but ::1, IPv4 but 127.0.0.1), names of LAN hosts of
// the net scanner, values of auth/serial/token/password/key/cookie/psk in k=v,
// k: v, "k": "v" (a quoted one whole, of a cookie or authorization the rest of
// the line), of psk also after a space, a token after "Bearer ", the SMB logins and Wi-Fi passwords of
// the firmware to the end of the line (a password may have spaces, quotes, brackets; the formats in $login
// below, smbtree/smbclient -U, the last argument of nf_wake_and_wait.sh), the
// login:password of smb:// URLs.
// The events (pid, time, module, errors) stay. A regex that fails -> the line
// hidden (mel_cgi_mask_run).
function mel_cgi_mask_shell($s)
{
    // pcre.backtrack_limit (100000 in PHP 5.3) on a long word: possessive, no
    // backtracking over it; the name before the keyword is at most 200 chars.
    $kv = '((?<![A-Za-z0-9_\-])(?=[A-Za-z0-9_\-]++"?[=:])(?:[A-Za-z0-9_\-]{0,200}(?:auth|serial|token|secret|passw(?:or)?d|cookie|key|psk)[A-Za-z0-9_\-]*+|pass|pwd)' .
        '"?(?:=|:[ \t]*))';
    // The lines of the firmware with an SMB login or a Wi-Fi password: the rest
    // of the line after the prefix goes. A part before the login is bounded: no
    // pass to the end of the line from each position of a line of repeated phrases.
    $login = array(
        // The dump at the start of the shell: smb.auth.N.key = //server, smb.auth.N.value = N:login:password.
        '(?<![A-Za-z0-9_.])smb\.auth\.[0-9]++\.(?:key|value)[ \t]*+=[ \t]*+',
        // Update SMB auth: '//server' => 'N:login:password' (NULL stays).
        'Update SMB auth: \'[^\'\r\n]{0,255}+\' => (?=\')',
        // nf_check.sh smb <ip|name> <server> <mode> 'login%password' <check>, and its echo "nf_check: smb …".
        'nf_check(?:\.sh|:) smb [^\'\r\n]{0,255}+(?=\')',
        // r22 "smb I: loading shares for %s (auth %s)", r24/r25 "load shares for %s (auth %s)",
        // "%s D: checking server %s (auth: %s)".
        '\(auth:? ',
        // smb D: connect server %s (%s), p %d, auth %s%%%s.
        ', p [0-9]++, auth ',
        // smb D: user entered auth: %s%%%s; smb D: show auth dialog, initial %s%%%s.
        'user entered auth: ',
        'auth dialog, initial ',
        // NetworkManagerIpc: mount smb(//server/dir, user:password) of shell_ext (movies/ipc.php).
        'mount smb\(//[^,\r\n]{0,255}+, ',
        // [network_wizard] auto applying wifi password '%s' for ssid '%s'; DEBUG wcfg_password: %s;
        // [network] setting wifi network (%s, %s, %s) - which of them is the password, not known.
        'auto applying wifi password ',
        'DEBUG wcfg_password: ',
        'setting wifi network \(',
        // PPPoE: init_network.sh, auth '<login>:<password>'.
        '(?<![A-Za-z0-9_])auth \'',
    );
    $steps = array_merge(array(
        // First: a long login leaves a short line to the steps below.
        array('~(' . implode('|', $login) . ')[^\r\n]++~', '$1<…>'),
        // smbtree and smbclient (r22 "DEBUG ==> starting command '%s'", r24/r25 "smb D: (%s) %s", nf_check.sh):
        // -U login%password at any place of the arguments.
        array('~ -U [^\r\n]++~', ' -U <…>', '~smbtree|smbclient~'),
        // nf_wake_and_wait.sh '%s' … '%s' &: its last argument is base64 of login%password. The first
        // "'…' &" is it or before it: an apostrophe in a name before it moves nothing.
        array('~ \'[^\'\r\n]*+\' &[^\r\n]*+~', ' <…>', '~nf_wake_and_wait~'),
        // smb://login:password@server/… (browse url '%s', mrl %s, not connected: '%s'; the path not encoded): the
        // password up to the last @ in 255 chars before another URL (it may have / # ? @ quotes spaces), the login up
        // to the first ":" (an "@" in it: an account of Microsoft). No colon before the first "/", or a port after it
        // and no "@" after that up to a space or a quote ("smb://nas:445/share"): no password, the URL left to its
        // rule. Up to 5 digits, a "/" and an "@" after it: a password with a "/" ("smb://john:1234/x@nas"), or a port
        // and an "@" in a name ("smb://nas:445/a@2020.mkv") - not told apart, hidden as a password.
        array('~(smb:(?:\\\\?/){2})[^:/\r\n]{0,255}+:(?![0-9]{1,5}(?:[\s"\']|$|\\\\?/' .
            '(?![^\s"\'\r\n]{0,255}?@)))' .
            '(?:[^:\r\n]|:(?!(?:\\\\?/){2})){0,255}@~i', '$1<…>@'),
        array('~[0-9A-Fa-f]{4}(?:-[0-9A-Fa-f]{4}){5}-[0-9A-Fa-f]+~', '<serial>'),
        array('~(?<![0-9A-Fa-f:\-])[0-9A-Fa-f]{2}([:\-])[0-9A-Fa-f]{2}(?:\1[0-9A-Fa-f]{2}){4}(?![0-9A-Fa-f:\-])~', '<mac>'),
    ), mel_mask_net_steps(), array(
        array('~(nmblookup got server \')[^\']*~', '$1<host>'),
        array('~(net_scanner I: added \S+ - )[^\r\n]+~', '$1<host>'),
        array('~(Nmap scan report for )(?!<ip>)[^\s(]+~', '$1<host>'),
        // The raw answer of nmblookup: "\tNAME <00> - B <ACTIVE>": the name up to its last non-space before the
        // first "<", if that is "<NN> " (\s*+ for a \r or \n before it). All possessive, and the trailing spaces
        // of the name go back in mel_cgi_mask_nmb: a backtracked or repeated group was quadratic, hit
        // pcre.backtrack_limit (the line hidden) or overflowed the stack on a long line. Checked by "logmask: %d
        // lines of 1 MB of spaces" of melange_logmask_test.php.
        array('~^(\s++)(\S[^<\r\n]*+)(?=\s*+<[0-9A-Fa-f]{2}> )~', 'mel_cgi_mask_nmb'),
        array("~$kv\"[^\"\\r\\n]*\"?~i", '$1"<…>"'),
        array("~$kv'[^'\\r\\n]*'?~i", '$1\'<…>\''),
        array('~((?<![A-Za-z0-9_\-])(?:set-)?cookie|(?<![A-Za-z0-9_\-])(?:proxy-)?authorization)(:[ \t]*)(?!["\']<…>)[^\r\n]+~i',
            '$1$2<…>'),
        array("~$kv(?:Bearer |Basic )?[^\\s&\"',;]+~i", '$1<…>'),
        // A Bearer token with no Authorization before it (JSON, a header in a message); "bearer" of a phrase stays.
        array('~((?<![A-Za-z0-9_\-])Bearer[ \t]++)[^\s"\',;]++~', '$1<…>'),
        // The Wi-Fi key after a space (wpa_cli set_network N psk "…"): in quotes whole (spaces in it), else a word.
        // Lower case only: "PSK" of Android is a word of a phrase ("WPA PSK mode").
        array('~((?<![A-Za-z0-9_\-])psk[ \t]++)(?:"[^"\r\n]*+"?|[^\s"\',;]++)~', '$1<…>'),
    ));
    return mel_cgi_mask_run($s, $steps);
}

// $s through the steps $steps, in order. A step: the regex, the replacement (a string, or the callback mel_mask_url or
// mel_cgi_mask_nmb) and, if any, a regex the line must match for the step to run. A regex that fails
// (pcre.backtrack_limit on a long token) -> the line hidden (MEL_CGI_LINE_HIDDEN), not lost unseen.
function mel_cgi_mask_run($s, $steps)
{
    foreach ($steps as $st)
    {
        if (isset($st[2]) && preg_match($st[2], $s) === 0)
            continue;
        $s = in_array($st[1], array('mel_mask_url', 'mel_cgi_mask_nmb'), true) ? preg_replace_callback($st[0], $st[1], $s) : preg_replace($st[0], $st[1], $s);
        if (!is_string($s))
            return MEL_CGI_LINE_HIDDEN;
    }
    return $s;
}

// A name of nmblookup (mel_cgi_mask_shell): "<host>" and its trailing spaces (\s of PCRE, read from the end).
function mel_cgi_mask_nmb($m)
{
    preg_match('~^\s*+~', strrev($m[2]), $t);
    return $m[1] . '<host>' . strrev($t[0]);
}

// $s written to the stream $out.
function mel_cgi_log_put($out, $s)
{
    fwrite($out, $s);
}

// A line $s written to $out, ended.
function mel_cgi_log_line_put($out, $s)
{
    mel_cgi_log_put($out, substr($s, -1) === "\n" ? $s : "$s\n");
}

// The line of a file mel_cgi_log_fopen did not open ($fp of it): null "<name>: нет файла", false "<name>: не читается".
function mel_cgi_log_nofile($name, $fp)
{
    return $name . ': ' . ($fp === null ? mel_cgi_l('нет файла', 'no file') : mel_cgi_l('не читается', 'cannot be read')) .
        "\n";
}

// $f opened, not through a symlink (this runs as root), at its last $max bytes from a whole line -> array(the
// handle, the size of the file opened, the cut: 0 none, 1 the first partial line skipped, 2 no line break in the
// last $max bytes); no file (a symlink, a dir, a FIFO; or another file at the path once opened: a symlink or a FIFO
// put there after lstat) -> array(null, 0, 0); not readable -> array(false, 0, 0).
function mel_cgi_log_fopen($f, $max)
{
    clearstatcache();
    // is_link and is_file first: lstat of no file is a warning.
    $ls = is_link($f) || !is_file($f) ? false : @lstat($f);
    if ($ls === false || ($ls['mode'] & 0170000) !== 0100000)
        return array(null, 0, 0);
    // 'r+', not 'rb': open(2) of a FIFO for reading waits for a writer (the page would hang on a FIFO put at the path
    // after lstat), for reading and writing it does not. Nothing is written to $f. No right to write (not root, a
    // read-only fs) -> 'rb'.
    $fp = @fopen($f, 'r+');
    if (!$fp)
        $fp = @fopen($f, 'rb');
    // The size of the file opened: the shell may rotate it in between.
    $st = $fp ? fstat($fp) : false;
    if (!$st)
    {
        if ($fp)
            fclose($fp);
        return array(false, 0, 0);
    }
    if (($st['mode'] & 0170000) !== 0100000 || $st['dev'] !== $ls['dev'] || $st['ino'] !== $ls['ino'])
    {
        fclose($fp);
        return array(null, 0, 0);
    }
    $cut = 0;
    if ($st['size'] > $max)
    {
        fseek($fp, -$max, SEEK_END);
        // The first line is cut: a secret cut in it would pass the mask.
        $first = fgets($fp);
        $cut = $first === false || substr($first, -1) !== "\n" ? 2 : 1;
    }
    return array($fp, $st['size'], $cut);
}

// $f (mel_cgi_log_fopen) at its last $max bytes from a whole line, "<name>: N bytes" and the cut written to $out ->
// the handle; no file -> $none written (null: "<name>: нет файла"), not readable -> "<name>: не читается"; false
// for both.
function mel_cgi_log_open($f, $name, $max, $none, $out)
{
    list($fp, $size, $cut) = mel_cgi_log_fopen($f, $max);
    if (!$fp)
    {
        mel_cgi_log_put($out, $fp === null && $none !== null ? $none : mel_cgi_log_nofile($name, $fp));
        return false;
    }
    $mb = round($max / 1048576) . ' MB';
    $cut = $cut === 2 ? "(log cut: no line break in the last $mb)\n" :
        ($cut === 1 ? "(log cut: last $mb, the first partial line skipped)\n" : '');
    mel_cgi_log_put($out, "$name: $size bytes\n$cut\n");
    return $fp;
}

// A line of a log through the mask again ($m: the arguments of mel_mask_secrets; $shell: mel_cgi_mask_shell too).
// A line the mask lost (a regex failed: '' for a line not empty) is said so.
function mel_cgi_log_mask_line($line, $m, $shell)
{
    $s = mel_mask_secrets($line, $m['base'], $m['jrs'], $m['pw'], $m['aio'], $m['hosts']);
    if ((string) $s === '')
        $s = MEL_CGI_LINE_HIDDEN;
    return $shell ? mel_cgi_mask_shell($s) : $s;
}

// The lines of $fp, each through the mask again (mel_cgi_log_mask_line; $shell: mel_cgi_mask_shell too, also for a
// line that starts before the offset $until), the last one ended. Streamed to $out.
function mel_cgi_log_lines($fp, $m, $shell, $until, $out)
{
    $n = 0;
    while (($at = ftell($fp)) !== false && ($line = fgets($fp)) !== false)
    {
        mel_cgi_log_line_put($out, mel_cgi_log_mask_line($line, $m, $shell || $at < $until));
        if (++$n % 500 === 0)
        {
            fflush($out);
            flush();
        }
    }
    fclose($fp);
}

// A header (Melange, the servers, the device, the files, the last boot), then melange.log (mel_cgi_log_src; its last
// MEL_CGI_LOG_MAX bytes; of dune_plugin_logs/: the lines of earlier runs masked as the shell logs,
// mel_cgi_log_run_start), every line through the mask again: PHP notices
// reach the log past mel_log; then the log of the page (melange_page.log), masked
// the same; then the tails of shell.log.old and shell.log
// of the shell (php_server closed, crashes), masked more; the logs of the proxy; pstore of the last boot
// (mel_cgi_log_pstore: a panic of the kernel) - all of it written to the open stream $out.
function mel_cgi_log_write($dir, $out)
{
    set_time_limit(300);
    date_default_timezone_set('UTC');
    $s = mel_settings_read($dir);
    $m = mel_cgi_log_mask($s);
    $base = $m['base'];
    $hosts = $m['hosts'];
    $host = $base !== '' ? (string) parse_url($base, PHP_URL_HOST) : '';
    $own = $s['aio_own_url'] !== '' ? (string) parse_url($s['aio_own_url'], PHP_URL_HOST) : '';
    // The host of an own config hidden in the lines (v2: a profile, mel_settings_hosts) - here too.
    $hid = isset($hosts[strtolower(strval(preg_replace('~^([^:]*://[^/]*).*\z~s', '$1', $base)))]);
    mel_cgi_log_put($out, 'Melange ' . MEL_VERSION . ', ' . gmdate('Y-m-d H:i:s') . " UTC\n" .
        // Another server never by its address (a LAN or NAS one), an own
        // config on it neither.
        'AIOStreams: ' . ($host === '' ? 'not set' : ($s['source'] === 'made' && $s['aio_server'] === 'own' ? 'own' :
        (($own !== '' && strtolower($host) === $own) || $hid ? '<aio>' : $host))) .
        ($s['source'] === 'own' ? ', own config' : ', Melange config') . "\n" .
        // The chosen one: a built-in id, the own one never by its address.
        'JacRed: ' . ($s['jacred'] === 'own' ? '<jacred>' : $s['jacred']) . "\n" .
        'Servers: ' . count($s['servers']) . "\n" .
        // The own one never by its address.
        'TorrServer: ' . (isset($hosts[$s['ts_url']]) ? '<ts>' : MEL_TS_DEFAULT) . "\n" .
        mel_cgi_device() . "\n" . mel_cgi_files($dir) . "\n" . mel_cgi_boot());
    $src = mel_cgi_log_src();
    $fp = mel_cgi_log_open($src[0], $src[1], MEL_CGI_LOG_MAX,
        "\n" . mel_cgi_l('Лог пуст: после перезагрузки Дюны он начинается заново',
        'The log is empty: it starts over when the Dune restarts') . "\n", $out);
    if ($fp)
        mel_cgi_log_lines($fp, $m, false, $src[2] ? mel_cgi_log_run_start($fp) : 0, $out);
    mel_cgi_log_put($out, "\n");
    $fp = mel_cgi_log_open(mel_cgi_run_path(MEL_CGI_PAGE_LOG), MEL_CGI_PAGE_LOG, MEL_CGI_LOG_MAX, null, $out);
    if ($fp)
        mel_cgi_log_lines($fp, $m, false, 0, $out);
    foreach (array('shell.log.old', 'shell.log') as $name)
    {
        mel_cgi_log_put($out, "\n");
        $fp = mel_cgi_log_open(mel_cgi_run_path($name), $name, MEL_CGI_SHELL_LOG_MAX, null, $out);
        if ($fp)
            mel_cgi_log_lines($fp, $m, true, 0, $out);
    }
    // The logs of the local https proxy of the player (proxy.php: <tmp_dir>/px/proxy.log, proxy.log.old before it,
    // tmp_dir of the shell <FS_PREFIX>/tmp/plugins/melange), those there are; masked as the shell logs.
    foreach (array('proxy.log.old', 'proxy.log') as $name)
    {
        $px = getenv('FS_PREFIX') . '/tmp/plugins/' . MEL_CGI_NAME . "/px/$name";
        clearstatcache();
        if (!is_link($px) && is_file($px))
        {
            mel_cgi_log_put($out, "\n");
            $fp = mel_cgi_log_open($px, "mel_$name", MEL_CGI_SHELL_LOG_MAX, null, $out);
            if ($fp)
                mel_cgi_log_lines($fp, $m, true, 0, $out);
        }
    }
    mel_cgi_log_pstore($m, $out);
}

// GET a=log: the log (mel_cgi_log_write) as an attachment.
function mel_cgi_log_download($dir)
{
    // php-cgi has no date.timezone: before gmdate of the name.
    date_default_timezone_set('UTC');
    mel_cgi_headers(200, 'text/plain');
    header('Content-Disposition: attachment; filename="' . MEL_CGI_NAME . '-' . gmdate('Ymd-Hi') . '.log"');
    header('X-Content-Type-Options: nosniff');
    // Streamed, so no Content-Length: the downloader of Android (a browser on the Dune) gives up on a
    // body of no known end; busybox httpd closes the connection after the CGI anyway.
    header('Connection: close');
    mel_cgi_log_write($dir, fopen('php://output', 'wb'));
    exit(0);
}
