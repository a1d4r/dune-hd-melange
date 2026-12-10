<?php
// «Отправить лог» on the Dune: the button of the settings screen and the last item of POP UP of the main screens of the
// catalog and of the tab "TV". The log is built, masked and sent by the CGI of the settings page (a=log_send, root: it
// reads the log of the page too), the same action as the phone; the plugin asks it by HTTP on 127.0.0.1
// (plugin_cgi_url) in the background and only waits for its JSON in tmp_dir: {ok: true, code, days} or {ok: false,
// err, status, msg} (msg: the text of the failure in the language of the Dune, said as it is). Required by main.php
// after view_setup.php. PHP 5.3.6, firmware API only; types (MelSlogJob): phpstan-types.neon.
//
// The flow: the window that asks (mel_slog_ask: over the settings screen the dialog of ours, over the rows the window
// of the shell), then the start (mel_slog_start) and the wait (mel_slog_wait_desc: the window of ours over the settings
// screen, mel_wait_open; the wait screen kscr: from the rows and the tab "TV", mel_ks_wait), its tick (mel_slog_tick)
// ends with the code or the reason. «Отмена» closes the wait, the job goes on; a start while it goes on shows it.
// The token of the page goes neither to the command nor to the log: only to the environment of the script and from
// there to the stdin of curl (-K -). The log: "slog: start from setup|catalog|tv", "slog: done <code> in N s",
// "slog: failed <err> (HTTP n) in N s", "slog: no answer in N s"; no token, no URL, no text of msg.

// Seconds the wait waits for the answer of the CGI; the watcher of the script kills it 10 s later.
if (!defined('MEL_SLOG_WAIT_S'))
    define('MEL_SLOG_WAIT_S', 150);
// The period of the ticks of the wait, ms: a tick is one stat of the answer file.
define('MEL_SLOG_TICK_MS', 1000);
// The script of the request (sh -c, POSIX), as MEL_LIB_HERE_SH: its watcher kills it at MEL_SLOG_WAIT_S + 10 s (no
// timeout(1): which one PATH finds is not known), curl bound to MEL_SLOG_WAIT_S too (an orphan of a killed script would
// go on). $MEL_U, the URL with the token, goes to curl as its config on stdin by printf (a builtin): it is in no
// command line. The answer to $MEL_O.p, renamed to $MEL_O whole; no answer (no httpd) leaves an empty one there.
if (!defined('MEL_SLOG_SH'))
    define('MEL_SLOG_SH',
        '( for i in ' . implode(' ', range(1, MEL_SLOG_WAIT_S + 10)) . '; do sleep 1; done; kill -9 $$ ) & ' .
        'w=$!; printf \'url = "%s"\n\' "$MEL_U" | curl -sS -m ' . MEL_SLOG_WAIT_S .
        ' -X POST -d "from=dune" -K - -o "$MEL_O.p"; : >>"$MEL_O.p"; mv -f "$MEL_O.p" "$MEL_O"; kill $w');

class MelSlog
{
    // The job going on (one per php_server): id, out (the answer file), t0 (time() of the start), from (setup,
    // catalog, tv). null: none.
    /** @var MelSlogJob|null */
    public static $job = null;
}

// The item «Отправить лог» of POP UP of screen $from (a main screen of the catalog, an EPF of "TV": "tv:<id>").
/**
 * @param string $from
 * @param string $lang
 * @return array<string, mixed>
 */
function mel_slog_menu_item($from, $lang)
{
    return array(
        GuiMenuItemDef::caption => mel_tr($lang, 'slog_item'),
        GuiMenuItemDef::icon_url => 'gui_skin://small_icons/web_browser.aai',
        GuiMenuItemDef::action => mel_input('slog_ask', array('from' => $from)));
}

// The window that asks before the send: what the log has and how long it is kept; «Отправить» - input $control with
// $params, «Отмена» and RETURN only close.
/**
 * @param string $control
 * @param array<string, string> $params
 * @param string $lang
 * @return MelAction
 */
function mel_slog_ask($control, $params, $lang)
{
    return mel_ask(mel_tr($lang, 'slog_ask_title'), array(mel_tr($lang, 'slog_ask_text')), 'k_icon_files', '',
        array(mel_btn(mel_tr($lang, 'slog_send'), 'k_icon_check', mel_input($control, $params)),
        mel_btn(mel_tr($lang, 'setup_cancel'), 'k_icon_x')), mel_tr($lang, 'slog_ask_tip'));
}

// Start the send from $from (setup, catalog, tv) -> '' started (or the job going on, younger than MEL_SLOG_WAIT_S: that
// one), else the key of the error: slog_err_local (no tmp_dir, no plugin_cgi_url), err_setup_write (no token of the
// page, none could be made).
/**
 * @param string $from
 * @return string
 */
function mel_slog_start($from)
{
    $j = MelSlog::$job;
    if ($j !== null && time() - $j['t0'] < MEL_SLOG_WAIT_S)
    {
        mel_log("slog: start from $from, the job from {$j['from']} goes on");
        return '';
    }
    $tmp = isset(DuneSystem::$properties['tmp_dir_path']) ? rtrim(strval(DuneSystem::$properties['tmp_dir_path']), '/') : '';
    $cgi = isset(DuneSystem::$properties['plugin_cgi_url']) ? strval(DuneSystem::$properties['plugin_cgi_url']) : '';
    if ($tmp === '' || $cgi === '' || (!is_dir($tmp) && !mkdir($tmp, 0755, true)))
    {
        mel_log("slog: start from $from: no tmp_dir or plugin_cgi_url");
        return 'slog_err_local';
    }
    $tok = mel_setup_token(false);
    if ($tok === '')
    {
        mel_log("slog: start from $from: no token of the page");
        return 'err_setup_write';
    }
    foreach ((array) glob("$tmp/slog_*") as $old)
    {
        if (is_string($old))
            unlink($old);
    }
    $id = getmypid() . '_' . str_replace('.', '', uniqid('', true));
    $out = "$tmp/slog_$id";
    putenv('MEL_U=' . rtrim($cgi, '/') . "/settings?t=$tok&a=log_send&ajax=1");
    putenv('MEL_O=' . $out);
    exec('sh -c ' . escapeshellarg(MEL_SLOG_SH) . ' </dev/null >/dev/null 2>&1 &');
    putenv('MEL_U');
    putenv('MEL_O');
    MelSlog::$job = array('id' => $id, 'out' => $out, 't0' => time(), 'from' => $from);
    mel_log("slog: start from $from");
    return '';
}

// The description of the wait of the job going on (MelWaitDesc, kit_dlg.php): hourglass, «Отправляю лог», the time by
// the title, no bar, «Отмена» (RETURN presses it: the close, the job goes on, its answer shown to nobody).
/**
 * @param string $lang
 * @return array<string, mixed>
 */
function mel_slog_wait_desc($lang)
{
    return array('icon' => 'k_icon_hourglass', 'tone' => '', 'title' => mel_tr($lang, 'slog_wait'), 'bar' => false,
        'elapsed' => mel_tr($lang, 'ks_wait_elapsed'), 'tick' => 'mel_slog_tick', 'ms' => MEL_SLOG_TICK_MS,
        'data' => MelSlog::$job !== null ? MelSlog::$job['id'] : '',
        'buttons' => array(array('id' => 'cancel', 'label' => mel_tr($lang, 'setup_cancel'), 'icon' => 'k_icon_x',
            'cancel' => true, 'log' => 'slog: cancelled, the job goes on')));
}

// The dialog of a send that failed (MelDlgDesc): the title «Лог не отправлен», the reason $text, OK.
/**
 * @param string $lang
 * @param string $text
 * @return array<string, mixed>
 */
function mel_slog_fail_desc($lang, $text)
{
    return array('icon' => 'k_icon_triangle-alert', 'tone' => 'err', 'title' => mel_tr($lang, 'slog_err_title'),
        'text' => $text, 'buttons' => array(array('label' => 'OK', 'icon' => 'k_icon_check')));
}

// A tick of the wait of job $data (its id) at $sec s (MelWaitTick, kit_dlg.php): no answer yet - wait on; the time of
// the job over - slog_err_wait; the answer {ok: true, code} - the dialog with the code; {ok: false, msg} - msg as the
// reason; anything else (not JSON, empty: the CGI said 403 or 500, httpd did not answer; the job not known: a restart
// of php_server) - slog_err_local. An answer read: its file removed, the job done.
/**
 * @param mixed $data
 * @param int $sec
 * @return array<string, mixed>
 */
function mel_slog_tick($data, $sec)
{
    $lang = mel_catv_lang();
    $j = MelSlog::$job;
    if ($j === null || $j['id'] !== $data)
    {
        mel_log('slog: no job of this wait');
        return array('dialog' => mel_slog_fail_desc($lang, mel_tr($lang, 'slog_err_local')));
    }
    $n = time() - $j['t0'];
    clearstatcache();
    if (!is_file($j['out']))
    {
        if ($n < MEL_SLOG_WAIT_S)
            return array();
        MelSlog::$job = null;
        mel_log("slog: no answer in $n s");
        return array('dialog' => mel_slog_fail_desc($lang, str_replace('{sec}', strval(MEL_SLOG_WAIT_S),
            mel_tr($lang, 'slog_err_wait'))));
    }
    $body = strval(file_get_contents($j['out'], false, null, 0, 65536));
    unlink($j['out']);
    MelSlog::$job = null;
    $r = json_decode($body, true);
    if (is_array($r) && isset($r['ok'], $r['code']) && $r['ok'] === true && is_string($r['code']) && $r['code'] !== '')
    {
        mel_log("slog: done {$r['code']} in $n s");
        return array('dialog' => array('icon' => 'k_icon_circle-check', 'tone' => 'ok',
            'title' => mel_tr($lang, 'slog_done_title'),
            'text' => str_replace('{code}', $r['code'], mel_tr($lang, 'slog_done_code')),
            'tip' => mel_tr($lang, 'slog_done_tip'), 'buttons' => array(array('label' => 'OK', 'icon' => 'k_icon_check'))));
    }
    if (is_array($r) && isset($r['ok'], $r['msg']) && $r['ok'] === false && is_string($r['msg']) && trim($r['msg']) !== '')
    {
        $err = isset($r['err']) && is_string($r['err']) && preg_match('/^[a-z]+$/D', $r['err']) ? $r['err'] : '?';
        $st = isset($r['status']) && is_int($r['status']) ? $r['status'] : 0;
        mel_log("slog: failed $err (HTTP $st) in $n s");
        return array('dialog' => mel_slog_fail_desc($lang, trim($r['msg'])));
    }
    mel_log('slog: failed, no answer of the CGI (' . strlen($body) . " bytes) in $n s");
    return array('dialog' => mel_slog_fail_desc($lang, mel_tr($lang, 'slog_err_local')));
}

// slog_ask, slog_go of POP UP of a main screen of the catalog or of an EPF of "TV" (from): the window that asks, then
// the start and the wait screen (mel_ks_wait: over the rows, over the main screen of the shell from "TV"); an error of
// the start - the window of the shell.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_slog_input($in, $control)
{
    $from = mel_catv_in($in, 'from');
    $lang = mel_catv_lang();
    if ($control === 'slog_ask')
        return mel_slog_ask('slog_go', array('from' => $from), $lang);
    $err = mel_slog_start(mel_tv_is_from($from) ? 'tv' : 'catalog');
    if ($err !== '')
        return mel_error($err);
    return mel_ks_wait(mel_slog_wait_desc($lang));
}
