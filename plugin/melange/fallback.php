<?php
// Fallback links: when the add-on of a Debrid row gave no video, the same file on the same service from other add-ons
// (streamData.sources[].url of a patched AIOStreams build), tried one a tick in a waiting window («Запуск через
// Debrid»: «Comet не отдал видео, пробуем Torrentio…», «Отмена»): over the list of releases the window of ours
// (mel_fb_kit), under the player and from "Continue" the dialog of the shell; one that gives a stream plays, all
// refused - the dialog of the refusal of the row (mel_pre_failed) with the add-ons named. The step (mel_fb_step) knows
// no window: the dialog of the shell takes it by mel_fb_tick, the window of ours by name (mel_fb_kit_tick, MelWaitTick).
// The URLs carry keys of the Debrid (Torrentio: in the path): in Mel::$fb only, never logged, never in params (the
// index of the link there).
// Reads and writes Mel::$fb (MelFb), Mel::$alt (mel_kept_start); reads Mel::$state, Mel::$settings, Mel::$t0.
// Functions are global; the require order is in main.php. Types in the PHPDoc: phpstan-types.neon of the repository.

// --- The links. Upstream AIOStreams has no such field; the patched build gives a url only of a copy of the file on
// streamData.service.id of the row and other than its url, at most 3, none of P2P rows and with the proxy of the user.

// The check of a fallback link: total s at most (connect MEL_PRE_CONNECT).
define('MEL_FB_TOTAL', 10);
// Fallback links of a row at most (the server gives 3 too).
define('MEL_FB_MAX', 3);

// The fallback links of row $r (the copy that starts, after mel_row_pick): the http(s) url of its
// streamData.sources, in their order, those whose add-on said the file is cached on the service of the row first;
// not the url of the row, a link once (cached if an add-on of any of its copies said so); at most MEL_FB_MAX. Sources
// go as in mel_addons: MEL_ADDONS_SCAN at most, only an object with a visible string name. No service of the row: none.
/**
 * @param MelRow $r
 * @return list<MelFbLink>
 */
function mel_fb_links($r)
{
    $sd = mel_arr($r['raw'], 'streamData');
    $svc = mel_str(mel_arr($sd, 'service'), 'id');
    if ($svc === '')
        return array();
    $links = array();
    $n = 0;
    foreach (mel_arr($sd, 'sources') as $it)
    {
        if (++$n > MEL_ADDONS_SCAN)
            break;
        if (!is_array($it) || !isset($it['addon']) || !is_string($it['addon']))
            continue;
        $name = mel_addon_name($it['addon']);
        $url = mel_str($it, 'url');
        if ($name === '' || !preg_match('~^https?://~', $url) || $url === $r['url'])
            continue;
        $cached = false;
        if (isset($it['cached']) && is_array($it['cached']))
        {
            foreach (array_slice($it['cached'], 0, MEL_ADDONS_SCAN) as $id)
                $cached = $cached || (is_string($id) && $id === $svc);
        }
        if (isset($links[$url]))
            $links[$url]['cached'] = $links[$url]['cached'] || $cached;
        else
            $links[$url] = array('addon' => mel_cut($name, 60), 'url' => $url, 'cached' => $cached);
    }
    $first = array();
    $rest = array();
    foreach ($links as $link)
    {
        if ($link['cached'])
            $first[] = $link;
        else
            $rest[] = $link;
    }
    return array_slice(array_merge($first, $rest), 0, MEL_FB_MAX);
}

// Whether check $pre (mel_precheck) of a link is its refusal, the next link tried then: any placeholder; unclear of
// HTTP 400 and up or of an error of curl of the network or a timeout (5, 6, 7, 18, 28, 52, 56). Not: a stream; unclear
// of another code (2xx, 3xx: "not a placeholder", "Location not http(s)") - it plays as before; of another error of
// curl (TLS of the firmware: 35, 60, 77 - its CA bundle lacks roots, 60 before the clock is set; the player has a TLS
// of its own, the video may go); "no time" - nothing more is tried.
/**
 * @param MelPrecheck $pre
 * @return bool
 */
function mel_fb_refused($pre)
{
    if ($pre['class'] !== 'unclear')
        return $pre['class'] === 'placeholder';
    return preg_match('/^curl (5|6|7|18|28|52|56):/', $pre['why']) ||
        (preg_match('/^HTTP ([0-9]+)/', $pre['why'], $m) && intval($m[1]) >= 400);
}

// The reason of the dialog when all links refused, of check $pre of the link of the row (refused, mel_fb_refused):
// a placeholder as it is; unclear - the general placeholder (the add-on of the row named in it), its why the detail.
/**
 * @param MelPrecheck $pre
 * @return MelPreFail
 */
function mel_fb_reason($pre)
{
    if ($pre['class'] === 'placeholder')
        return $pre;
    return array('class' => 'placeholder', 'key' => 'err_pre_placeholder',
        'detail' => $pre['class'] === 'unclear' ? $pre['why'] : '', 'note' => '');
}


// --- The window and its ticks.

// The waiting window ticks every this many ms (a tick is a check itself).
define('MEL_FB_TICK_MS', 100);

// Add-on $addon as the window and the dialog name it (mel_pre_addon); none left - "Debrid".
/**
 * @param string $addon
 * @return string
 */
function mel_fb_name($addon)
{
    $name = mel_pre_addon($addon);
    return $name !== '' ? $name : 'Debrid';
}

// Add-ons $addons (raw names) as the window and the log name them: "Comet, Torrentio".
/**
 * @param list<string> $addons
 * @return string
 */
function mel_fb_names($addons)
{
    $out = array();
    foreach ($addons as $a)
        $out[] = mel_fb_name($a);
    return implode(', ', $out);
}

// «Не отдали видео: Comet, Torrentio» of add-ons $addons (raw names), under the reason of the dialog (mel_pre_failed).
/**
 * @param string $lang
 * @param list<string> $addons
 * @return string
 */
function mel_fb_refused_line($lang, $addons)
{
    return str_replace('{addons}', mel_fb_names($addons), mel_tr($lang, 'pre_refused'));
}

// «<add-on> не отдал видео, пробуем <next>…» of add-on $addon refused, add-on $next of the next link. A name
// cut by mel_pre_addon ends in "...": the "…" of the line after it goes, one ellipsis.
/**
 * @param string $lang
 * @param string $addon
 * @param string $next
 * @return string
 */
function mel_fb_line($lang, $addon, $next)
{
    $nx = mel_fb_name($next);
    $line = mel_tr($lang, 'fb_line');
    if (substr($nx, -3) === '...' && substr($line, -3) === "\xE2\x80\xA6")
        $line = substr($line, 0, -3);
    return str_replace(array('{addon}', '{next}'), array(mel_fb_name($addon), $nx), $line);
}

// Controls of the window: line $line as two labels of mel_dialog_lines (two long names do not fit one line of the
// dialog, the shell would cut it in the middle; names cut by mel_pre_addon - two lines at most), the second '' of a
// line that fits one: as many controls every tick (reset_controls), the height of the window and the place of
// «Отмена» stay; «Отмена» (fb_cancel of params $p).
/**
 * @param string $lang
 * @param string $line
 * @param array<string, string> $p
 * @return list<array<string, mixed>>
 */
function mel_fb_defs($lang, $line, $p)
{
    $defs = array();
    foreach (array_pad(array_slice(mel_dialog_lines($line), 0, 2), 2, '') as $l)
        $defs[] = mel_ctl('', GUI_CONTROL_LABEL, array(GuiLabelDef::caption => $l));
    $defs[] = mel_ctl('cancel', GUI_CONTROL_BUTTON, array(GuiButtonDef::caption => mel_tr($lang, 'fb_cancel'),
        GuiButtonDef::width => 300, GuiButtonDef::push_action => mel_input('fb_cancel', $p)));
    return $defs;
}

// Actions of the window of params $p: the timer - the tick, «Подождите» of the shell after MEL_WAIT_DELAY as the
// ticks of the kit (a check up to MEL_FB_TOTAL s and the start after it pass MEL_DELAY_INPUT); RETURN - the cancel
// (the window does not close by it).
/**
 * @param array<string, string> $p
 * @return array<string, MelAction>
 */
function mel_fb_acts($p)
{
    return array(GUI_EVENT_TIMER => mel_input('fb_tick', $p, MEL_WAIT_DELAY),
        GUI_EVENT_KEY_RETURN => mel_input('fb_cancel', $p));
}

// Params of a tick or the cancel of input $in: rid of the list, n the index of the next link, t time() of the open,
// l 1 under the player; null - junk.
/**
 * @param stdClass $in
 * @return array<string, string>|null
 */
function mel_fb_params($in)
{
    $p = array();
    foreach (array('rid' => '/^[0-9a-f]{12}$/D', 'n' => '/^[0-9]{1,2}$/D', 't' => '/^[0-9]{1,12}$/D',
        'l' => '/^[01]$/D') as $k => $re)
    {
        if (!isset($in->$k) || !is_string($in->$k) || !preg_match($re, $in->$k))
            return null;
        $p[$k] = $in->$k;
    }
    return $p;
}

// Whether the start of list $rid came from it ($from, as of mel_play) and it is the list on screen (Mel::$state of that
// rid): not from "Continue" (from '') nor under the player (a list of its own rid, not the one on screen).
/**
 * @param string $rid
 * @param string $from
 * @return bool
 */
function mel_fb_on_list($rid, $from)
{
    return $from === $rid && Mel::$state && Mel::$state['rid'] === $rid;
}

// Add-on $addon (raw name) refused on the start of $fb: in its refused. Every refusal is written here (the add-on of
// the row, mel_fb_open; a fallback link, mel_fb_step). A start of the list on screen (from: its rid; Mel::$state of
// that rid) - «<add-on>: не отдал видео» in its errors too, seen there after the playback (a link played or none):
// in Mel::$state only, never the copy of $fb (mel_kept_start notes Mel::$state of the rid), a new request of the list
// has it no more; a line there already (a start again) not twice (mel_errors_add). Under the player (a list of its own
// rid) and from "Continue" (from '', Mel::$state of the same rid but no screen of it) nothing.
/**
 * @param MelFb $fb
 * @param string $addon
 * @return void
 */
function mel_fb_refuse(&$fb, $addon)
{
    $fb['refused'][] = $addon;
    // Mel::$state checked by mel_fb_on_list: again for the type.
    if (!mel_fb_on_list($fb['st']['rid'], $fb['from']) || !Mel::$state)
        return;
    $line = str_replace('{addon}', mel_fb_name($addon), mel_tr(mel_st_lang($fb['st']), 'fb_err_line'));
    mel_errors_add(Mel::$state['errors'], $line);
}

// The start of row $r of list $st refused by its add-on (check $pre, mel_fb_refused), $links its fallback links (one at
// least; $pos, $lazy, $from of mel_play): Mel::$fb (the reason of the dialog of all refused ready: mel_fb_reason; under
// the player the start of this operation, Mel::$t0, for mel_lazy_hold of the start), the waiting window with the first
// one named - over the list on screen it was started from the window of ours (mel_fb_kit; the owner 06.12.2026: the
// waits over the list are of ours since 27.11, as that of TorrServer), else or not opened the dialog of the shell.
/**
 * @param MelState $st
 * @param MelRow $r
 * @param int $pos
 * @param bool $lazy
 * @param MelPrecheck $pre
 * @param list<MelFbLink> $links
 * @param string $from
 * @return MelAction
 */
function mel_fb_open($st, $r, $pos, $lazy, $pre, $links, $from)
{
    $t = time();
    $sel = mel_row_index($st, $r);
    $fb = array('st' => $st, 'r' => $r, 'sel' => $sel, 'pos' => $pos, 'lazy' => $lazy, 'from' => $from,
        'pre' => mel_fb_reason($pre), 'links' => $links, 'n' => 0, 'refused' => array(), 't' => $t,
        't0' => $lazy ? floatval(Mel::$t0) : 0.0);
    mel_fb_refuse($fb, $r['addon']);
    Mel::$fb = $fb;
    $more = array();
    foreach ($links as $l)
        $more[] = mel_fb_name($l['addon']) . ($l['cached'] ? ' (cached)' : '');
    mel_log(sprintf('fallback: %s, row %d, %s refused (%s), %d more: %s', mel_ep_tag($st), $sel, mel_fb_name($r['addon']),
        $pre['class'] === 'placeholder' ? $pre['key'] : ($pre['class'] === 'unclear' ? $pre['why'] : '-'), count($links),
        implode(', ', $more)));
    $p = array('rid' => $st['rid'], 'n' => '0', 't' => strval($t), 'l' => $lazy ? '1' : '0');
    $lang = mel_st_lang($st);
    $line = mel_fb_line($lang, $r['addon'], $links[0]['addon']);
    $kit = !$lazy && mel_fb_on_list($st['rid'], $from) ? mel_fb_kit($lang, $line, $p) : null;
    if ($kit)
        return $kit;
    return mel_shell_wait_open($lang, mel_fb_defs($lang, $line, $p), mel_fb_acts($p), 'fb_wait', MEL_FB_TICK_MS, true);
}

// The waiting window of ours (mel_wait_open, kit_dlg.php) over the screen of the live list (mel_gc_scr_live, its last
// cursor: the start came by its input), params $p of the first tick: the title «Запуск через Debrid», line $line as its
// stage, one button «Отмена» (RETURN presses it) - what the dialog of the shell has (the owner 06.12.2026, decision 2a:
// no facts of the row, no time; no bar: nothing to measure); a tick every MEL_FB_TICK_MS (a tick is a check itself).
// «Отмена» comes after the close (fb_cancel with kit), the params of the last tick kept for the list (mel_wt_done). Not
// opened: null.
/**
 * @param string $lang
 * @param string $line
 * @param array<string, string> $p
 * @return MelAction|null
 */
function mel_fb_kit($lang, $line, $p)
{
    list($scr) = mel_gc_scr_live(Mel::$state, null);
    return mel_wait_open($scr, array('icon' => 'k_icon_monitor-play', 'title' => mel_tr($lang, 'fb_wait'),
        'stage' => $line, 'bar' => false, 'tick' => 'mel_fb_kit_tick', 'data' => $p, 'ms' => MEL_FB_TICK_MS,
        'buttons' => array(array('id' => 'cancel', 'label' => mel_tr($lang, 'fb_cancel'), 'icon' => 'k_icon_x',
            'cancel' => true, 'act' => mel_input('fb_cancel', array('rid' => $p['rid'], 'kit' => '1'))))));
}

// The tick of the window of ours (mel_fb_kit): the step (mel_fb_step); its dialog (all refused, the list expired) with
// the head of the list anew when the count of its errors changed (mel_fb_head) - the refusals of this start.
/**
 * @param array<string, string> $p
 * @param int $sec
 * @return array{post: MelAction}|array{dialog: array<string, mixed>, shell: MelAction, then?: MelAction}|array{stage: string, data: array<string, string>}
 */
function mel_fb_kit_tick($p, $sec)
{
    $r = mel_fb_step($p, $sec);
    $head = isset($r['dialog']) ? mel_fb_head($p['rid']) : null;
    if ($head)
        $r['then'] = $head;
    return $r;
}

// The head of the list of rid $rid on screen (Mel::$state) with «Ошибки: N» anew when the refusals of the add-ons
// (mel_fb_refuse) changed the count drawn (mel_gc_head_act); else, or another list, null. The window of ours opens over
// the list of the start only (mel_fb_open): that list is $rid. The ends over the list that are no playback (back from
// the player redraws it itself).
/**
 * @param string $rid
 * @return MelAction|null
 */
function mel_fb_head($rid)
{
    return mel_fb_on_list($rid, $rid) ? mel_gc_head_act(Mel::$state, 'fallback') : null;
}

// One step of the links of Mel::$fb, the tick of a wait window (MelWaitTick, kit_dlg.php; the dialog of the shell by
// mel_fb_tick), $sec s after its open; data $p as mel_fb_params. Not the start of Mel::$fb (rid, t) or not its next
// link (n) -> the end, "the list expired" (under the player with its stop). Else the check of link n: no refusal - it
// plays (mel_kept_start: the copy of the row with its URL; under the player held, mel_lazy_hold); refused, links
// left - the line of the next one and the data of its tick; the last refused - the dialog of the refusal of the row
// (mel_pre_failed: its reason, the add-ons refused named). Every end forgets Mel::$fb.
/**
 * @param array<string, string> $p
 * @param int $sec
 * @return array{post: MelAction}|array{dialog: array<string, mixed>, shell: MelAction}|array{stage: string, data: array<string, string>}
 */
function mel_fb_step($p, $sec)
{
    $fb = Mel::$fb;
    if (!$fb || $p['rid'] !== $fb['st']['rid'] || intval($p['t']) !== $fb['t'] || intval($p['n']) !== $fb['n'] ||
        !isset($fb['links'][$fb['n']]))
    {
        mel_log('fallback: tick of no start');
        Mel::$fb = null;
        return mel_wait_end(mel_error('err_list_expired', '', $p['l'] === '1'));
    }
    $l = $fb['links'][$fb['n']];
    $n = $fb['n'] + 1;
    $fb['n'] = $n;
    Mel::$fb = $fb;
    mel_log(sprintf('fallback: %s, link %d of %d', mel_fb_name($l['addon']), $n, count($fb['links'])));
    $pre = mel_precheck($l['url'], MEL_FB_TOTAL);
    if (!mel_fb_refused($pre))
    {
        mel_log('fallback: ' . mel_fb_name($l['addon']) . ' -> the player');
        $r = $fb['r'];
        $r['url'] = $l['url'];
        Mel::$fb = null;
        $a = mel_kept_start($fb['st'], $r, $fb['sel'], $fb['pos'], $fb['lazy'], $pre, $fb['from']);
        // Under the player its vod_play not sooner than MEL_NEXT_MIN from the operation that opened the window (a link
        // that plays at once comes before the native writes the record of the episode stopped): mel_lazy_hold.
        return mel_wait_end($fb['lazy'] ? mel_lazy_hold($a, $fb['t0']) : $a);
    }
    mel_fb_refuse($fb, $l['addon']);
    if (isset($fb['links'][$n]))
    {
        Mel::$fb = $fb;
        return array('stage' => mel_fb_line(mel_st_lang($fb['st']), $l['addon'], $fb['links'][$n]['addon']),
            'data' => array('rid' => $p['rid'], 'n' => strval($n), 't' => $p['t'], 'l' => $p['l']));
    }
    Mel::$fb = null;
    mel_log('fallback: all refused: ' . mel_fb_names($fb['refused']) . ' -> dialog');
    $why = $fb['pre'];
    $why['refused'] = $fb['refused'];
    return mel_wait_end(mel_pre_failed($fb['st'], $fb['r'], $fb['pos'], $fb['lazy'], $why, $fb['from']));
}

// Timer of the waiting window of the shell (fb_tick): its params checked, one step (mel_fb_step), then its reply as the
// shell takes it - the end: the window closed, then the player or the dialog; else the timer again, the line redrawn.
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_fb_tick($in)
{
    $p = mel_fb_params($in);
    if (!$p)
    {
        mel_log('fallback: tick with bad params');
        return mel_close_and(mel_error('err_list_expired'));
    }
    $r = mel_fb_step($p, max(0, time() - intval($p['t'])));
    if (isset($r['post']))
        return mel_close_and($r['post']);
    if (isset($r['shell']))
        return mel_close_and($r['shell']);
    $lang = mel_st_lang(Mel::$fb['st']);
    return mel_shell_wait_again(mel_fb_defs($lang, $r['stage'], $r['data']), mel_fb_acts($r['data']), MEL_FB_TICK_MS);
}

// The params of a tick (mel_fb_params) that «Отмена» of the window of ours (fb_cancel with kit and the rid: mel_fb_kit)
// comes with: those of its last tick, kept for the list (mel_wt_done). None kept or bad: null.
/**
 * @param stdClass $in
 * @return array<string, string>|null
 */
function mel_fb_kit_params($in)
{
    $rid = mel_in_rid($in);
    if ($rid === '')
        return null;
    $done = mel_wt_done($rid);
    return $done && is_array($done['data']) ? mel_fb_params((object) $done['data']) : null;
}

// «Отмена» or RETURN of a waiting window (fb_cancel), of the start of Mel::$fb (rid, t; n - of this tick or one
// before) - forgotten. The dialog of the shell: its params (RETURN pressed during a tick comes with those of the
// reply before it); the window closed (under the player with its stop, as "Stop"). The window of ours (kit, rid:
// mel_fb_kit): it comes after the close, the params of its last tick (mel_fb_kit_params; a key pressed during the
// tick that ended it is none there, kit_dlg.php); then the head of the list anew (mel_fb_head). Not of that start
// (pressed during the check that ended it: the player started, the dialog of the refusal open): nothing.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_fb_cancel($in)
{
    $kit = isset($in->kit, $in->rid);
    $p = $kit ? mel_fb_kit_params($in) : mel_fb_params($in);
    $fb = Mel::$fb;
    if (!$p || !$fb || $p['rid'] !== $fb['st']['rid'] || intval($p['t']) !== $fb['t'] || intval($p['n']) > $fb['n'])
    {
        mel_log('fallback: late cancel');
        return null;
    }
    Mel::$fb = null;
    mel_log("fallback: cancelled after link {$fb['n']}");
    if ($kit)
        return mel_fb_head($fb['st']['rid']);
    return $fb['lazy'] ? mel_stop_and(mel_stop_finish($in)) : mel_close_and(null);
}
