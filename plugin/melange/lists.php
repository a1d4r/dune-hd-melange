<?php
// "Список устарел" with «Обновить» (spec lampac-stale-list, stage 2): the screen of a list that is not live any more -
// dropped from the lists remembered (MelLists::$lists), php_server restarted - finds its releases or its online
// rows anew in its place. What it takes for that is the record of the list (MelListRec): its card, episode, view, pair
// of profiles and the release or row under the cursor - no rows and no links (their tokens are of the memory only).
// Memory (MelLists::$list_recs) and tmp_dir (list_<rid>.json: a restarted php_server finds it; a reboot clears it, and the
// screens of the shell with it). The state of a stream list (MelState) built of its rows (mel_list_state,
// mel_list_rebuild). The screen of a list gone with no record: one row "Список устарел" (mel_expired_item,
// mel_lines_view). PHP 5.3.6, firmware API only. Types (MelListRec): phpstan-types.neon.

// The records kept, in memory and in tmp_dir, the newest ones.
define('MEL_LIST_RECS', 20);

// The lists remembered (MelLists::$lists) with the live one at most, and memory_get_usage() over which the oldest of them go
// sooner (the owner 12.12.2026).
define('MEL_LISTS_MAX', 5);
define('MEL_LISTS_MEM', 64 * 1048576);

// The lists remembered and the records of «Обновить» (the live one is Mel::$state): memory of php_server only.
class MelLists
{
    // The other lists whose screens the shell may still keep (RETURN to one of them makes it live, mel_list_take):
    // rid => serialize() of its MelState, the oldest first (mel_lists_flush, mel_lists_trim). Strings, not arrays: a
    // list of 500 rows is ~20 MB as an array, ~2.6 MB as a string. Memory of php_server only, as Mel::$state.
    /** @var array<string, string> */
    public static $lists = array();
    // The rid of the live list whose screen get_folder_view showed: only such a list is remembered when another one
    // becomes live (mel_list_set). '' none.
    public static $shown = '';
    // The list live before, remembered at the end of the call (mel_lists_flush): serialized after the reply, the
    // rows of a reply read gone by then. null none.
    /** @var MelState|null */
    public static $park = null;
    // The records of the lists for «Обновить» of their screens gone (lists.php): rid => MelListRec, the oldest first, at
    // most MEL_LIST_RECS; the same in tmp_dir. No rows, no links.
    /** @var array<string, MelListRec> */
    public static $list_recs = array();
}

// The file of the record of the list of rid $rid in tmp_dir; '' none (no tmp_dir, not a rid).
/**
 * @param string $rid
 * @return string
 */
function mel_list_rec_path($rid)
{
    $dir = mel_tmp_dir();
    return $dir !== '' && preg_match('/^[0-9a-f]{12}$/D', $rid) ? "$dir/list_$rid.json" : '';
}

// The release (mel_row_rel) or the key of the online row (MelLpRow key) under the cursor of list $st, '' none (the line
// of a group or of a balancer, no row).
/**
 * @param MelState $st
 * @return string
 */
function mel_list_rec_cur($st)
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

// The record of list $st, the newest one, in memory and in its file of tmp_dir: when its screen opens or replaces another
// one (mel_list_set) and, when its cursor is on another row, when another list becomes live (mel_list_rec_moved). One
// rule for both: a record that falls out of the newest MEL_LIST_RECS of memory goes with its file (mel_list_rec_drop);
// past MEL_LIST_RECS files, the oldest by mtime of those of no record in memory go (left by a php_server before).
/**
 * @param MelState $st
 * @param string $cur
 * @return void
 */
function mel_list_rec_put($st, $cur)
{
    $rid = $st['rid'];
    $k = array('movie' => $st['movie'], 's' => $st['s'], 'e' => $st['e'], 'lang' => $st['lang'], 'prof' => $st['prof'],
        'lp_prof' => $st['lp_prof'], 'lp' => !empty($st['lp_on']) && isset($st['lp']), 'cur' => $cur);
    unset(MelLists::$list_recs[$rid]);
    MelLists::$list_recs[$rid] = $k;
    // Not array_shift: a rid of digits only is an int key on 64-bit PHP, array_shift would number such keys anew.
    while (count(MelLists::$list_recs) > MEL_LIST_RECS)
    {
        reset(MelLists::$list_recs);
        mel_list_rec_drop(strval(key(MelLists::$list_recs)));
    }
    $path = mel_list_rec_path($rid);
    if ($path === '' || (!is_dir(dirname($path)) && !mkdir(dirname($path), 0755, true)) ||
        file_put_contents($path, json_encode($k)) === false)
    {
        mel_log("list: $rid, its record not written to tmp_dir");
        return;
    }
    $all = glob(dirname($path) . '/list_*.json');
    if (!is_array($all) || count($all) <= MEL_LIST_RECS)
        return;
    $t = array();
    foreach ($all as $f)
    {
        if (!isset(MelLists::$list_recs[substr(basename($f, '.json'), 5)]))
            $t[$f] = intval(filemtime($f));
    }
    asort($t);
    foreach (array_slice(array_keys($t), 0, count($all) - MEL_LIST_RECS) as $f)
        unlink($f);
}

// List $st, live till now, its cursor (mel_list_rec_cur) on another row than its record has: the record anew. No record
// of it in memory: nothing.
/**
 * @param MelState $st
 * @return void
 */
function mel_list_rec_moved($st)
{
    $rid = $st['rid'];
    if (!isset(MelLists::$list_recs[$rid]))
        return;
    $cur = mel_list_rec_cur($st);
    if ($cur !== MelLists::$list_recs[$rid]['cur'])
        mel_list_rec_put($st, $cur);
}

// The record of the list of rid $rid gone with its screen (replaced in place) or the oldest past MEL_LIST_RECS: from
// memory and tmp_dir.
/**
 * @param string $rid
 * @return void
 */
function mel_list_rec_drop($rid)
{
    unset(MelLists::$list_recs[$rid]);
    $path = mel_list_rec_path($rid);
    if ($path !== '' && is_file($path))
        unlink($path);
}

// The record of the list of rid $rid: of memory, else of its file (php_server restarted), its fields checked; null none.
/**
 * @param string $rid
 * @return MelListRec|null
 */
function mel_list_rec_get($rid)
{
    if (isset(MelLists::$list_recs[$rid]))
        return MelLists::$list_recs[$rid];
    $path = mel_list_rec_path($rid);
    $d = $path !== '' && is_file($path) ? json_decode(strval(file_get_contents($path)), true) : null;
    $m = is_array($d) && isset($d['movie']) && is_array($d['movie']) ? $d['movie'] : null;
    $mv = $m && isset($m['series']) && is_bool($m['series']) ? mel_movie_valid($m, $m['series']) : null;
    if (!$mv || !isset($d['s'], $d['e'], $d['lp']) || !is_int($d['s']) || !is_int($d['e']) || !is_bool($d['lp']))
        return null;
    $cur = mel_str($d, 'cur');
    if ($cur !== '' && !($d['lp'] ? mel_lp_key_parse($cur) : preg_match('/^(?:' . MEL_REL_RE . ')$/D', $cur)))
        $cur = '';
    $k = array('movie' => $mv, 's' => $d['s'], 'e' => $d['e'], 'lang' => mel_str($d, 'lang'), 'prof' => mel_str($d, 'prof'),
        'lp_prof' => mel_str($d, 'lp_prof'), 'lp' => $d['lp'], 'cur' => $cur);
    MelLists::$list_recs[$rid] = $k;
    return $k;
}

// An own input $in of a list screen (mel_gc_own) whose list is not live (replaced, dropped from the lists remembered,
// php_server restarted): with a record of it (mel_list_rec_get) the window "Список устарел", «Раздачи найдутся заново»,
// «Обновить» (in focus: gc_reopen, of the online list lp_reopen) and «Закрыть» (the owner 12.12.2026); none - the error
// as before, Close alone.
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_list_gone($in)
{
    $rid = mel_in_rid($in);
    $k = $rid !== '' ? mel_list_rec_get($rid) : null;
    if (!$k)
        return mel_error('err_list_expired');
    $lang = $k['lang'] !== '' ? $k['lang'] : mel_catv_lang();
    mel_log("list: $rid not live, its record there -> «Обновить»");
    return mel_ask(mel_tr($lang, 'list_outdated'), array(mel_tr($lang, 'list_gone_text')), 'k_icon_triangle-alert', 'warn',
        array(mel_btn(mel_tr($lang, 'list_reopen'), 'k_icon_refresh-cw', mel_gc_act($k['lp'] ? 'lp_reopen' : 'gc_reopen', $rid)),
        mel_btn_close($lang)));
}

// An own input $in of a list screen (mel_gc_own) whose list is not live that did nothing there before the owner
// 13.12.2026 (the arrows, the colour keys of the releases, the items of its panel, the buttons of windows over it): a
// rid as mel_rid makes it - mel_list_gone; another one (no screen sends it) - nothing.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_list_gone_key($in)
{
    $rid = mel_in_rid($in);
    if ($rid !== '' && preg_match('/^[0-9a-f]{12}$/D', $rid))
        return mel_list_gone($in);
    mel_log('list: not live, no rid of a screen, nothing');
    return null;
}

// gc_reopen, lp_reopen («Обновить» of mel_list_gone) of the screen of list $rid not live: its list anew by its record,
// in its place (mel_list_replace of that rid: the live list, its screen under this one, remembered), the cursor on its
// release or row - the releases at once (mel_relist, an error: the dialog of «Обновить» of MENU, the screen kept), the
// online list by the wait window of ours over the screen (mel_lpv_search_open; «Повторить» of no answer - this input
// again), not within MEL_LPV_REFRESH s of the last search of Lampac of php_server (mel_lpv_refresh_wait; a message
// then). The online list and no Lampac for it now (removed from the settings since, mel_lpv_on): the releases of its
// film or episode instead, no search (the decision of the lead 12.12.2026). No record: the error as before.
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_list_reopen($in)
{
    $rid = mel_in_rid($in);
    $k = $rid !== '' ? mel_list_rec_get($rid) : null;
    if (!$k)
    {
        mel_log("reopen: $rid, no record");
        return mel_error('err_list_expired');
    }
    $lang = $k['lang'] !== '' ? $k['lang'] : mel_catv_lang();
    mel_op_use($k['prof'], $k['lp_prof']);
    $st = mel_list_state($k['movie'], $k['s'], $k['e'], array(), $lang, mel_no_errors());
    $tag = "reopen: $rid, " . mel_ep_tag($st);
    $lp = $k['lp'] && mel_lpv_on($k['movie'], $k['s'], $k['e']);
    if ($k['lp'] && !$lp)
        mel_log("$tag, online: no Lampac for it now -> the releases");
    if ($lp)
    {
        $wait = mel_lpv_refresh_wait($lang, null);
        if ($wait !== null)
        {
            mel_log("$tag, online: not yet");
            return $wait;
        }
        // The releases of another episode asked anew when chosen (mel_lpv_ep_state).
        $st['lp_only'] = true;
        mel_log("$tag, online -> the search");
        return mel_lpv_search_open($st, 'replace', array('key' => $k['cur'], 'gone' => $rid,
            'scr' => mel_gc_scr_gone($rid, 'lp_reopen', isset($in->parent_sel_state) ? $in->parent_sel_state : null),
            'retry' => mel_gc_act('lp_reopen', $rid)));
    }
    // The key of an online row is no release.
    $r = mel_relist($st, $k['s'], $k['e'], $k['lp'] ? '' : $k['cur']);
    if (isset($r['error']))
    {
        mel_log(sprintf('%s failed: %s, %.2f s, the screen kept', $tag, $r['error'], microtime(true) - Mel::$t0));
        return mel_relist_dialog(mel_tr($lang, 'refresh_failed'), $lang, $r);
    }
    mel_log(sprintf('%s, screen replaced, %d rows, row %d (%s), %.2f s', $tag, count($r['st']['rows']), $r['sel'], $r['by'],
        microtime(true) - Mel::$t0));
    return mel_list_replace($r['st'], 1, $rid);
}

// The one row of a screen whose list is gone (replaced, php_server restarted):
// in both languages, the language of the list is gone too.
/**
 * @return array<string, mixed>
 */
function mel_expired_item()
{
    return array(
        PluginRegularFolderItem::media_url => 'expired',
        PluginRegularFolderItem::caption => mel_tr('ru', 'list_outdated') . ' / ' . mel_tr('en', 'list_outdated'),
        PluginRegularFolderItem::view_item_params => array());
}

// A plain list of text lines, the view of the 0.1.1 list: the "outdated"
// screen. OK on a line does nothing: its action asks for a control no one
// handles.
/**
 * @param list<array<string, mixed>> $items
 * @return array<string, mixed>
 */
function mel_lines_view($items)
{
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_REGULAR,
        PluginFolderView::data => array(
            PluginRegularFolderView::view_params => array(
                ViewParams::num_cols => 1,
                ViewParams::num_rows => 12,
                ViewParams::paint_details => false,
                ViewParams::paint_scrollbar => true,
                ViewParams::scroll_animation_enabled => true),
            PluginRegularFolderView::base_view_item_params => array(
                ViewItemParams::item_padding_top => 0,
                ViewItemParams::item_padding_bottom => 0,
                ViewItemParams::item_layout => HALIGN_LEFT,
                ViewItemParams::item_caption_width => 1650,
                ViewItemParams::item_caption_font_size => FONT_SIZE_SMALL),
            PluginRegularFolderView::not_loaded_view_item_params => array(),
            PluginRegularFolderView::async_icon_loading => false,
            PluginRegularFolderView::actions => array(
                GUI_EVENT_KEY_ENTER => array(
                    GuiAction::handler_string_id => PLUGIN_HANDLE_USER_INPUT_ACTION_ID,
                    GuiAction::data => null,
                    GuiAction::params => array('handler_id' => 'aio', 'control_id' => 'line_ok'))),
            PluginRegularFolderView::initial_range => array(
                PluginRegularFolderRange::total => count($items),
                PluginRegularFolderRange::more_items_available => false,
                PluginRegularFolderRange::from_ndx => 0,
                PluginRegularFolderRange::count => count($items),
                PluginRegularFolderRange::items => $items)));
}

// --- The lists remembered (MelLists::$lists): back on the screen of a list opened before another one, its keys work as
// on the live list.

// Transitions of the live list (Mel::$state): rid, pair (prof/lp_prof), rows, lp (its time and cursor), lp_note (the
// yellow line over the releases), src_errors (the reasons of a failed switch), cursor, tier_open (the group
// "Не подтверждены" unfolded), $how. lp_note / src_errors: none - absent in the new list; kept - as the list had
// it; from $st - from the list replaced (its snapshot; end of player: Mel::$playing['st']).
//   transition                   | rid           | pair                      | rows / lp / lp_note / src_errors                       | cursor                     | tier_open    | $how
//   open                         | new           | of the title              | reply / none / none / none                              | history or opening         | own          | none -> open
//   online open                  | new           | of the search             | of $st / new / none / none                              | record row / first         | -            | open
//   refresh                      | new           | same                      | reply, tracks, list's sort / kept (same episode, pair) / none / none | same release | moved        | replace
//   episode                      | new           | same                      | reply of the episode / none / none / none               | same release               | moved        | replace
//   end of player                | of the player | of the player             | its / its / from $st / from $st                         | playing row                | moved        | replace
//   online episode               | new           | same                      | [], lp_only / same season's / from $st / from $st       | lp kept                    | -            | replace
//   reopen old list              | new           | from the record           | reply or search / none or new / none / none            | record row / row           | folded       | open + gone
//   releases source, same prof   | new           | same                      | kept / kept / kept / kept                               | where was                  | kept         | replace
//   releases source, reply       | new           | mel_op_use(id, lp_prof)   | reply / kept (same pair) / none / none                  | opening row (no streams: 0)| moved (null) | replace
//   Lampac source, cache         | new           | same                      | kept / kept / kept / kept                               | previous lp                | kept         | replace
//   Lampac source, search        | new           | mel_op_use(st prof, id)   | kept / new / none / kept                                | first row                  | kept         | replace
//   search back                  | new           | of the list               | reply / none / the yellow line / none                   | line a list opens on       | moved        | open
//   online episode, other season | new           | same                      | [], lp_only / new / none / kept                         | first row                  | kept         | replace (chosen)
//   switch error                 | previous      | mel_op_use(st prof, lp)   | previous / previous / previous / of this error          | previous                   | previous     | none
//   sort                         | new           | of the list               | same rows by main, new sort / kept / kept / kept        | opening row                | moved        | replace
//   main Debrid                  | new           | of the list               | same rows by new main, list's sort / kept / kept / kept | same row by ord            | moved        | replace
// A late gc_* of an old rid changes nothing (mel_list_gone_key); the list replaced loses its record (mel_list_replace).
// The online view replaced by itself (fold, qsort, filter, sources, eps-tick): only rid and lp change ($ns = $st).
//
// List $ns the live one (Mel::$state): the one place of a new rid there. $how - how its screen comes: 'open' over that
// of the list live before (mel_open_list, mel_lpv_open; in place of the screen of a list not live, mel_list_replace of
// its «Обновить»), 'none' - no screen (mel_play_action before "Continue", mel_lpv_no_releases), 'take' - remembered,
// back on its screen (mel_list_take): the list before is remembered if its screen was shown (MelLists::$shown;
// mel_lists_flush), its record (lists.php) anew if its cursor moved; 'replace' - in place of the screen of the list
// before (mel_list_replace): that one is gone, its rid outdated, its record dropped. The same rid: only written. A
// screen opened or replaced: the record of $ns (mel_list_rec_put).
/**
 * @param MelState $ns
 * @param string $how
 * @return void
 */
function mel_list_set($ns, $how)
{
    $st = Mel::$state;
    if ($st && $st['rid'] !== $ns['rid'])
    {
        if ($how !== 'replace' && MelLists::$shown === $st['rid'])
        {
            mel_list_rec_moved($st);
            mel_lists_flush();
            MelLists::$park = $st;
        }
        if ($how === 'replace')
            mel_list_rec_drop($st['rid']);
        MelLists::$shown = '';
    }
    if ($how === 'open' || $how === 'replace')
        mel_list_rec_put($ns, mel_list_rec_cur($ns));
    Mel::$state = $ns;
}

// The list of rid $rid remembered (MelLists::$lists) made the live one, the live one remembered (mel_list_set). Not
// remembered or live already: nothing.
/**
 * @param string $rid
 * @return void
 */
function mel_list_take($rid)
{
    if (!isset(MelLists::$lists[$rid]) || (Mel::$state && Mel::$state['rid'] === $rid))
        return;
    $t = microtime(true);
    $s = MelLists::$lists[$rid];
    unset(MelLists::$lists[$rid]);
    $st = unserialize($s);
    if (!is_array($st) || !isset($st['rid']) || $st['rid'] !== $rid)
    {
        mel_log("lists: $rid not read, dropped");
        return;
    }
    /** @var MelState $st */
    mel_list_set($st, 'take');
    MelLists::$shown = $rid;
    mel_log(sprintf('list: %s from LRU, %d bytes, %d ms', $rid, strlen($s), round((microtime(true) - $t) * 1000)));
}

// The list live before (MelLists::$park) remembered as the newest of MelLists::$lists, then mel_lists_trim. At the end of every
// call (MelFw::call_plugin) and before another one is parked.
/**
 * @return void
 */
function mel_lists_flush()
{
    $st = MelLists::$park;
    if (!$st)
        return;
    MelLists::$park = null;
    $t = microtime(true);
    $rid = $st['rid'];
    $s = serialize($st);
    unset($st);
    unset(MelLists::$lists[$rid]);
    MelLists::$lists[$rid] = $s;
    mel_log(sprintf('lists: %s kept, %d bytes, %d ms', $rid, strlen($s), round((microtime(true) - $t) * 1000)));
    mel_lists_trim();
}

// The oldest of MelLists::$lists dropped while there are MEL_LISTS_MAX with the live one, or memory_get_usage() is over
// MEL_LISTS_MEM - the newest too: a list alone over it is not kept. $fetch (before mel_fetch: mel_play_action,
// mel_relist, mel_next_fetch): instead while memory_get_usage() is over memory_limit less 12 MEL_MAX_BYTES - room for
// the tree of a reply (main.php; the decision of the lead 12.12.2026); no memory_limit (-1): nothing.
/**
 * @param bool $fetch
 * @return void
 */
function mel_lists_trim($fetch = false)
{
    $lim = $fetch ? mel_mem_limit() : 0.0;
    while (MelLists::$lists)
    {
        if ($fetch)
            $why = $lim > 0 && memory_get_usage() > $lim - 12 * MEL_MAX_BYTES ? 'before fetch' : '';
        else
            $why = count(MelLists::$lists) >= MEL_LISTS_MAX ? 'over ' . MEL_LISTS_MAX . ' lists' :
                (memory_get_usage() > MEL_LISTS_MEM ? 'memory' : '');
        if ($why === '')
            return;
        reset(MelLists::$lists);
        $rid = strval(key(MelLists::$lists));
        unset(MelLists::$lists[$rid]);
        mel_log(sprintf('lists: %s dropped (%s), %d kept, memory %.1f MB', $rid, $why, count(MelLists::$lists),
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

// The rid of the list screen in input $in: the string of $in->rid, '' none (not set, not a string).
/**
 * @param stdClass $in
 * @return string
 */
function mel_in_rid($in)
{
    return isset($in->rid) && is_string($in->rid) ? $in->rid : '';
}

// The media_url $url of a list screen, "streams:<rid>" or "info:<rid>:<row>" -> array(rid, row): the row of INFO, -1
// for streams; array('', -1) for any other address.
/**
 * @param string $url
 * @return array{string, int}
 */
function mel_list_url($url)
{
    if (!preg_match('/^(?:streams:([0-9a-f]+)|info:([0-9a-f]+):([0-9]+))$/D', $url, $m))
        return array('', -1);
    if (strncmp($url, 'streams:', 8) === 0)
        return array($m[1], -1);
    return array($m[2], intval($m[3]));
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
    if (!MelLists::$lists)
        return;
    $c = isset($in->control_id) ? $in->control_id : '';
    if ($op === PLUGIN_OP_GET_FOLDER_VIEW)
    {
        $u = mel_list_url(isset($in->media_url) && is_string($in->media_url) ? $in->media_url : '');
        if ($u[0] !== '')
            mel_list_take($u[0]);
    }
    else if ($op === PLUGIN_OP_HANDLE_USER_INPUT)
    {
        $rid = mel_in_rid($in);
        if ($rid !== '' && (in_array($c, mel_gc_own(), true) || in_array($c, array('finish', 'gc_chosen', 'lp_chosen'), true)))
            mel_list_take($rid);
    }
}

// The original language of the title of card $mv as a code of mel_lang_code
// (mel_iso_lang): of movie_str of its play_action kept in MelLpv::$ids (Melange's
// own cards, mel_lpv_ids_keep); else (a native card of the Dune) of the tile of the meta of the catalog in memory,
// no request and no read of a file (mel_cpm_mem_noread); '' unknown.
/**
 * @param MelMovie $mv
 * @return string
 */
function mel_list_orig($mv)
{
    $k = mel_lpv_key($mv);
    $l = isset(MelLpv::$ids[$k]) ? mel_iso_lang(MelLpv::$ids[$k]['original_language']) : '';
    if ($l !== '')
        return $l;
    $t = mel_cpm_mem_noread($mv['series'] ? 'series' : 'movie', $mv['imdb'], isset($mv['tmdb']) ? $mv['tmdb'] : '');
    return $t ? mel_iso_lang($t['originalLanguage']) : '';
}

// ISO 639-1 or 639-2 code $l ("ja", "jpn") -> a code of mel_lang_code ("JA";
// Ukrainian UA as on Russian trackers); '' for none or an unknown 639-2 one.
/**
 * @param string $l
 * @return string
 */
function mel_iso_lang($l)
{
    $l = strtolower($l);
    if (preg_match('/^[a-z]{3}$/D', $l))
        return mel_jr_lang($l) !== $l ? mel_lang_code(mel_jr_lang($l)) : '';
    if (!preg_match('/^[a-z]{2}$/D', $l))
        return '';
    return $l === 'uk' ? 'UA' : strtoupper($l);
}

// State of a stream list (Mel::$state): its screen "streams:<rid>", the card,
// season and episode (-1 for a movie), rows in the order of 'sort' and
// 'sort_rev' ($sort, $rev; null $sort: of the settings - mel_rows_sort; none
// from 0.58.0: a source profile with no streams, mel_gc_src), the shell language of play_action,
// 'errors': the reasons of the error streams of its reply (mel_error_streams).
// A row of no 'voice_langs' gets them (mel_row_langs, by mel_list_orig of the
// card): a list sorted anew keeps them.
// view_gcomps.php adds 'gc' - array(sel, top), the last cursor; 'gc_new' -
// the first view of a replaced screen ignores the shell's sel_state; 'gc_prog'
// - progress of the rows for their redraw; 'tier_open' - the group "Не подтверждены" unfolded (mel_gc_lv), of
// this list only: a list of another title opens without it, a new list of this one (mel_relist, mel_finish, the
// sort, the main Debrid) takes it over (mel_gc_put_cursor). A screen replaced by a new list
// sets its cursor only by mel_gc_put_cursor, else 'gc_new' is lost. The one
// writer outside view_gcomps.php: mel_choose keeps 'gc' before it leaves.
// mel_ts_pack_state adds 'pack_only' and 'pack_map': the one row, never shown.
// view_online.php adds 'lp' (the online list), 'lp_on', 'lp_only', 'lp_note'.
// 'debrid_main': the main Debrid by which the releases were chosen: mel_play_pick
// re-picks a release only when the main one changed since then.
/**
 * @param MelErrors $errors
 * @param string|null $sort
 * @param bool $rev
 * @return MelState
 */
function mel_list_state($mv, $s, $e, $rows, $lang, $errors, $sort = null, $rev = false)
{
    if ($sort === null)
    {
        $sort = Mel::$settings['sort'];
        $rev = Mel::$settings['sort_rev'];
    }
    // A file cached on several services: the copy of the main one on top (its status, INFO).
    $orig = null;
    foreach ($rows as $i => $r)
    {
        $rows[$i] = mel_row_pick($r, Mel::$settings['debrid_main']);
        if (!isset($r['voice_langs']))
        {
            $orig = $orig === null ? mel_list_orig($mv) : $orig;
            $rows[$i]['voice_langs'] = mel_row_langs($rows[$i], $orig);
        }
    }
    return array('rid' => mel_rid(), 'movie' => $mv, 's' => $s, 'e' => $e, 'rows' => mel_rows_sort($rows, $sort, $rev),
        'lang' => $lang, 'sort' => $sort, 'sort_rev' => $rev, 'errors' => $errors, 'prof' => Mel::$settings['prof'],
        'lp_prof' => Mel::$settings['lp_prof'], 'debrid_main' => Mel::$settings['debrid_main']);
}

// List $st rebuilt from its own rows for another sort or the main Debrid of its menu (mel_gc_sort, mel_gc_main): each
// row chooses its release and its copy anew by $main (mel_row_pick_auto), the rows sort by $sort and $rev
// (mel_rows_sort), the pair of its profiles (prof, lp_prof) goes on and the online list of $st is kept
// (mel_list_lp_keep). Neither reads nor writes the settings or files: the caller writes its setting and keeps the cursor.
/**
 * @param MelState $st
 * @param string $sort
 * @param bool $rev
 * @param string $main
 * @return MelState
 */
function mel_list_rebuild($st, $sort, $rev, $main)
{
    $rows = array();
    foreach ($st['rows'] as $r)
        $rows[] = mel_row_pick_auto($r, $main);
    $ns = array('rid' => mel_rid(), 'movie' => $st['movie'], 's' => $st['s'], 'e' => $st['e'],
        'rows' => mel_rows_sort($rows, $sort, $rev), 'lang' => $st['lang'], 'sort' => $sort, 'sort_rev' => $rev,
        'errors' => $st['errors'], 'prof' => $st['prof'], 'lp_prof' => $st['lp_prof'], 'debrid_main' => $main);
    if (isset($st['lp_note']))
        $ns['lp_note'] = $st['lp_note'];
    if (isset($st['src_errors']))
        $ns['src_errors'] = $st['src_errors'];
    return mel_list_lp_keep($ns, $st);
}

// List $ns rebuilt from list $st of the same title, episode and profile: the online list of $st goes on with it (its
// rows, cursor and time of the search), kept only when the pair kept its Lampac profile; the refresh of the list
// (mel_relist_screen) keeps it too. The old list's online list itself is not changed.
/**
 * @param MelState $ns
 * @param MelState $st
 * @return MelState
 */
function mel_list_lp_keep($ns, $st)
{
    if (isset($st['lp']) && $ns['lp_prof'] === $st['lp_prof'] && $ns['movie'] === $st['movie'] &&
        $ns['s'] === $st['s'] && $ns['e'] === $st['e'])
        $ns['lp'] = $st['lp'];
    return $ns;
}
