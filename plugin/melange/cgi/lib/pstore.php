<?php
// The log download (log.php): pstore of the last boot (<run>/pstore, copied there by init of the firmware) at the end
// of the log, mel_cgi_log_pstore - the panic block of each dmesg-ramoops-N.log, the tails of console-ramoops-0.log and
// of pmsg.log (logcat of the last boot), masked.

// At most: the panic block of a dmesg-ramoops-N.log; the tail of console-ramoops-0.log, of pmsg.log, of a dmesg with
// no panic; all the dmesg files together; the dmesg files read.
define('MEL_CGI_PSTORE_BLOCK', 16384);
define('MEL_CGI_PSTORE_TAIL', 4096);
define('MEL_CGI_PSTORE_ALL', 32768);
define('MEL_CGI_PSTORE_FILES', 4);

// The text of a line of pstore after its time: "<4>[  120.000001@0]  " of dmesg, "[  120.000002@0] <4> " of the
// console; a line without one (a continuation line of the console) whole.
function mel_cgi_pstore_text($line)
{
    return preg_match('~^(?:<[0-7]>)?\[[ 0-9.@]{1,32}\] ?(?:<[0-7]> ?)?\s*+~', $line, $mm) ?
        (string) substr($line, strlen($mm[0])) : $line;
}

// The text of a line of the kernel (mel_cgi_pstore_text) starts a panic: an oops, a BUG (not "TM1628_DEBUG: ", so a
// word boundary before it; "watchdog: BUG: soft lockup" too), a hard lockup, an SError. "WARNING: CPU:" does not:
// warnings come with no crash.
function mel_cgi_pstore_is_panic_start($t)
{
    return (strpos($t, 'BUG') !== false || strpos($t, 'Unable') !== false || strpos($t, 'Internal') !== false ||
        strpos($t, 'panic') !== false || strpos($t, 'LOCKUP') !== false || strpos($t, 'SError') !== false) &&
        preg_match('~Unable to handle kernel|Internal error: |Kernel panic - |kernel BUG at |(?<![A-Za-z_])BUG: |' .
        'Watchdog detected hard LOCKUP|SError Interrupt~', $t) === 1;
}

// The text of a line of the kernel is left out: a line of a memory dump (an offset and 8 words, ******** unmapped),
// its header ("X19: 0x…:"), a register with its PFN (Amlogic), a blank one, a line of lsof at the power off (the
// paths of the files open, a film on a network drive among them). Bytes of the memory are any data of the kernel
// (packets, keys): no mask sees them.
function mel_cgi_pstore_is_noise($t)
{
    return trim($t) === '' || strncmp($t, 'lsof: ', 6) === 0 ||
        preg_match('~^(?:[0-9a-f]{4}  (?:[0-9a-f*]{8} ){7}[0-9a-f*]{8}\s*+$|' .
        '(?:PC|LR|SP|FAR|X[0-9]{1,2}|R[0-9]{1,2}): 0x[0-9a-f]{8,16}:\s*+$|(?:PC|LR|SP|FAR|R[0-9]{1,2}) {0,8}: [0-9a-f]{16}, PFN:)~',
        $t) === 1;
}

// A line of pstore through the mask of the shell logs (mel_cgi_log_mask_line) and the rules of pstore: the rest of
// the line after "ssid" hidden; of pmsg.log (logcat of all the apps; $pmsg) also (the policy: mel_cgi_mask_shell):
// the network of NetworkState of the shell ("wifi 1 (<its name>, 2, 3)" - no "ssid" in it); the paths on the network
// drives and USB (/tmp/mnt/smb|nfs|storage/…, /storage/…); e-mails; in a line of the Wi-Fi or Bluetooth stack
// (wpa_supplicant, Wifi…, ConnectivityService, NetworkInfo, ClientModeImpl, NetworkMonitor, any "wifi"; Bluetooth,
// BtGatt, bt_) the names of networks and devices: the value of id_str=, what is in quotes "…" or URL-encoded ones
// (%22…%22, %5C%22…%5C%22), the name after "name" (Bluetooth); the name of a film of a magnet or a URL (dn=);
// //host/share and \\host\share; a key after apikey, token, key, secret, password and a space (8 chars at least,
// a digit and a letter in it; after mel_mask_secrets: a secret of the settings with other chars in it hidden whole
// first; before the mask of the shell logs: it sees the tag "TokenManager:" as k: v and takes the key word for its
// value). A regex that fails -> the line hidden (mel_cgi_mask_run).
function mel_cgi_pstore_mask($line, $m, $pmsg)
{
    $s = mel_cgi_log_mask_line($line, $m, false);
    if ($pmsg)
    {
        $s = mel_cgi_mask_run($s, array(array(
            '~((?<![A-Za-z0-9_\-])(?:api[_-]?key|token|key|secret|passw(?:or)?d)[ \t]++)' .
            '(?=[A-Za-z0-9_.\-]{0,200}[0-9])(?=[A-Za-z0-9_.\-]{0,200}[A-Za-z])[A-Za-z0-9_.\-]{8,}+~i', '$1<…>')));
    }
    $s = mel_cgi_mask_shell($s);
    $steps = array(array('~(ssid)[^\r\n]*+~i', '$1 <…>'));
    $net = '~wifi|wpa_supplicant|ConnectivityService|NetworkInfo|ClientModeImpl|NetworkMonitor|Bluetooth|BtGatt|bt_~i';
    if ($pmsg)
        $steps = array_merge($steps, array(
            array('~(wifi [0-9]{1,3} \()[^\r\n]*+~', '$1<…>'),
            array('~(/tmp/mnt/(?:smb|nfs|storage)/|/storage/)[^\r\n]*+~', '$1<…>'),
            array('~(?<![A-Za-z0-9._%+-])[A-Za-z0-9._%+-]{1,64}+@(?:[A-Za-z0-9-]{1,63}+\.){1,8}[A-Za-z]{2,24}+(?![A-Za-z0-9-])~',
                '<email>'),
            array('~(id_str=)[^\s\]]++~', '$1<…>', $net),
            array('~(%5C%22)[^\s\]]{1,1024}?(%5C%22)~i', '$1<…>$2', $net),
            array('~((?<!%5C)%22)[^\s\]]{1,1024}?((?<!%5C)%22)~i', '$1<…>$2', $net),
            array('~"[^"\r\n]{1,1024}+"~', '"<…>"', $net),
            array('~((?<![A-Za-z])name(?:[ \t]++is)?(?:[ \t]*+[=:][ \t]*+|[ \t]++))(?![<"])[^\r\n,;)\]}]++~i', '$1<…>',
                '~Bluetooth|BtGatt|bt_~i'),
            array('~((?<![A-Za-z0-9_])dn=)[^&\s"\']++~i', '$1<…>'),
            array('~(?<![A-Za-z0-9+.:/\\\\-])(//|\\\\\\\\)[A-Za-z0-9][^\s/\\\\]{0,253}+[/\\\\][^\r\n]*+~', '$1<…>'),
        ));
    return mel_cgi_mask_run($s, $steps);
}

// The bytes of the tail of a file of pstore with no panic (or not looked for), of $max bytes at most.
function mel_cgi_pstore_tail_max($max)
{
    return min(MEL_CGI_PSTORE_TAIL, $max);
}

// The first $n bytes of $line, a word cut at their end left out too: a part of a MAC or an e-mail would pass the mask.
function mel_cgi_pstore_cut($line, $n)
{
    $s = (string) substr($line, 0, $n);
    return $n < strlen($line) && preg_match('~\S~', $line[$n]) ? (string) preg_replace('~\S*+\z~', '', $s) : $s;
}

// The lines of the file of pstore $fp from where it is to the log: $filter - the lines of mel_cgi_pstore_is_noise
// left out; $panic - from the first start of a panic (mel_cgi_pstore_is_panic_start) to the end, $max bytes at most
// (its first half and the rest from its end, the bytes between counted); no panic (or !$panic) - the last
// mel_cgi_pstore_tail_max($max) bytes. A line longer than the room left is cut to it (mel_cgi_pstore_cut). ->
// array(the lines of the head, the bytes of the block left out, the lines of the tail, the line of the start counted
// from where $fp was (0: none), the lines read).
function mel_cgi_pstore_read($fp, $filter, $panic, $max)
{
    $half = (int) ($max / 2);
    $tail_max = mel_cgi_pstore_tail_max($max);
    $head = array();
    $head_bytes = 0;
    $head_full = false;
    $tail = array();
    $tail_bytes = 0;
    $cut = 0;
    $start_line = 0;
    $n = 0;
    while (($line = fgets($fp)) !== false)
    {
        $n++;
        $t = $filter ? mel_cgi_pstore_text($line) : '';
        if ($filter && mel_cgi_pstore_is_noise($t))
            continue;
        if ($panic && !$start_line && mel_cgi_pstore_is_panic_start($t))
        {
            $start_line = $n;
            $tail = array();
            $tail_bytes = 0;
        }
        $len = strlen($line);
        if ($start_line && !$head_full)
        {
            if ($head_bytes + $len <= $half)
            {
                $head[] = $line;
                $head_bytes += $len;
                continue;
            }
            $head_full = true;
            // The first line of the block longer than the half: its start, the rest left out.
            if (!$head)
            {
                $head[] = mel_cgi_pstore_cut($line, $half);
                $head_bytes = strlen($head[0]);
                $cut += $len - $head_bytes;
                continue;
            }
        }
        $tail[] = $line;
        $tail_bytes += $len;
        $lim = $start_line ? $max - $head_bytes : $tail_max;
        while ($tail_bytes > $lim && count($tail) > 1)
        {
            $x = array_shift($tail);
            $tail_bytes -= strlen($x);
            $cut += $start_line ? strlen($x) : 0;
        }
    }
    $lim = $start_line ? $max - $head_bytes : $tail_max;
    if ($tail_bytes > $lim)
    {
        $x = mel_cgi_pstore_cut($tail[0], max(0, $lim));
        $cut += $start_line ? strlen($tail[0]) - strlen($x) : 0;
        $tail[0] = $x;
    }
    return array($head, $cut, $tail, $start_line, $n);
}

// The section of the file $name of pstore ($dir), opened by mel_cgi_log_fopen at its last MEL_CGI_SHELL_LOG_MAX bytes:
// "pstore/<name>: N bytes", the line of what is taken (of dmesg: the header of the record of ramoops, "Panic#2 Part1",
// the first line of the file, if any; where the panic starts or that there is none, "in the last 1 MB" of a file cut,
// "no line break in the last 1 MB"), a blank one, the lines (mel_cgi_pstore_read; $kind dmesg, console or pmsg),
// masked (mel_cgi_pstore_mask); no file ->
// "pstore/<name>: нет файла", not readable -> "… не читается". -> the bytes of the lines taken (before the mask).
function mel_cgi_pstore_file($dir, $name, $kind, $max, $m, $out)
{
    list($fp, $size, $cut1) = mel_cgi_log_fopen("$dir/$name", MEL_CGI_SHELL_LOG_MAX);
    if (!$fp)
    {
        mel_cgi_log_put($out, "\n" . mel_cgi_log_nofile("pstore/$name", $fp));
        return 0;
    }
    // The header of the record: the first line of the file, also of one cut to its last 1 MB.
    $pos = ftell($fp);
    rewind($fp);
    $first = (string) fgets($fp, 66);
    fseek($fp, $pos);
    list($head, $cut, $tail, $start_line, $n) = mel_cgi_pstore_read($fp, $kind !== 'pmsg', $kind === 'dmesg', $max);
    fclose($fp);
    $bytes = strlen(implode('', $head) . implode('', $tail));
    $hdr = $kind === 'dmesg' && preg_match('~^(?:Panic|Oops|Emergency|Restart|Halt|Poweroff)#[0-9]{1,4} Part[0-9]{1,4}\z~',
        trim($first)) ? trim($first) . '; ' : '';
    $kb = round(mel_cgi_pstore_tail_max($max) / 1024) . ' KB';
    $mb = round(MEL_CGI_SHELL_LOG_MAX / 1048576) . ' MB';
    $nl = count($head) + count($tail);
    $lines = $nl . ($nl === 1 ? ' line' : ' lines') . ", $bytes bytes; memory dumps left out";
    if ($kind === 'pmsg')
        $why = "the last $kb";
    elseif ($kind === 'console')
        $why = "the last $kb, memory dumps left out";
    elseif ($start_line)
        $why = "the panic from line $start_line of $n" . ($cut1 ? " in the last $mb" : '') . ", $lines";
    else
        $why = ($cut1 === 2 ? "no line break in the last $mb" : 'no panic lines' . ($cut1 ? " in the last $mb" : '')) .
            "; the last $kb, $lines";
    mel_cgi_log_put($out, "\npstore/$name: $size bytes\n($hdr$why)\n\n");
    foreach ($head as $line)
        mel_cgi_log_line_put($out, mel_cgi_pstore_mask($line, $m, $kind === 'pmsg'));
    if ($cut > 0)
        mel_cgi_log_put($out, "(… $cut bytes left out …)\n");
    foreach ($tail as $line)
        mel_cgi_log_line_put($out, mel_cgi_pstore_mask($line, $m, $kind === 'pmsg'));
    return $bytes;
}

// The sections of pstore of the last boot (copied to <run>/pstore by init of the firmware; none on ATV): each
// dmesg-ramoops-N.log by its number (MEL_CGI_PSTORE_FILES at most; MEL_CGI_PSTORE_ALL bytes of them at most: with
// less than MEL_CGI_PSTORE_TAIL left, the rest by its size only), console-ramoops-0.log, pmsg.log
// (mel_cgi_pstore_file); no file of them -> "pstore: нет файлов" (looked at, not forgotten).
function mel_cgi_log_pstore($m, $out)
{
    $dir = mel_cgi_run_path('pstore');
    clearstatcache();
    $dmesg = array();
    foreach (!is_link($dir) && is_dir($dir) ? (array) @scandir($dir) : array() as $f)
    {
        if (preg_match('~^dmesg-ramoops-([0-9]{1,3})\.log\z~', (string) $f, $mm))
            $dmesg[intval($mm[1])] = $f;
    }
    ksort($dmesg);
    $dmesg = array_slice($dmesg, 0, MEL_CGI_PSTORE_FILES);
    $any = $dmesg || (!is_link($dir) && is_dir($dir) &&
        (@lstat("$dir/console-ramoops-0.log") !== false || @lstat("$dir/pmsg.log") !== false));
    if (!$any)
    {
        mel_cgi_log_put($out, "\npstore: " . mel_cgi_l('нет файлов', 'no files') . "\n");
        return;
    }
    $used = 0;
    foreach ($dmesg as $f)
    {
        // Less than a tail left: no section of a few lines.
        if (MEL_CGI_PSTORE_ALL - $used < MEL_CGI_PSTORE_TAIL)
        {
            $st = @lstat("$dir/$f");
            mel_cgi_log_put($out, "\npstore/$f: " . ($st ? $st['size'] : 0) . ' bytes, left out (' .
                round(MEL_CGI_PSTORE_ALL / 1024) . " KB of pstore reached)\n");
            continue;
        }
        $used += mel_cgi_pstore_file($dir, $f, 'dmesg', min(MEL_CGI_PSTORE_BLOCK, MEL_CGI_PSTORE_ALL - $used), $m, $out);
    }
    mel_cgi_pstore_file($dir, 'console-ramoops-0.log', 'console', MEL_CGI_PSTORE_TAIL, $m, $out);
    mel_cgi_pstore_file($dir, 'pmsg.log', 'pmsg', MEL_CGI_PSTORE_TAIL, $m, $out);
}
