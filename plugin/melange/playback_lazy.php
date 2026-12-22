<?php
// Lazy episodes of a playlist under the player: mel_lazy_* - get_vod_stream_url (or get_vod_stream_info) of a lazy
// item's playback_url: an action below MEL_FW_NEXT_URL_R, else its handler run here and the URL of the episode, or
// the reply kept for lazy_reply; lazy_reply anew and the hold of a new vod_play after the stop.
// Needs playback.php (mel_vod, mel_credits), playback_lib.php (mel_lib_lazy, mel_lib_lazy_parse), online_play.php
// (mel_lpv_lazy), mel_class.php (Mel), main.php (mel_log, mel_handle_user_input, mel_now), dialogs.php (mel_error,
// mel_input, mel_stop_then), view_card.php (mel_oc_after_stop),
// common.php (mel_fw_r, MEL_FW_NEXT_URL_R, mel_cut, mel_mask). Reads and writes Mel (lazy_reply, vod); reads
// Mel::$settings, Mel::$t0. Functions are global; the require order is in main.php. Types in the PHPDoc:
// phpstan-types.neon of the repository.

// Operation $op (get_vod_stream_url, get_vod_stream_info; '' - lazy_reply anew, mel_lazy_replied) of lazy episode $pb
// -> array(url, markers if any: get_vod_stream_info only; call_plugin makes the reply of $op), else error_action. The URL: from
// MEL_FW_NEXT_URL_R, either operation of Debrid, TorrServer, Lampac, the disk - their handler runs here (mel_lazy_url);
// the playlist goes on, the shell writes the record of the episode by the uid of its item. Else, an older
// firmware: handle_user_input next / lp_next / lib_next, its new vod_play or dialog. A bad $pb (the key of a row of no
// infoHash with mode ts too: mel_rel_nf): the error.
/**
 * @param mixed $pb
 * @param string $op
 * @return MelAction|MelLazyUrl
 */
function mel_lazy_action($pb, $op = '')
{
    // get_vod_stream_info by its literal: the r22 API has no PLUGIN_OP_GET_VOD_STREAM_INFO.
    $info = $op === 'get_vod_stream_info';
    $here = ($op === PLUGIN_OP_GET_VOD_STREAM_URL || $info) && mel_fw_r() >= MEL_FW_NEXT_URL_R;
    // The sign of an item of a playlist that opens a new playlist (E1 of a season it has none of): ":new" in its link.
    $new = false;
    // An episode of "Онлайн" (online_play.php).
    if (is_string($pb) && strpos($pb, 'lampac_next:') === 0)
        $a = mel_lpv_lazy($pb, $here);
    // An episode of the disk (mel_lib_lazy_url).
    else if (is_string($pb) && strpos($pb, 'lib_next:') === 0)
        $a = mel_lib_lazy($pb, $here);
    else if (!is_string($pb) || !preg_match('/^aio_next:(' . MEL_DUNE_ID . '):(0|[1-9][0-9]{0,3}):([1-9][0-9]{0,4}):(' . MEL_REL_RE . '):(debrid|ts)(?::(new))?' .
        '(?::([a-z0-9]{8}))?$/D', $pb, $m) || ($m[5] === 'ts' && mel_rel_nf($m[4])))
    {
        mel_log('lazy: bad playback_url ' . (is_string($pb) ? mel_cut(mel_mask($pb), 100) : gettype($pb)));
        return mel_error('err_list_expired', '', true);
    }
    else
    {
        $new = isset($m[6]) && $m[6] === 'new';
        $prof = isset($m[7]) ? $m[7] : '';
        mel_log("lazy: S{$m[2]}E{$m[3]} hash={$m[4]} mode={$m[5]}" . ($prof !== '' ? " profile $prof" : '') .
            ($here ? ' -> the URL here' : ' -> handle_user_input next'));
        $a = mel_input('next', array('k' => $m[1], 's' => $m[2], 'e' => $m[3], 'h' => $m[4], 'm' => $m[5], 'p' => $prof));
    }
    if (!$here || $a[GuiAction::handler_string_id] !== PLUGIN_HANDLE_USER_INPUT_ACTION_ID)
        return $a;
    // The rest of the uid of the item of the episode (mel_vod_link): the infoHash of next, the key of the voice of
    // lp_next, the key of the copy in the link of the disk ('' - no link: E1 of a season after those of the playlist,
    // an item of no copy; the copy checked there of another key - the uid of another item).
    $p = $a[GuiAction::params];
    $c = $p['control_id'];
    if ($c === 'next')
        $rest = $p['h'];
    else if ($c === 'lib_next')
    {
        $lib = mel_lib_lazy_parse($pb);
        $rest = $lib ? $lib[5] : '';
    }
    else
        $rest = $p['key'];
    return mel_lazy_url($pb, $a, $info, $rest, $new);
}

// Action $a of a lazy episode (mel_lazy_action): of handle_user_input (next, lp_next, lib_next) - its handler run now
// (mel_lazy_url, mel_lazy_replied), its reply; else (the error of a bad link) as it is.
/**
 * @param MelAction|string $a
 * @return mixed
 */
function mel_lazy_run($a)
{
    return is_array($a) && $a[GuiAction::handler_string_id] === PLUGIN_HANDLE_USER_INPUT_ACTION_ID ?
        mel_handle_user_input((object) $a[GuiAction::params]) : $a;
}

// Lazy episode $pb of handle_user_input $a (next, lp_next, lib_next; mel_lazy_action) under the player, its handler
// run in get_vod_stream_url ($info false) or get_vod_stream_info ($info true), the same time of the operation
// (MEL_OP_BUDGET) -> of the item of its vod_play (a ready link, the uid of the lazy item): array(url), no markers
// (get_vod_stream_url has no place for them); array(url, markers if any) for get_vod_stream_info (PluginStreamInfo,
// literals: none in r22).
// Else (a window: a refusal, that of TorrServer or of the fallback links; markers for get_vod_stream_url,
// not linked, an item that opens a new playlist, an item of no link) the reply kept (Mel::$lazy_reply), held
// (mel_lazy_hold) from the start of this operation (Mel::$t0): the search is past -> error_action lazy_reply: it gives
// that reply, no second search. A URL the shell may start from the position of a resumed start (mel_lazy_restart) is
// that reply too, its vod_play after a stop. So are a window (of an item that opens a new playlist too) and an item of
// no link (mel_lazy_refused; the owner 22.12.2026): the player stopped, then the window over the screen under it - an
// episode started from it is a playback of its own, the shell writes its record. No menu_playback_finish comes after
// that stop (the shell r25 sends it only when the stop has no post_action or an error in it): the own card is made anew
// before the window (mel_oc_after_stop), the list by "Stop" of the window (mel_stop_finish).
// The line "play: ... linked=1, playlist N" of mel_play is no sign of a vod_play sent: "lazy: ... -> URL" or
// "lazy: ... -> stream info" is.
/**
 * @param string $pb
 * @param MelAction $a
 * @param bool $info
 * @param string $rest the rest of the uid of the item (mel_lazy_action)
 * @param bool $new the item opens a new playlist (E1 of a season the playlist has none of)
 * @return MelAction|MelLazyUrl
 */
function mel_lazy_url($pb, $a, $info = false, $rest = '', $new = false)
{
    $t = microtime(true);
    $p = $a[GuiAction::params];
    $ep = sprintf('S%02dE%02d', $p['s'], $p['e']);
    // The playlist playing (Mel::$vod), taken now. The vod_play of the handler not noted (false: mel_vod_note): its URL
    // given drops it, a new start notes it below.
    $vod = Mel::$vod;
    Mel::$vod = false;
    $r = mel_lazy_run($a);
    $it = mel_lazy_why($r, $rest !== '' ? mel_vod_uid($p['k'], $p['s'], $p['e'], $rest) : '', $info);
    if ($it !== MEL_LAZY_DIALOG && $new)
        $it = 'another season';
    else if ($it !== MEL_LAZY_DIALOG && $rest === '')
        $it = MEL_LAZY_NO_LINK;
    $stop = is_array($it) ? mel_lazy_restart($vod) : mel_lazy_refused($it, $r);
    if (is_array($it) && is_array($vod) && $stop === '')
    {
        // The position of a resumed start stays with the shell (its 'resumed' kept) until a new vod_play.
        Mel::$vod = array('resumed' => $vod['resumed'], 'credits' => mel_credits($it));
        // No markers: no key (as mel_play has its item; the shell plays {url} alone, next_probe_si 24.11.2026).
        $u = array('url' => $it[PluginVodSeriesInfo::playback_url]);
        if (isset($it[PluginVodSeriesInfo::markers]))
            $u['markers'] = $it[PluginVodSeriesInfo::markers];
        if ($info)
            mel_log(sprintf('lazy: %s -> stream info, %d markers, the playlist goes on, %.2f s', $ep,
                isset($u['markers']) ? count($u['markers']) : 0, microtime(true) - $t));
        else
            mel_log(sprintf('lazy: %s -> URL, the playlist goes on, %.2f s', $ep, microtime(true) - $t));
        return $u;
    }
    // Its vod_play goes to the shell, a new start (lazy_reply): noted now.
    $why = mel_vod_of($r);
    $win = $stop === MEL_LAZY_DIALOG;
    if ($stop !== '')
        mel_log(sprintf('lazy: %s -> a stop and %s (%s), %.2f s', $ep, $win ? 'its window' : 'a new start', $stop,
            microtime(true) - $t));
    else if (is_string($it))
        mel_log(sprintf('lazy: %s -> the old way (%s), %.2f s', $ep, $it, microtime(true) - $t));
    if ($why !== '')
        mel_log("lazy: $ep: its vod_play resumes: $why");
    // A window held too: the card anew reads the record of the episode stopped.
    $r = mel_lazy_hold($r, null, $win);
    if ($win)
        $r = mel_oc_after_stop($r, $p['k'], true);
    // Through handle_user_input (lazy_reply) only: stop_playback right in error_action hangs the player. The stop
    // waited for, then the vod_play from the item: the shell writes its record (next_probe S, Dune 24.11.2026).
    if ($stop !== '')
        $r = mel_stop_then($r);
    Mel::$lazy_reply = array('pb' => $pb, 't' => mel_now(), 'a' => $r);
    return mel_input('lazy_reply', array('pb' => $pb, 'ep' => $ep));
}

// The playlist playing as mel_lazy_url took it, $vod (Mel::$vod: why it started resumed, whether the item given last
// has closing credits; not an array: not known) -> why the URL of its next lazy item would start from that position:
// the shell keeps it until a new vod_play and moves to that item from it by the credits (their button, its timer),
// the URL given then - not the end of the file, P+/P- (the code of the shell r25). Then a stop and a new start: the
// vod_play of the handler from that item, from 0. Nothing known (a restart of php_server under the player) - the
// same: a stop more rather than a start from the middle. Else ''.
/**
 * @param MelVod|false|null $vod
 * @return string
 */
function mel_lazy_restart($vod)
{
    if (!is_array($vod))
        return 'nothing known of the playlist';
    return $vod['resumed'] !== '' && $vod['credits'] ? 'the credits of a resumed playlist' : '';
}

// Reply $r of a lazy episode that is no URL for the reason $it (mel_lazy_why; mel_lazy_url) -> $it when it goes after a
// stop: a window, an item of no link; '' - the old way: another reason, an error that stops the player itself.
/**
 * @param string $it
 * @param mixed $r
 * @return string
 */
function mel_lazy_refused($it, $r)
{
    if (!is_array($r) || ($it !== MEL_LAZY_DIALOG && $it !== MEL_LAZY_NO_LINK))
        return '';
    return $r[GuiAction::handler_string_id] === PLUGIN_SHOW_ERROR_ACTION_ID &&
        $r[GuiAction::data][PluginShowErrorActionData::stop_playback] ? '' : $it;
}

// The reasons of a stop (mel_lazy_refused): no vod_play in the reply (mel_lazy_why), a lazy item of no link
// (mel_lazy_url). In the log as they are.
define('MEL_LAZY_DIALOG', 'a dialog');
define('MEL_LAZY_NO_LINK', 'no link in the item');

// Reply $r of a lazy episode of uid $uid (mel_lazy_url) -> the item of the episode in its vod_play when that is a URL
// for get_vod_stream_url ($info false: not with markers, they would be lost) or for get_vod_stream_info ($info true: it
// carries them), else why not.
/**
 * @param mixed $r
 * @param string $uid
 * @param bool $info
 * @return array<string, mixed>|string
 */
function mel_lazy_why($r, $uid, $info = false)
{
    if (!is_array($r) || !isset($r[GuiAction::handler_string_id]) || $r[GuiAction::handler_string_id] !== PLUGIN_VOD_PLAY_ACTION_ID)
        return MEL_LAZY_DIALOG;
    $v = $r[GuiAction::data][PluginVodPlayActionData::vod_info];
    $ser = $v[PluginVodInfo::series][$v[PluginVodInfo::initial_series_ndx]];
    if (!isset($ser[PluginVodSeriesInfo::recent_uid]))
        return 'not linked';
    if ($ser[PluginVodSeriesInfo::recent_uid] !== $uid)
        return 'the uid of another item';
    if (!$info && isset($ser[PluginVodSeriesInfo::markers]))
        return 'markers ' . count($ser[PluginVodSeriesInfo::markers]);
    return $ser[PluginVodSeriesInfo::playback_url_is_stream_url] === true ? $ser : 'no stream URL';
}

// Seconds a reply kept by mel_lazy_url waits for its lazy_reply (the shell runs error_action at once).
define('MEL_LAZY_REPLY_MAX', 120);

// handle_user_input lazy_reply of lazy episode $in->pb, $in->ep "S03E02" (mel_lazy_url) -> the reply kept for it, once,
// as it is (held in its get_vod_stream_url or _info). None (a restart of php_server, another episode, older than
// MEL_LAZY_REPLY_MAX either way: the clock may go back) - its handler anew, as get_vod_stream_url of an older firmware
// has it (mel_lazy_action), held from now (mel_lazy_hold).
/**
 * @param stdClass $in
 * @return mixed
 */
function mel_lazy_replied($in)
{
    $k = Mel::$lazy_reply;
    Mel::$lazy_reply = null;
    $pb = isset($in->pb) && is_string($in->pb) ? $in->pb : '';
    $ep = isset($in->ep) && is_string($in->ep) ? mel_cut($in->ep, 12) : '?';
    $ago = $k ? mel_now() - $k['t'] : 0;
    if ($k && $k['pb'] === $pb && abs($ago) <= MEL_LAZY_REPLY_MAX)
    {
        mel_log(sprintf('lazy: the reply kept, %s, %.1f s ago', $ep, $ago));
        return $k['a'];
    }
    mel_log("lazy: no reply kept for $ep -> its handler anew");
    return mel_lazy_hold(mel_lazy_run(mel_lazy_action($pb)));
}

// Seconds from the start of the operation (Mel::$t0) a lazy episode under the player answers a new vod_play in, at the
// soonest: the native writes the record of the episode stopped ~0.9 s past its stop, and a vod_play before that takes
// it without recent_uid - the record is dropped (Dune 21.11.2026). Only a reply of handle_user_input (mel_lazy_hold):
// the URL of get_vod_stream_url or _info (mel_lazy_url) keeps the vod_info, the record is not dropped. Tests define it first.
if (!defined('MEL_NEXT_MIN'))
    define('MEL_NEXT_MIN', 1.5);

// Tests define their own mel_lazy_now() and mel_lazy_wait(): the clock of mel_lazy_hold (against Mel::$t0) and its
// wait.
if (!function_exists('mel_lazy_now'))
{
    /**
     * @return float
     */
    function mel_lazy_now()
    {
        return microtime(true);
    }
}
if (!function_exists('mel_lazy_wait'))
{
    /**
     * @param int $us
     * @return void
     */
    function mel_lazy_wait($us)
    {
        usleep($us);
    }
}

// Reply $a of handle_user_input of a lazy episode under the player (next, lp_next, lib_next, lazy_reply anew; the reply
// kept by mel_lazy_url; not its URL): a vod_play not sooner than MEL_NEXT_MIN from the start of the operation (Mel::$t0;
// $t0 given: that start - the operation that opened the window of the fallback links, mel_fb_step), a line; a dialog,
// a start 0 (none known), an operation longer already - at once ($any: a dialog waits too). At most MEL_NEXT_MIN: the clock may go back (NTP).
// -> $a.
/**
 * @param mixed $a
 * @param float|null $t0
 * @param bool $any
 * @return mixed
 */
function mel_lazy_hold($a, $t0 = null, $any = false)
{
    $t0 = floatval($t0 !== null ? $t0 : Mel::$t0);
    if (!is_array($a) || !isset($a[GuiAction::handler_string_id]) ||
        (!$any && $a[GuiAction::handler_string_id] !== PLUGIN_VOD_PLAY_ACTION_ID) || $t0 <= 0)
        return $a;
    $left = min(MEL_NEXT_MIN - (mel_lazy_now() - $t0), MEL_NEXT_MIN);
    if ($left > 0)
    {
        mel_log(sprintf('lazy: waits %d ms for the record of the episode stopped', $left * 1000));
        mel_lazy_wait(intval($left * 1000000));
    }
    return $a;
}
