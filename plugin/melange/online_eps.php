<?php
// "Онлайн" of Lampac, a series: the episodes of the voices of the online list (view_online.php). A reply of a season
// gives the episodes of its active voice only (mel_lp_season_rows); those of the other voices the list asks in the
// background, by the timer of its screen (lp_eps, mel_lpv_eps_tick). A voice known to have no episode of the list is not
// on the screen, a balancer of such voices only neither (mel_lpv_no_e; the owner 11.12.2026: hidden).
// The state of a row (MelLpRow, mel_lp_eps_put, mel_lp_eps_drop): eps - its episodes known (eps_t: the time of the
// reply; older than MEL_LPV_EPS_FRESH - not known, mel_lpv_of_ep), eps_why - asked, not known (a reason: down, rch,
// accsdb, http, no_voice - a reply of another voice, cut - a list maybe cut; the row shown, ENTER asks), neither - not
// asked. No state "asked now": a batch is asked whole within one tick.
// The background:
//   - the order: the balancers unfolded first, then the others, in the order of the list (mel_lpv_eps_order);
//   - a tick asks one batch at once (mel_lp_ask_many): MEL_LPV_EPS_BATCH requests at most, MEL_LPV_EPS_BAL of one
//     balancer at most (a voice whose link gives a list of seasons costs two: its season is asked after it; the first
//     voice of a balancer, not known yet, two too), the first MEL_LPV_EPS_ONE voices of a balancer one a tick (a batch
//     while Lampac fills its cache may come all MISS), each request MEL_LPV_EPS_MAX_S s at most; the next tick
//     MEL_LPV_EPS_TICK_MS after the reply: ~4 requests a second at most (Lampac answers 429 from ~10);
//   - a balancer out of the background till the end of the check of the list (eps_bal out: its rows shown as not
//     known, ENTER asks): MEL_LPV_EPS_MISS voices in a row with "X-Invoke-Cache: MISS" (each voice a request to its
//     site), or no answer in MEL_LPV_EPS_MAX_S s (down). A reply with no such header (ALPAC, some balancers of Lampac)
//     is not known, not a MISS. No rule by the name or the path of a balancer (the owner 11.12.2026);
//   - a row asked hidden only when its balancer is checked - no row of it left to ask (mel_lpv_eps_done; out too): one
//     new screen for the balancer, the cursor with its row (mel_lpv_at_ep); a key of the screen replaced that waited
//     meanwhile - nothing (mel_lpv_eps_stale); the row of the active voice (the reply of the season) hidden at once;
//   - the timer only while a row is left to ask (mel_lpv_eps_timer); no tick under an overlay of the screen (the gate,
//     kit_ovl.php: the tick is of the map of the screen) nor within MEL_LPV_EPS_QUIET s after a key of the list
//     (mel_lpv_eps_key): the remote is not held up by a request; a search over the list - none, the timer again;
//     under the player the list started (MelLpvEps::$play) - none, the timer off, back from it on again
//     (mel_lpv_finish, mel_lpv_eps_arm). The timer of the shell is one-shot: a tick arms it again.
// ←/→ in the season keep the rows (mel_lpv_ep_state): the episodes known go with them, no request.
// PHP 5.3.6, firmware API only. Types (MelLpView, MelLpRow): phpstan-types.neon.

// Seconds the episodes of a voice from a reply of its season (eps, or eps_why: asked, not known) are known: the age
// (eps_t) is checked only at a rebuild of the view (mel_lpv_of_ep: ←/→, a new search, back from the player, a tick
// with a new group) - not by a timer, a screen left as it is keeps them (the timer is off). Lampac keeps the reply in
// its cache about 10 min: an episode new since is in a reply after that; older - not known, the row shown, ENTER asks.
define('MEL_LPV_EPS_FRESH', 600);
// The timer of the background, ms: from the reply of a tick to the next one.
define('MEL_LPV_EPS_TICK_MS', 1000);
// Requests of a tick at most.
define('MEL_LPV_EPS_BATCH', 4);
// Requests of one balancer a tick at most (a cold balancer or a slow body: a batch of 4 to one knocks it out by down).
define('MEL_LPV_EPS_BAL', 2);
// The first voices of a balancer asked one a tick.
define('MEL_LPV_EPS_ONE', 2);
// Seconds of a request of the background at most: longer is down, the balancer out (a cold Vibix: 3-4 s).
define('MEL_LPV_EPS_MAX_S', 1.5);
// Voices of a balancer in a row with "X-Invoke-Cache: MISS": the balancer out.
define('MEL_LPV_EPS_MISS', 2);
// Seconds after a key of the list with no tick (the quiet window).
define('MEL_LPV_EPS_QUIET', 1.0);

class MelLpvEps
{
    // The time of the last key of the live online list (mel_lp_now), 0 none. Memory only.
    /** @var float */
    public static $key = 0.0;
    // The rid of the screen a tick replaced last (mel_list_replace) and its new one: a key of the old one that waited in
    // the queue of the shell meanwhile is dropped (mel_lpv_eps_stale). null none. Memory only.
    /** @var array{string, string}|null */
    public static $swap = null;
    // The rid of the online list that started the player (mel_lpv_pick, mel_lpv_played): no tick of it till back from it
    // (mel_lpv_finish) - a new screen under the player would not be the one it goes back to; a list of another rid (the
    // finish came to another screen, the flag left) ticks as ever. null none. Memory only.
    /** @var string|null */
    public static $play = null;
    // The rid of the online list whose tick put its timer off as not live (mel_lpv_eps_tick): its first own key, the
    // list live again, arms it again (mel_lists_arm). null none. Memory only.
    /** @var string|null */
    public static $off = null;
}

// Row $r of view $v is of a voice known to have no episode of the view (its eps, mel_lp_season_rows, mel_lp_eps_put; e,
// mel_lpv_of_ep - eps older than MEL_LPV_EPS_FRESH gone there, not known): not on the screen, nor its balancer of such
// rows only (mel_lpv_shown). A row asked in the background (eps_bg) only when its balancer is checked: its path in $done
// (mel_lpv_eps_done of the view, counted once by the caller).
/**
 * @param MelLpView $v
 * @param MelLpRow $r
 * @param array<string, bool> $done
 * @return bool
 */
function mel_lpv_no_e($v, $r, $done)
{
    return isset($r['eps']) && !empty($v['e']) && !in_array($v['e'], $r['eps'], true) &&
        (empty($r['eps_bg']) || isset($done[$r['path']]));
}

// View $v as of episode $e (e; 0: a movie): the rows of a voice without it hidden (mel_lpv_no_e), the episodes of a
// voice got more than MEL_LPV_EPS_FRESH s ago (eps_t) not known any more at this rebuild (none by a timer: the screen
// left as it is keeps them; no eps: the row shown, ENTER asks; asked again in the background, its balancer as a new
// one: eps_bal); the tracks of its rows (Collaps: tracks_by,
// mel_lp_season_rows) of that episode, none of an episode not there. Every path that changes $st['e'] of a list kept
// ($st['lp']: the end of a search, mel_lpv_result; ←/→, "Выбрать серию" of the season, back from the player with
// another episode, mel_lpv_ep_state) must go through it: the screen does not look at the clock.
/**
 * @param MelLpView $v
 * @param int $e
 * @return MelLpView
 */
function mel_lpv_of_ep($v, $e)
{
    $v['e'] = max(0, $e);
    $now = mel_lp_now();
    $old = 0;
    foreach ($v['rows'] as $i => $r)
    {
        if (isset($r['tracks_by']))
            $v['rows'][$i]['tracks'] = isset($r['tracks_by'][$e]) ? $r['tracks_by'][$e] : array();
        if (isset($r['eps_t']) && $now - $r['eps_t'] > MEL_LPV_EPS_FRESH)
        {
            $v['rows'][$i] = mel_lp_eps_drop($r);
            // Its balancer anew too: the cache of Lampac cold again, its first voices one a tick.
            unset($v['eps_bal'][$r['path']]);
            $old++;
        }
    }
    if ($old > 0)
        mel_log("lampac: the episodes of $old voices older than " . MEL_LPV_EPS_FRESH . ' s, not known');
    return $v;
}

// Whether no row of view $v of an episode is on the screen as its voices are all without the episode (mel_lpv_no_e)
// and no source is left to ask ("Ещё N").
/**
 * @param MelLpView $v
 * @return bool
 */
function mel_lpv_none_ep($v)
{
    return !empty($v['e']) && $v['rows'] && $v['left'] <= 0 && !mel_lpv_shown($v);
}

// The state in place of the lines of the online list $st of an episode no voice has (mel_lpv_none_ep; the owner
// 11.12.2026), in $lang, as that of the balancers all off (mel_lpv_state_box): the icon search-x, «S3E11 нет ни в одном
// источнике, последняя — E10» (the last episode of the voices hidden; none of them has one: «S3E11 нет ни в одном
// источнике»).
/**
 * @param MelState $st
 * @param string $lang
 * @return MelKitItem
 */
function mel_lpv_none_box($st, $lang)
{
    $last = 0;
    foreach ($st['lp']['rows'] as $r)
        $last = max($last, isset($r['eps']) && $r['eps'] ? max($r['eps']) : 0);
    $se = "S{$st['s']}E{$st['e']}";
    $t = $last > 0 ? mel_lpv_tr($lang, 'lp_ep_none', array('se' => $se, 'e' => $last)) :
        mel_lpv_tr($lang, 'lp_ep_none_bare', array('se' => $se));
    return mel_lpv_state_box('k_icon_search-x', $t, '', 'lp none');
}

// --- The background.

// Row $r of view $v is to ask in the background: the view of an episode, a row of a season with a link, neither eps nor
// eps_why, its balancer not out.
/**
 * @param MelLpView $v
 * @param MelLpRow $r
 * @return bool
 */
function mel_lpv_eps_ask($v, $r)
{
    return !empty($v['e']) && $r['method'] === 'season' && $r['url'] !== '' && !isset($r['eps']) &&
        !isset($r['eps_why']) && !(isset($v['eps_bal'][$r['path']]) && $v['eps_bal'][$r['path']]['out'] !== '');
}

// The paths of the balancers of view $v checked: no row of them left to ask (mel_lpv_eps_ask; a balancer out: all) ->
// path => true. Once a pass (mel_lpv_shown, mel_lpv_voices), for mel_lpv_no_e.
/**
 * @param MelLpView $v
 * @return array<string, bool>
 */
function mel_lpv_eps_done($v)
{
    $all = array();
    $left = array();
    foreach ($v['rows'] as $r)
    {
        $all[$r['path']] = true;
        if (mel_lpv_eps_ask($v, $r))
            $left[$r['path']] = true;
    }
    return array_diff_key($all, $left);
}

// The timer of the screen of the online list $st (GuiTimerDef): while a row is left to ask (mel_lpv_eps_ask), else null.
/**
 * @param MelState $st
 * @return array<string, int>|null
 */
function mel_lpv_eps_timer($st)
{
    foreach ($st['lp']['rows'] as $r)
    {
        if (mel_lpv_eps_ask($st['lp'], $r))
            return array(GuiTimerDef::delay_ms => MEL_LPV_EPS_TICK_MS);
    }
    return null;
}

// The rows of view $v by balancer in the order of the background: the balancers unfolded first, then the others, each in
// the order of the list (mel_lpv_shown, all rows) -> path => its rows.
/**
 * @param MelLpView $v
 * @return array<string, list<int>>
 */
function mel_lpv_eps_order($v)
{
    $open = array();
    $shut = array();
    foreach (mel_lpv_shown($v, true) as $i)
    {
        $p = $v['rows'][$i]['path'];
        if (isset($v['open'][$p]))
            $open[$p][] = $i;
        else
            $shut[$p][] = $i;
    }
    return $open + $shut;
}

// The record of the background of balancer $path of view $v (eps_bal), a new one none asked yet.
/**
 * @param MelLpView $v
 * @param string $path
 * @return array{n: int, miss: int, two: bool, out: string}
 */
function mel_lpv_eps_bal($v, $path)
{
    return isset($v['eps_bal'][$path]) ? $v['eps_bal'][$path] : array('n' => 0, 'miss' => 0, 'two' => false, 'out' => '');
}

// The batch of a tick of view $v (mel_lpv_eps_order): the rows to ask, MEL_LPV_EPS_BATCH requests at most and
// MEL_LPV_EPS_BAL of one balancer at most (a voice of a balancer that gave a list of seasons, two; of one none asked
// yet - not known, two too), of a balancer of fewer than MEL_LPV_EPS_ONE voices asked one; a row of the key and the
// link of another one of the batch not again (mel_lpv_eps_set gives it the same).
/**
 * @param MelLpView $v
 * @return list<int>
 */
function mel_lpv_eps_pick($v)
{
    $out = array();
    $cost = 0;
    $seen = array();
    foreach (mel_lpv_eps_order($v) as $p => $ids)
    {
        $bal = mel_lpv_eps_bal($v, $p);
        $each = $bal['two'] || $bal['n'] === 0 ? 2 : 1;
        $n = 0;
        $of = 0;
        foreach ($ids as $i)
        {
            $r = $v['rows'][$i];
            if (!mel_lpv_eps_ask($v, $r) || isset($seen[$r['key'] . "\n" . $r['url']]))
                continue;
            if ($cost + $each > MEL_LPV_EPS_BATCH || $of + $each > MEL_LPV_EPS_BAL ||
                ($n > 0 && $bal['n'] < MEL_LPV_EPS_ONE))
                break;
            $seen[$r['key'] . "\n" . $r['url']] = true;
            $out[] = $i;
            $cost += $each;
            $of += $each;
            $n++;
        }
        if ($cost >= MEL_LPV_EPS_BATCH)
            break;
    }
    return $out;
}

// Links $urls (key => link) of Lampac $base at once, MEL_LPV_EPS_MAX_S s each (mel_lp_ask_many) -> key => array(the
// reply, s); no curl_multi: the first alone (mel_lp_ask), the others not asked (the next ticks).
/**
 * @param string $base
 * @param array<int, string> $urls
 * @return array<int, array{MelLpReply, float}>
 */
function mel_lpv_eps_get($base, $urls)
{
    $why = '';
    $got = mel_lp_ask_many($base, $urls, MEL_LPV_EPS_MAX_S, MEL_LPV_EPS_MAX_S, MEL_LP_MAX_BYTES, $why);
    if ($got !== null)
        return $got;
    reset($urls);
    $k = (int) key($urls);
    $t0 = mel_lp_now();
    $r = mel_lp_ask($base, $urls[$k], MEL_LPV_EPS_MAX_S, MEL_LPV_EPS_MAX_S, MEL_LP_MAX_BYTES);
    return array($k => array($r, mel_lp_now() - $t0));
}

// The cache of Lampac of reply $rep: 1 "X-Invoke-Cache: MISS", 0 HIT, -1 not known (no such header).
/**
 * @param MelLpReply $rep
 * @return int
 */
function mel_lpv_eps_miss($rep)
{
    return $rep['miss'] ? 1 : ($rep['hit'] ? 0 : -1);
}

// Row $r with the episodes of season $s of its voice by season $sea asked by its link: known only from a reply of that
// voice active (mel_lp_voice_own: Lampac may make another one active) - eps (mel_lp_eps_put; eps_bg), else not known
// (mel_lpv_eps_why): the reason of the season, no_voice (another voice or none active), cut (mel_lp_eps_known).
/**
 * @param MelLpRow $r
 * @param MelLpSeason $sea
 * @param int $s
 * @return MelLpRow
 */
function mel_lpv_eps_row($r, $sea, $s)
{
    if ($sea['why'] !== '')
        return mel_lpv_eps_why($r, $sea['why']);
    if (!mel_lp_voice_own($sea, $r))
        return mel_lpv_eps_why($r, 'no_voice');
    $r = mel_lp_eps_put($r, $sea, $s);
    $r['eps_bg'] = true;
    return $r;
}

// Row $r asked, its episodes not known for reason $why (eps_why, eps_t now): shown, ENTER asks.
/**
 * @param MelLpRow $r
 * @param string $why
 * @return MelLpRow
 */
function mel_lpv_eps_why($r, $why)
{
    $r = mel_lp_eps_drop($r);
    $r['eps_why'] = $why;
    $r['eps_t'] = mel_lp_now();
    return $r;
}

// View $v with the episodes of row $r (mel_lpv_eps_row) on its rows of the key and the link of $r: the index of a row is
// not kept ("Ещё N" and the choice of a season number the rows anew).
/**
 * @param MelLpView $v
 * @param MelLpRow $r
 * @return MelLpView
 */
function mel_lpv_eps_set($v, $r)
{
    $f = array_diff_key($r, mel_lp_eps_drop($r));
    foreach ($v['rows'] as $j => $x)
    {
        if ($x['key'] === $r['key'] && $x['url'] === $r['url'])
            $v['rows'][$j] = mel_lp_eps_drop($x) + $f;
    }
    return $v;
}

// Rows $ids of view $v of season $s asked at once (mel_lpv_eps_get; a list of seasons by the link of a voice - the link
// of season $s of it asked after, at once too, MEL_LPV_EPS_BATCH requests of the tick at most: a row over them as not
// asked), their episodes on them (mel_lpv_eps_row, mel_lpv_eps_set), the record of each balancer (eps_bal): n voices
// asked, miss - MISS in a row (a voice MISS when one of its requests is; HIT ends a run; a reply not known neither),
// two - its voice gave a list of seasons, out - down (no answer in MEL_LPV_EPS_MAX_S s), miss (MEL_LPV_EPS_MISS in a
// row). A row of no reply (no curl_multi: not asked) as it was. -> array(the view, the line of the log: the balancers,
// no link).
/**
 * @param MelLpView $v
 * @param list<int> $ids
 * @param int $s
 * @return array{MelLpView, string}
 */
function mel_lpv_eps_run($v, $ids, $s)
{
    $base = Mel::$settings['lp'];
    $t0 = mel_lp_now();
    $srcs = array();
    $urls = array();
    foreach ($ids as $i)
    {
        $src = mel_lpv_src_of($base, $v, $v['rows'][$i]['path']);
        if ($src === null)
            $v = mel_lpv_eps_set($v, mel_lpv_eps_why($v['rows'][$i], 'bad_key'));
        else
        {
            $srcs[$i] = $src;
            $urls[$i] = mel_lp_rjson($v['rows'][$i]['url']);
        }
    }
    $seas = array();
    $miss = array();
    $more = array();
    $got = $urls ? mel_lpv_eps_get($base, $urls) : array();
    foreach ($got as $i => $x)
    {
        $miss[$i] = mel_lpv_eps_miss($x[0]);
        list($sea, $link) = mel_lp_season_rep($base, $srcs[$i], $urls[$i], $x[0], $s, true);
        if ($sea !== null)
            $seas[$i] = $sea;
        else
            $more[$i] = $link;
    }
    // A list of seasons of a voice of a balancer taken for one of none (eps_bal two): no more requests than the batch,
    // nor than MEL_LPV_EPS_BAL of one balancer - the rows over it as not asked, their balancer two from now (the next
    // tick asks them two each).
    $cut = array();
    $used = array();
    foreach ($got as $i => $x)
    {
        $p = $v['rows'][$i]['path'];
        $used[$p] = isset($used[$p]) ? $used[$p] + 1 : 1;
    }
    $room = max(0, MEL_LPV_EPS_BATCH - count($got));
    foreach ($more as $i => $link)
    {
        $p = $v['rows'][$i]['path'];
        if ($room <= 0 || $used[$p] >= MEL_LPV_EPS_BAL)
            $cut[$i] = $link;
        else
        {
            $used[$p]++;
            $room--;
        }
    }
    $more = array_diff_key($more, $cut);
    foreach (array_keys($cut) as $i)
    {
        $bal = mel_lpv_eps_bal($v, $v['rows'][$i]['path']);
        $bal['two'] = true;
        $v['eps_bal'][$v['rows'][$i]['path']] = $bal;
    }
    foreach ($more ? mel_lpv_eps_get($base, $more) : array() as $i => $x)
    {
        $miss[$i] = max($miss[$i], mel_lpv_eps_miss($x[0]));
        list($sea) = mel_lp_season_rep($base, $srcs[$i], $more[$i], $x[0], $s, false);
        if ($sea !== null)
            $seas[$i] = $sea;
    }
    $log = array();
    $went = array();
    foreach ($ids as $i)
    {
        if (!isset($seas[$i]))
            continue;
        $r = $v['rows'][$i];
        $p = $r['path'];
        $bal = mel_lpv_eps_bal($v, $p);
        $bal['n']++;
        $bal['two'] = $bal['two'] || isset($more[$i]);
        if ($miss[$i] >= 0)
            $bal['miss'] = $miss[$i] > 0 ? $bal['miss'] + 1 : 0;
        if ($bal['out'] === '' && ($seas[$i]['why'] === 'down' || $bal['miss'] >= MEL_LPV_EPS_MISS))
        {
            $bal['out'] = $seas[$i]['why'] === 'down' ? 'down' : 'miss';
            $went[] = "$p ({$bal['out']})";
        }
        $v['eps_bal'][$p] = $bal;
        $nr = mel_lpv_eps_row($r, $seas[$i], $s);
        $v = mel_lpv_eps_set($v, $nr);
        $log[] = $p . ' ' . (isset($nr['eps']) ? (in_array($v['e'], $nr['eps'], true) ? 'has' : 'no') . " E{$v['e']}" :
            (isset($nr['eps_why']) ? $nr['eps_why'] : '')) . ($miss[$i] > 0 ? ' MISS' : ($miss[$i] === 0 ? ' HIT' : ''));
    }
    return array($v, sprintf('%d asked in %.2f s: %s', count($ids), mel_lp_now() - $t0, implode(', ', $log)) .
        ($went ? '; out of the background: ' . implode(', ', $went) : ''));
}

// List $ns (list $st with its rows or episode anew) brought to episode $e (mel_lpv_of_ep: the episodes too old gone;
// mel_lpv_flt_keep: the filter), the cursor of $st on its row in the lines of $ns (other lines: mel_lpv_put_at - a row
// hidden, near it). ←/→ and "Выбрать серию" of the season (mel_lpv_ep_state), a tick of the background with a balancer
// checked (mel_lpv_eps_tick).
/**
 * @param MelState $st
 * @param MelState $ns
 * @param int $e
 * @return MelState
 */
function mel_lpv_at_ep($st, $ns, $e)
{
    $ns['lp'] = mel_lpv_flt_keep(mel_lpv_of_ep($ns['lp'], $e), $ns);
    if (isset($st['lp']['gc']))
    {
        // Other lines: the cursor on its row (on the line of a balancer: of it).
        $L = mel_lpv_lines($st['lp']);
        $nl = mel_lpv_lines($ns['lp']);
        $ns['lp']['gc'] = $nl === $L ? $st['lp']['gc'] : mel_lpv_put_at($ns['lp'], $nl, mel_lpv_mark($L, $st['lp']['gc'][0]));
        $ns['lp']['gc_new'] = true;
    }
    return $ns;
}

// A key of the live online list (mel_lpv_input): the quiet window of the background from now.
function mel_lpv_eps_key()
{
    MelLpvEps::$key = mel_lp_now();
}

// The timer of the live online list again (one-shot in the shell): its map and its timer (mel_gc_scr_live, by the
// sel_state $raw of the shell), then $post; no row left to ask - $post, the timer off.
/**
 * @param mixed $raw
 * @param MelAction|null $post
 * @return MelAction|null
 */
function mel_lpv_eps_arm($raw, $post = null)
{
    list($scr) = mel_gc_scr_live(Mel::$state, $raw);
    return $scr['timer'] !== null ? mel_ovl_behaviour($scr['map'], $scr['timer'], $post) : $post;
}

// Reply $a to input $in: an own input (mel_gc_own) of the online list whose timer a tick put off as not live
// (MelLpvEps::$off), the list live again (mel_list_take) - the timer of its background again with it (mel_lpv_eps_arm;
// the decision of the lead 12.12.2026), while voices are left to ask and the list is not under the player it started.
/**
 * @param stdClass $in
 * @param MelAction|null $a
 * @return MelAction|null
 */
function mel_lists_arm($in, $a)
{
    $rid = MelLpvEps::$off;
    if ($rid === null || !isset($in->rid, $in->control_id) || $in->rid !== $rid || !in_array($in->control_id, mel_gc_own(), true))
        return $a;
    MelLpvEps::$off = null;
    $st = Mel::$state;
    if (!$st || $st['rid'] !== $rid || empty($st['lp_on']) || !isset($st['lp']) || MelLpvEps::$play === $rid ||
        !mel_lpv_eps_timer($st))
        return $a;
    mel_log("lists: $rid, the timer of the background again");
    return mel_lpv_eps_arm(isset($in->parent_sel_state) ? $in->parent_sel_state : null, $a);
}

// Whether $in, an action of the online list, is of the screen the last tick replaced (MelLpvEps::$swap) and $st that
// new one: a key that waited in the queue of the shell meanwhile - not done (its line is of the old screen), no window.
/**
 * @param stdClass $in
 * @param MelState|null $st
 * @return bool
 */
function mel_lpv_eps_stale($in, $st)
{
    $w = MelLpvEps::$swap;
    return $w !== null && $st && isset($in->rid) && $in->rid === $w[0] && $st['rid'] === $w[1];
}

// lp_eps, the tick of the timer of the online list (rid): a list gone or under the player it started (MelLpvEps::$play)
// - nothing, the timer off (of a list not live its rid in MelLpvEps::$off: mel_lists_arm); a search over it of the
// dialog of the shell or the window of "Балансеры", within MEL_LPV_EPS_QUIET s after a key - no request, the timer
// again; else one batch (mel_lpv_eps_pick, mel_lpv_eps_run) - a balancer checked by it and the lines other (a row
// hidden, the yellow line of the filter): a new screen (mel_list_replace, a new rid noted in MelLpvEps::$swap, the
// cursor with its row: mel_lpv_at_ep), else the rows kept, the screen as it is, the timer again (none left to ask:
// off). The gate of the overlay (mel_ovl_under) takes the tick under an overlay of the screen before it comes here.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_lpv_eps_tick($in)
{
    $st = Mel::$state;
    $raw = isset($in->parent_sel_state) ? $in->parent_sel_state : null;
    if (!$st || !isset($in->rid) || $in->rid !== $st['rid'] || empty($st['lp_on']) || !isset($st['lp']))
    {
        mel_log('lampac: eps: a tick of no live list, the timer off');
        $rid = mel_in_rid($in);
        if ($rid !== '')
            MelLpvEps::$off = $rid;
        return null;
    }
    if (MelLpvEps::$play === $st['rid'])
    {
        mel_log('lampac: eps: under the player, the timer off');
        return null;
    }
    if (MelLpv::$run || MelLpv::$redraw)
    {
        mel_log('lampac: eps: a search over the list, the timer again');
        return mel_lpv_eps_arm($raw);
    }
    $quiet = mel_lp_now() - MelLpvEps::$key;
    if ($quiet >= 0 && $quiet < MEL_LPV_EPS_QUIET)
        return mel_lpv_eps_arm($raw);
    $ids = mel_lpv_eps_pick($st['lp']);
    if (!$ids)
        return mel_lpv_eps_arm($raw);
    mel_lpv_pos_keep($in, $st);
    $st = Mel::$state;
    list($v, $log) = mel_lpv_eps_run($st['lp'], $ids, $st['s']);
    $was = mel_lpv_eps_done($st['lp']);
    $ns = $st;
    $ns['lp'] = $v;
    $new = array_diff_key(mel_lpv_eps_done($v), $was);
    if ($new)
    {
        $ns = mel_lpv_at_ep($st, $ns, $st['e']);
        $log .= '; checked: ' . implode(', ', array_keys($new));
        if (mel_lpv_lines($ns['lp']) !== mel_lpv_lines($st['lp']) || $ns['lp']['note'] !== $st['lp']['note'])
        {
            $ns['rid'] = mel_rid();
            MelLpvEps::$swap = array($st['rid'], $ns['rid']);
            mel_log("lampac: eps: $log -> screen replaced");
            return mel_list_replace($ns);
        }
    }
    unset($ns['lp']['gc_new']);
    Mel::$state = $ns;
    mel_log("lampac: eps: $log");
    return mel_lpv_eps_arm($raw);
}
