<?php
// «Отправить лог» on the Dune: the button of the settings screen and the last item of POP UP of the main screens of the
// catalog and of the tab "TV". The log is built, masked and sent by the CGI of the settings page (a=log_send, root: it
// reads the log of the page too), the same action as the phone; the plugin asks it by HTTP on 127.0.0.1
// (plugin_cgi_url) in the background and only waits for its JSON in tmp_dir (the contract: a=log_send in the head of
// cgi/settings.php). Required by main.php after view_setup.php; it requires platform.php (mel_sh_bounded, mel_sh_bg)
// itself. PHP 5.3.6,
// firmware API only; types (MelSlogJob): phpstan-types.neon.
//
// The flow: the window that asks (mel_slog_ask: over the settings screen the dialog of ours, over the rows the window
// of the shell), then mel_slog_go: the start (mel_slog_start) and the wait (mel_slog_wait_desc: the window of ours over
// the settings screen, mel_wait_open; the wait screen kscr: from the rows and the tab "TV", mel_ks_wait), its tick
// (mel_slog_tick) ends with the code (mel_slog_done_desc) or the reason (mel_slog_fail_desc). «Отмена» closes the
// wait, the job goes on; a start while it goes on shows it.
// The token of the page goes neither to the command nor to the log: only to the environment of the script and from
// there to the stdin of curl (-K -). The log: "slog: start from setup|catalog|tv", "slog: done <code> in N s",
// "slog: failed <err> (HTTP n) in N s", "slog: no answer in N s"; no token, no URL, no text of msg.

require_once dirname(__FILE__) . '/platform.php';

// Seconds the wait waits for the answer of the CGI; the watcher of the script kills it 10 s later.
if (!defined('MEL_SLOG_WAIT_S'))
    define('MEL_SLOG_WAIT_S', 150);
// The period of the ticks of the wait, ms: a tick is one stat of the answer file.
define('MEL_SLOG_TICK_MS', 1000);
// The script of the request (sh -c, POSIX), as MEL_LIB_HERE_SH: its watcher kills it at MEL_SLOG_WAIT_S + 10 s
// (mel_sh_bounded), curl bound to MEL_SLOG_WAIT_S too (an orphan of a killed script would go on). $MEL_U, the URL with
// the token, goes to curl as its config on stdin by echo (a builtin of every shell; printf is not one in mksh): it is
// in no command line. The token is 32 hex (mel_token_ok): no quote, no backslash in it. The answer to $MEL_O.p, renamed
// to $MEL_O whole; no answer (no httpd) leaves an empty one there.
if (!defined('MEL_SLOG_SH'))
    define('MEL_SLOG_SH', mel_sh_bounded(MEL_SLOG_WAIT_S + 10, 'echo "url = \"$MEL_U\"" | curl -sS -m ' .
        MEL_SLOG_WAIT_S . ' -X POST -d "from=dune" -K - -o "$MEL_O.p"; : >>"$MEL_O.p"; mv -f "$MEL_O.p" "$MEL_O"'));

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

// Start the send from $from (setup, catalog, tv) -> '' started (or the job going on - no answer of it yet and younger
// than MEL_SLOG_WAIT_S: that one; an answer there, read by no tick after a «Отмена», starts a new one), else the key of the error: slog_err_local (no tmp_dir, no plugin_cgi_url), err_setup_write (no token of the
// page, none could be made).
/**
 * @param string $from
 * @return string
 */
function mel_slog_start($from)
{
    $j = MelSlog::$job;
    clearstatcache();
    if ($j !== null && !is_file($j['out']) && time() - $j['t0'] < MEL_SLOG_WAIT_S)
    {
        mel_log("slog: start from $from, the job from {$j['from']} goes on");
        return '';
    }
    $tmp = mel_tmp_dir();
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
    mel_sh_bg(MEL_SLOG_SH, array('MEL_U' => rtrim($cgi, '/') . "/settings?t=$tok&a=log_send&ajax=1", 'MEL_O' => $out));
    MelSlog::$job = array('id' => $id, 'out' => $out, 't0' => time(), 'from' => $from);
    mel_log("slog: start from $from");
    return '';
}

// The description of the wait of the job going on (MelWaitDesc, kit_dlg.php): hourglass, «Отправляю лог», the time by
// the title from the start of the job (a wait opened again after «Отмена» goes on counting it, as the time of the job
// does), no bar, «Отмена» (RETURN presses it: the close, the job goes on, its answer shown to nobody).
/**
 * @param string $lang
 * @return array<string, mixed>
 */
function mel_slog_wait_desc($lang)
{
    return array('icon' => 'k_icon_hourglass', 'tone' => '', 'title' => mel_tr($lang, 'slog_wait'), 'bar' => false,
        'elapsed' => mel_tr($lang, 'ks_wait_elapsed'), 'tick' => 'mel_slog_tick', 'ms' => MEL_SLOG_TICK_MS,
        'data' => MelSlog::$job !== null ? MelSlog::$job['id'] : '',
        't0' => MelSlog::$job !== null ? MelSlog::$job['t0'] : null,
        'buttons' => array(array('id' => 'cancel', 'label' => mel_tr($lang, 'setup_cancel'), 'icon' => 'k_icon_x',
            'cancel' => true, 'log' => 'slog: cancelled, the job goes on')));
}

// The dialog of a send done (MelDlgDesc): the title «Лог отправлен», «Код: <code>» with its tip (what to do with the code;
// how long the log is kept, $days of the answer of the server - none of it for 0: the server sent none), Close.
/**
 * @param string $lang
 * @param string $code
 * @param int $days
 * @return array<string, mixed>
 */
function mel_slog_done_desc($lang, $code, $days)
{
    $tip = mel_tr($lang, 'slog_done_tip');
    if ($days > 0)
        $tip .= ' ' . str_replace('{days}', strval($days), mel_gc_plural($lang, $days, 'slog_done_days'));
    return array('icon' => 'k_icon_circle-check', 'tone' => 'ok', 'title' => mel_tr($lang, 'slog_done_title'),
        'text' => str_replace('{code}', $code, mel_tr($lang, 'slog_done_code')), 'tip' => $tip,
        'buttons' => array(array('label' => mel_tr($lang, 'close'), 'icon' => 'k_icon_x')));
}

// The dialog of a send that failed (MelDlgDesc): the title «Лог не отправлен», the reason $text, Close.
/**
 * @param string $lang
 * @param string $text
 * @return array<string, mixed>
 */
function mel_slog_fail_desc($lang, $text)
{
    return array('icon' => 'k_icon_circle-x', 'tone' => 'err', 'title' => mel_tr($lang, 'slog_err_title'),
        'text' => $text, 'buttons' => array(array('label' => mel_tr($lang, 'close'), 'icon' => 'k_icon_x')));
}

// A tick of the wait of job $data (its id) at $sec s (MelWaitTick, kit_dlg.php): no answer yet - wait on; the time of
// the job over - slog_err_wait; the answer {ok: true, code, days} - the dialog with the code and the days; {ok: false,
// msg} - msg as the reason; empty 2 s or less before the time of the job is over (curl gave up at -m) - slog_err_wait;
// anything else (not JSON, empty: the CGI said 403 or 500, httpd did not answer; the job not known: a restart of
// php_server) - slog_err_local. An answer read: its file removed, the job done.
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
    $wait = array('dialog' => mel_slog_fail_desc($lang, str_replace('{sec}', strval(MEL_SLOG_WAIT_S),
        mel_tr($lang, 'slog_err_wait'))));
    if (!is_file($j['out']))
    {
        if ($n < MEL_SLOG_WAIT_S)
            return array();
        MelSlog::$job = null;
        mel_log("slog: no answer in $n s");
        return $wait;
    }
    $body = strval(file_get_contents($j['out'], false, null, 0, 65536));
    unlink($j['out']);
    MelSlog::$job = null;
    if ($body === '' && $n >= MEL_SLOG_WAIT_S - 2)
    {
        mel_log("slog: no answer in $n s");
        return $wait;
    }
    $r = json_decode($body, true);
    if (is_array($r) && isset($r['ok'], $r['code']) && $r['ok'] === true && is_string($r['code']) && $r['code'] !== '')
    {
        mel_log("slog: done {$r['code']} in $n s");
        return array('dialog' => mel_slog_done_desc($lang, $r['code'],
            isset($r['days']) && is_int($r['days']) && $r['days'] > 0 ? $r['days'] : 0));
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

// «Отправить» from $from (setup, catalog, tv; a screen of "TV": tv): the start, then its wait - over the screen of record
// $scr (MelOvlScreen: the settings screen) the window of ours (mel_wait_open), with none the wait screen kscr: (over
// the rows, over the main screen of the shell from "TV"; mel_ks_wait). An error of the start is shown as that of a
// tick: slog_err_title, its text the reason - the dialog of ours over $scr, else the error screen kscr:.
/**
 * @param string $from
 * @param MelOvlScreen|null $scr
 * @return MelAction|null
 */
function mel_slog_go($from, $scr)
{
    $lang = mel_catv_lang();
    $err = mel_slog_start($from);
    if ($err !== '')
    {
        $d = mel_slog_fail_desc($lang, mel_tr($lang, $err));
        return $scr ? mel_dlg_open($scr, $d) : mel_ks_error($d);
    }
    $w = mel_slog_wait_desc($lang);
    return $scr ? mel_wait_open($scr, $w) : mel_ks_wait($w);
}

// slog_ask, slog_go of POP UP of a main screen of the catalog or of an EPF of "TV" (from): the window that asks, then
// mel_slog_go with no screen of record.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_slog_input($in, $control)
{
    $from = mel_catv_in($in, 'from');
    if ($control === 'slog_ask')
        return mel_slog_ask('slog_go', array('from' => $from), mel_catv_lang());
    return mel_slog_go(mel_tv_is_from($from) ? 'tv' : 'catalog', null);
}
