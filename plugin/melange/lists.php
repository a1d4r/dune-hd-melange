<?php
// "Список устарел" with «Обновить» (spec lampac-stale-list, stage 2): the screen of a list that is not live any more -
// dropped from the lists remembered (Mel::$lists, main.php), php_server restarted - finds its releases or its online
// rows anew in its place. What it takes for that is the record of the list (MelListKey): its card, episode, view, pair
// of profiles and the release or row under the cursor - no rows and no links (their tokens are of the memory only).
// Memory (Mel::$list_keys) and tmp_dir (list_<rid>.json: a restarted php_server finds it; a reboot clears it, and the
// screens of the shell with it). PHP 5.3.6, firmware API only. Types (MelListKey): phpstan-types.neon.

// The records kept, in memory and in tmp_dir, the newest ones.
define('MEL_LIST_KEYS', 20);

// The file of the record of the list of rid $rid in tmp_dir; '' none (no tmp_dir, not a rid).
/**
 * @param string $rid
 * @return string
 */
function mel_list_key_path($rid)
{
    $dir = isset(DuneSystem::$properties['tmp_dir_path']) ? strval(DuneSystem::$properties['tmp_dir_path']) : '';
    return $dir !== '' && preg_match('/^[0-9a-f]{12}$/D', $rid) ? rtrim($dir, '/') . "/list_$rid.json" : '';
}

// The release (mel_row_rel) or the key of the online row (MelLpRow key) under the cursor of list $st, '' none (the line
// of a group or of a balancer, no row).
/**
 * @param MelState $st
 * @return string
 */
function mel_list_key_cur($st)
{
    if (!empty($st['lp_on']) && isset($st['lp']))
    {
        list($sel) = mel_lpv_pos($st['lp'], null);
        $i = mel_lpv_row_of(mel_lpv_lines($st['lp']), $sel);
        return $i >= 0 ? $st['lp']['rows'][$i]['key'] : '';
    }
    $i = $st['rows'] ? mel_gc_row_now($st, null) : -1;
    return isset($st['rows'][$i]) ? mel_row_rel($st['rows'][$i]) : '';
}

// The record of list $st, the newest one, in memory and in its file of tmp_dir (the oldest past MEL_LIST_KEYS dropped
// from both): when its screen opens or replaces another one (mel_list_set) and, when its cursor is on another row, when
// another list becomes live (mel_list_key_moved).
/**
 * @param MelState $st
 * @param string $cur
 * @return void
 */
function mel_list_key_put($st, $cur)
{
    $rid = $st['rid'];
    $k = array('movie' => $st['movie'], 's' => $st['s'], 'e' => $st['e'], 'lang' => $st['lang'], 'prof' => $st['prof'],
        'lp_prof' => $st['lp_prof'], 'lp' => !empty($st['lp_on']) && isset($st['lp']), 'cur' => $cur);
    unset(Mel::$list_keys[$rid]);
    Mel::$list_keys[$rid] = $k;
    // Not array_shift: a rid of digits only is an int key on 64-bit PHP, array_shift would number such keys anew.
    while (count(Mel::$list_keys) > MEL_LIST_KEYS)
    {
        reset(Mel::$list_keys);
        unset(Mel::$list_keys[key(Mel::$list_keys)]);
    }
    $path = mel_list_key_path($rid);
    if ($path === '' || (!is_dir(dirname($path)) && !mkdir(dirname($path), 0755, true)) ||
        file_put_contents($path, json_encode($k)) === false)
    {
        mel_log("list: $rid, its record not written to tmp_dir");
        return;
    }
    $all = glob(dirname($path) . '/list_*.json');
    if (!is_array($all) || count($all) <= MEL_LIST_KEYS)
        return;
    // The oldest first; this one never. A second of mtime holds several: among them those of no record in memory first,
    // then by the order of Mel::$list_keys.
    $pos = array_flip(array_map('strval', array_keys(Mel::$list_keys)));
    $t = array();
    foreach ($all as $f)
    {
        $r = substr(basename($f, '.json'), 5);
        if ($f !== $path)
            $t[$f] = array(intval(filemtime($f)), isset($pos[$r]) ? $pos[$r] : -1);
    }
    asort($t);
    foreach (array_slice(array_keys($t), 0, count($all) - MEL_LIST_KEYS) as $f)
        unlink($f);
}

// List $st, live till now, its cursor (mel_list_key_cur) on another row than its record has: the record anew. No record
// of it in memory: nothing.
/**
 * @param MelState $st
 * @return void
 */
function mel_list_key_moved($st)
{
    $rid = $st['rid'];
    if (!isset(Mel::$list_keys[$rid]))
        return;
    $cur = mel_list_key_cur($st);
    if ($cur !== Mel::$list_keys[$rid]['cur'])
        mel_list_key_put($st, $cur);
}

// The record of the list of rid $rid gone with its screen (replaced in place): from memory and tmp_dir.
/**
 * @param string $rid
 * @return void
 */
function mel_list_key_drop($rid)
{
    unset(Mel::$list_keys[$rid]);
    $path = mel_list_key_path($rid);
    if ($path !== '' && is_file($path))
        unlink($path);
}

// The record of the list of rid $rid: of memory, else of its file (php_server restarted), its fields checked; null none.
/**
 * @param string $rid
 * @return MelListKey|null
 */
function mel_list_key_get($rid)
{
    if (isset(Mel::$list_keys[$rid]))
        return Mel::$list_keys[$rid];
    $path = mel_list_key_path($rid);
    $d = $path !== '' && is_file($path) ? json_decode(strval(file_get_contents($path)), true) : null;
    $m = is_array($d) && isset($d['movie']) && is_array($d['movie']) ? $d['movie'] : null;
    $mv = $m && isset($m['series']) && is_bool($m['series']) ? mel_movie_valid($m, $m['series']) : null;
    if (!$mv || !isset($d['s'], $d['e'], $d['lp']) || !is_int($d['s']) || !is_int($d['e']) || !is_bool($d['lp']) ||
        ($mv['dune_id'] !== '' && !preg_match('/^' . MEL_DUNE_ID . '$/D', $mv['dune_id'])))
        return null;
    $cur = mel_str($d, 'cur');
    if ($cur !== '' && !($d['lp'] ? mel_lp_key_parse($cur) : preg_match('/^(?:' . MEL_REL_RE . ')$/D', $cur)))
        $cur = '';
    $en = mel_str($m, 'en');
    if ($en !== '')
        $mv['en'] = $en;
    // No card of the Dune and no IMDb: the key of the card of its TMDB (mel_movie).
    if ($mv['imdb'] === '' && $mv['dune_id'] === '' && isset($mv['tmdb']))
        $mv['lpv_key'] = ($mv['series'] ? 'tmdbtv:' : 'tmdb:') . $mv['tmdb'];
    $k = array('movie' => $mv, 's' => $d['s'], 'e' => $d['e'], 'lang' => mel_str($d, 'lang'), 'prof' => mel_str($d, 'prof'),
        'lp_prof' => mel_str($d, 'lp_prof'), 'lp' => $d['lp'], 'cur' => $cur);
    Mel::$list_keys[$rid] = $k;
    return $k;
}

// An own input $in of a list screen (mel_gc_own) whose list is not live (replaced, dropped from the lists remembered,
// php_server restarted): with a record of it (mel_list_key_get) the window "Список устарел", «Раздачи найдутся заново»,
// «Обновить» (in focus: gc_reopen, of the online list lp_reopen) and «Закрыть» (the owner 12.12.2026); none - the error
// as before, Close alone.
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_list_gone($in)
{
    $rid = isset($in->rid) && is_string($in->rid) ? $in->rid : '';
    $k = $rid !== '' ? mel_list_key_get($rid) : null;
    if (!$k)
        return mel_error('err_list_expired');
    $lang = $k['lang'];
    mel_log("list: $rid not live, its record there -> «Обновить»");
    return mel_ask(mel_tr($lang, 'list_outdated'), array(mel_tr($lang, 'list_gone_text')), 'k_icon_triangle-alert', 'warn',
        array(mel_btn(mel_tr($lang, 'list_reopen'), 'k_icon_refresh-cw', mel_gc_act($k['lp'] ? 'lp_reopen' : 'gc_reopen', $rid)),
        mel_btn_close($lang)));
}

// gc_reopen, lp_reopen («Обновить» of mel_list_gone) of the screen of list $rid not live: its list anew by its record,
// in its place (mel_list_replace of that rid: the live list, its screen under this one, remembered), the cursor on its
// release or row - the releases at once (mel_relist, an error: the dialog of «Обновить» of MENU, the screen kept), the
// online list by the wait window of ours over the screen (mel_lpv_search_open; «Повторить» of no answer - this input
// again), not within MEL_LPV_REFRESH s of the last search of Lampac of php_server (MelLpv::$searched; a message then).
// No record: the error as before.
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_list_reopen($in)
{
    $rid = isset($in->rid) && is_string($in->rid) ? $in->rid : '';
    $k = $rid !== '' ? mel_list_key_get($rid) : null;
    if (!$k)
    {
        mel_log("reopen: $rid, no record");
        return mel_error('err_list_expired');
    }
    $lang = $k['lang'];
    mel_op_use($k['prof'], $k['lp_prof']);
    $st = mel_list_state($k['movie'], $k['s'], $k['e'], array(), $lang, mel_no_errors());
    $st['rid'] = $rid;
    $tag = "reopen: $rid, " . mel_ep_tag($st);
    if ($k['lp'])
    {
        $wait = mel_lpv_refresh_wait(null);
        if ($wait > 0)
        {
            mel_log("$tag, online: a search of Lampac $wait s ago at most, not yet");
            return mel_ask(mel_lpv_tr($lang, 'lp_refresh_wait', array('n' => $wait)), array(), 'k_icon_hourglass', '',
                array(mel_btn_close($lang)));
        }
        // The releases of another episode asked anew when chosen (mel_lpv_ep_state).
        $st['lp_only'] = true;
        mel_log("$tag, online -> the search");
        return mel_lpv_search_open($st, 'replace', array('key' => $k['cur'], 'gone' => $rid,
            'scr' => mel_gc_scr_gone($rid, 'lp_reopen', isset($in->parent_sel_state) ? $in->parent_sel_state : null),
            'retry' => mel_gc_act('lp_reopen', $rid)));
    }
    $r = mel_relist($st, $k['s'], $k['e'], $k['cur']);
    if (isset($r['error']))
    {
        mel_log(sprintf('%s failed: %s, %.2f s, the screen kept', $tag, $r['error'], microtime(true) - Mel::$t0));
        return mel_relist_dialog(mel_tr($lang, 'refresh_failed'), $lang, $r);
    }
    mel_log(sprintf('%s, screen replaced, %d rows, row %d (%s), %.2f s', $tag, count($r['st']['rows']), $r['sel'], $r['by'],
        microtime(true) - Mel::$t0));
    return mel_list_replace($r['st'], 1, $rid);
}

// --- The lists remembered (Mel::$lists): back on the screen of a list opened before another one, its keys work as
// on the live list.

// List $ns the live one (Mel::$state): the one place of a new rid there. $how - how its screen comes: 'open' over that
// of the list live before (mel_open_list, mel_lpv_open), 'none' - no screen (mel_play_action before "Continue",
// mel_lpv_no_releases), 'take' - remembered, back on its screen (mel_list_take): the list before is remembered if its
// screen was shown (Mel::$shown; mel_lists_flush), its record (lists.php) anew if its cursor moved; 'replace' - in
// place of the screen of the list before (mel_list_replace): that one is gone, its rid outdated, its record dropped;
// 'reopen' - in place of the screen of list $gone not live (mel_list_reopen): that record dropped, the list before as
// by 'open'. The same rid: only written. A screen opened or replaced: the record of $ns (mel_list_key_put).
/**
 * @param MelState $ns
 * @param string $how
 * @param string $gone
 * @return void
 */
function mel_list_set($ns, $how, $gone = '')
{
    $st = Mel::$state;
    if ($st && $st['rid'] !== $ns['rid'])
    {
        if ($how !== 'replace' && Mel::$shown === $st['rid'])
        {
            mel_list_key_moved($st);
            mel_lists_flush();
            Mel::$park = $st;
        }
        if ($how === 'replace')
            mel_list_key_drop($st['rid']);
        Mel::$shown = '';
    }
    if ($how === 'reopen')
        mel_list_key_drop($gone);
    if (in_array($how, array('open', 'replace', 'reopen'), true) && !isset(Mel::$list_keys[$ns['rid']]))
        mel_list_key_put($ns, mel_list_key_cur($ns));
    Mel::$state = $ns;
}

// The list of rid $rid remembered (Mel::$lists) made the live one, the live one remembered (mel_list_set). Not
// remembered or live already: nothing.
/**
 * @param string $rid
 * @return void
 */
function mel_list_take($rid)
{
    if (!isset(Mel::$lists[$rid]) || (Mel::$state && Mel::$state['rid'] === $rid))
        return;
    $t = microtime(true);
    $s = Mel::$lists[$rid];
    unset(Mel::$lists[$rid]);
    $st = unserialize($s);
    if (!is_array($st) || !isset($st['rid']) || $st['rid'] !== $rid)
    {
        mel_log("lists: $rid not read, dropped");
        return;
    }
    /** @var MelState $st */
    mel_list_set($st, 'take');
    Mel::$shown = $rid;
    mel_log(sprintf('list: %s from LRU, %d bytes, %d ms', $rid, strlen($s), round((microtime(true) - $t) * 1000)));
}

// The list live before (Mel::$park) remembered as the newest of Mel::$lists, then mel_lists_trim. At the end of every
// call (MelFw::call_plugin) and before another one is parked.
/**
 * @return void
 */
function mel_lists_flush()
{
    $st = Mel::$park;
    if (!$st)
        return;
    Mel::$park = null;
    $t = microtime(true);
    $rid = $st['rid'];
    $s = serialize($st);
    unset($st);
    unset(Mel::$lists[$rid]);
    Mel::$lists[$rid] = $s;
    mel_log(sprintf('lists: %s kept, %d bytes, %d ms', $rid, strlen($s), round((microtime(true) - $t) * 1000)));
    mel_lists_trim();
}

// The oldest of Mel::$lists dropped while there are MEL_LISTS_MAX with the live one, or memory_get_usage() is over
// MEL_LISTS_MEM - the newest too: a list alone over it is not kept. $fetch (mel_play_action, before mel_fetch): instead
// while memory_get_usage() is over memory_limit less 12 MEL_MAX_BYTES - room for the tree of a reply (main.php; the
// decision of the lead 12.12.2026); no memory_limit (-1): nothing.
/**
 * @param bool $fetch
 * @return void
 */
function mel_lists_trim($fetch = false)
{
    $lim = $fetch ? mel_mem_limit() : 0.0;
    while (Mel::$lists)
    {
        if ($fetch)
            $why = $lim > 0 && memory_get_usage() > $lim - 12 * MEL_MAX_BYTES ? 'before fetch' : '';
        else
            $why = count(Mel::$lists) >= MEL_LISTS_MAX ? 'over ' . MEL_LISTS_MAX . ' lists' :
                (memory_get_usage() > MEL_LISTS_MEM ? 'memory' : '');
        if ($why === '')
            return;
        reset(Mel::$lists);
        $rid = strval(key(Mel::$lists));
        unset(Mel::$lists[$rid]);
        mel_log(sprintf('lists: %s dropped (%s), %d kept, memory %.1f MB', $rid, $why, count(Mel::$lists),
            memory_get_usage() / 1048576));
    }
}

// memory_limit of PHP in bytes ("128M", "512K", "1G" or bytes, ini_get); 0 none (-1, empty, not such).
/**
 * @return float
 */
function mel_mem_limit()
{
    $mul = array('' => 1, 'K' => 1024, 'M' => 1048576, 'G' => 1073741824);
    return preg_match('/^([0-9]+)([KMG]?)$/Di', trim(strval(ini_get('memory_limit'))), $m) ?
        (float) $m[1] * $mul[strtoupper($m[2])] : 0.0;
}

// The list of the screen of input $in of operation $op made live (mel_list_take), before anything reads Mel::$state
// (mel_op_of_screen: the pair of profiles of that list): get_folder_view of "streams:<rid>" or "info:<rid>:<row>", an
// own input of a list screen (mel_gc_own) and the returns to it - finish of the player, gc_chosen and lp_chosen of the
// screens of the seasons - by their rid. Not the ticks (lp_eps, ts_tick, fb_tick, lp_tick, wt_tick): a screen not on top
// would make its list live under another one; lp_eps of a list not live puts its timer off (mel_lpv_eps_tick), its
// first own key arms it again (mel_lists_arm).
/**
 * @param string $op
 * @param stdClass $in
 * @return void
 */
function mel_list_in($op, $in)
{
    if (!Mel::$lists)
        return;
    $url = isset($in->media_url) && is_string($in->media_url) ? $in->media_url : '';
    $c = isset($in->control_id) ? $in->control_id : '';
    if ($op === PLUGIN_OP_GET_FOLDER_VIEW && preg_match('/^(?:streams:([0-9a-f]+)|info:([0-9a-f]+):[0-9]+)$/D', $url, $m))
        mel_list_take($m[1] !== '' ? $m[1] : $m[2]);
    else if ($op === PLUGIN_OP_HANDLE_USER_INPUT && isset($in->rid) && is_string($in->rid) &&
        (in_array($c, mel_gc_own(), true) || in_array($c, array('finish', 'gc_chosen', 'lp_chosen'), true)))
        mel_list_take($in->rid);
}
