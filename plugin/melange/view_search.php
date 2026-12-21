<?php
// The search screen of the catalog ("srch:<id>" and after a jump of the keyboard "srch:<id>.<n>", view_catalog.php):
// the query line, the own keyboard 3 x 12 (Cyrillic, Latin and digits, layout L2 of the spec), the results under it.
// Each key press changes the state in memory of php_server (MelSrch, by the id of the screen) and answers
// invalidate_folders of the screen. The keyboard has an invisible focusable guard past each edge of every row
// (k_<row>_L, k_<row>_R): a key of the edge size shifted 1 px outward from the edge key (the focus frame barely moves
// when RIGHT or LEFT on the edge key goes to the guard). The first tick with the focus on a guard moves the focus with
// run_default of the keys inside the same rows fragment (the scroll of the result rows stays): from the right guard
// key_rew then key_right to the far key of the row, from the left key_fwd then key_left; from a poster or a key of
// another row to the near key (key_left / key_right). The next tick on a guard of the same row (either side, the
// shell did not move the focus to a key between them) answers plugin_replace_path to the same screen under a new
// media_url (srch:<id>.<n>) with own sel_state on the target key (spec decision 13, probe 8h). ENTER on a guard is the
// action of the same target key. The view timer is one for all ({MEL_SRCH_TICK_MS,
// reset_on_keypress: true} in every view, re-armed by change_behaviour): the tick
// jumps from a guard, polls the background search of the screen (search_bg.php, mel_srch_bg_poll: wait, a reply, or
// past the deadline the background died - the search synchronously, not before the pause below), starts the search at
// once when the query is not searched yet and no job is on its way (mel_srch_launch: the answer in the cache, the job
// of the background or, with no background, the search synchronously; the open with a query calls it too), or waits
// MEL_SRCH_SYNC_PAUSE_MS since the last action before the synchronous search with no background and no answer in the
// cache, else re-arms the timer; an idle screen without a search (the focus unchanged for MEL_SRCH_IDLE_AFTER_MS)
// ticks less often (MEL_SRCH_IDLE_MS). A tick of the last view whose search is gone from memory (the sid is no longer
// in MelCat::$searches) searches the same query again: at once with the background or an answer in the cache, with no
// background and no answer in the cache not before the same pause since the last action.
// A new letter keeps the job on its way (one job in flight; a query shorter than MEL_SRCH_MIN lets it go): the reply
// of the job of an older query goes to the screen at once (its rows, "Ищу…" while the query differs from searched), an
// empty answer or an error of the older query is not shown, and the current query starts in the same tick.
// The query is in no log: the log gets its length and the state only (not every tick: a jump, a search, an idle
// change). The recent queries (data_dir/search_recent.json, at most 3: spec section 6, decision 10) are the GComps row
// of chips under the keyboard when the query is shorter than MEL_SRCH_MIN and there are records; a chip starts its
// query at once (cache, background, synchronously) and turns the focus to the kb3 key nearest by x to it; ENTER on a
// tile of the results remembers the query; POP UP on a chip clears the recent queries and puts the focus on "A".
// "Ищу…" is shown while the job is on its way, "Nothing found" and the error of the server are a title row without
// tiles. Needs view_catalog.php (MelCat, mel_catv_row_defs, mel_catv_title_row, mel_catv_invalidate, mel_catv_open_act,
// mel_catv_pane_r, mel_catv_rows_titles, mel_catv_tab_name, mel_catv_rid, mel_catv_list, mel_catv_search_drop,
// mel_catv_enter, mel_catv_menu, mel_catv_lang, mel_catv_in, mel_catv_input), catalog.php (mel_cat_search,
// mel_cat_query, MEL_CAT_QUERY_MAX, MEL_CATV_SEARCHES), search_bg.php (the background job and the cache of answers),
// kit.php (MelKit), playback.php (mel_replace_act), main.php (mel_tr, mel_input, mel_rid, mel_log, mel_now,
// mel_data_dir, mel_write_file, mel_screen_key_acts). PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

require_once dirname(__FILE__) . '/search_bg.php';

// The timer of the views of the screen, ms (guards, the search and the poll count on it) and the one in idle; the
// focus unchanged for MEL_SRCH_IDLE_AFTER_MS, ms, is idle.
define('MEL_SRCH_TICK_MS', 150);
define('MEL_SRCH_IDLE_MS', 1000);
define('MEL_SRCH_IDLE_AFTER_MS', 300000);
// The attempts in a row from one guard row (either side) with no other focus between them at most (a loop if the
// shell does not apply sel_state): further ticks on it do not jump, the timer stays.
define('MEL_SRCH_JUMP_MAX', 3);
// The pause after the last action before the synchronous search with no background, ms (spec section 5 item 7): a
// synchronous search holds php_server 2.4-4.7 s; the background job starts at once (decision 3).
define('MEL_SRCH_SYNC_PAUSE_MS', 500);
// The query length the search starts from (spec decision 8).
define('MEL_SRCH_MIN', 2);
// The screens of the search in memory at most: the oldest used is dropped with its search (mel_srch_add).
define('MEL_SRCH_SCREENS', 8);
// The recent queries of the screen (spec section 6, decision 10): data_dir/search_recent.json {"v": 1, "items": [...]},
// at most MEL_SRCH_RECENT_N queries, the newest first; a query as typed, trimmed and one line (mel_cat_query); a
// repeat (the same mel_cat_query) is moved to the top, not doubled. A broken or empty file is as none.
define('MEL_SRCH_RECENT_FILE', 'search_recent.json');
define('MEL_SRCH_RECENT_V', 1);
define('MEL_SRCH_RECENT_N', 3);
define('MEL_SRCH_RECENT_MAX', 8192);

class MelSrch
{
    // By the id of the screen (the part after "srch:"): the query as typed, the layout ('cyr', 'lat', 'num'), the
    // number of the last view (the tick action carries it), the id of the search of the results ('' none), the query
    // last searched (to not search the same text again on the next tick of the timer), the revision of the media_url
    // (srch:<id>.<rev>) and the target key of the replace_path jump to set in the next view's sel_state, the time of
    // the last action t_last (a key, a jump, a focus change between ticks; for the idle and the pause of the
    // synchronous search with no background), the focus the screen expects on the next tick (a replace_path jump
    // writes there the target key not seen yet), the last guard jumped from and the attempts in a row from its row
    // (either side), whether the screen is idle, the number of its background job (0 none)
    // and the query of that job after mel_cat_query ('' none; a new letter keeps the job, its reply is parsed by its
    // own query) and the note under the keyboard: '' rows, or the translation key of the title row ("Nothing found",
    // the error of the server). Memory of php_server only.
    /** @var array<string, MelSrchScreen> */
    public static $screens = array();
}

// The keyboard layouts: one table, three rows of twelve keys each (spec section 4). A letter is stored lowercase (the
// query gets lowercase letters, the key shows it in uppercase); 'space' and 'del' are the two service keys, 'sw:<layout>'
// a switch key that opens that layout. All three layouts have the same ids and x positions.
/**
 * @return array<string, list<list<string>>>
 */
function mel_srch_layouts()
{
    static $t = null;
    if ($t === null)
        $t = array(
            'cyr' => array(
                array('й', 'ц', 'у', 'к', 'е', 'н', 'г', 'ш', 'щ', 'з', 'х', 'ъ'),
                array('ф', 'ы', 'в', 'а', 'п', 'р', 'о', 'л', 'д', 'ж', 'э', 'ё'),
                array('я', 'ч', 'с', 'м', 'и', 'т', 'ь', 'б', 'ю', 'space', 'del', 'sw:lat')),
            'lat' => array(
                array('q', 'w', 'e', 'r', 't', 'y', 'u', 'i', 'o', 'p', '-', '&'),
                array('a', 's', 'd', 'f', 'g', 'h', 'j', 'k', 'l', ':', '\'', 'sw:num'),
                array('z', 'x', 'c', 'v', 'b', 'n', 'm', ',', '.', 'space', 'del', 'sw:cyr')),
            'num' => array(
                array('1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '-', '+'),
                array(':', '\'', '&', '.', ',', '!', '?', '/', '(', ')', '"', 'sw:lat'),
                array('«', '»', '№', '#', '*', '%', '@', '=', ';', 'space', 'del', 'sw:cyr')));
    return $t;
}

// The label of the switch key to layout $to: the one place of the captions ("ABC", "123", "РУС"): the key is signed
// with the layout it opens (spec decisions 12 and 14, variant L2).
/**
 * @param string $to
 * @param string $lang
 * @return string
 */
function mel_srch_switch_label($to, $lang)
{
    $k = $to === 'lat' ? 'srch_kb_lat' : ($to === 'num' ? 'srch_kb_num' : 'srch_kb_cyr');
    return mel_tr($lang, $k);
}

// A cell is a letter or a digit (text 1, uppercase on the key) or a sign (text 2).
/**
 * @param string $cell
 * @return bool
 */
function mel_srch_is_alnum($cell)
{
    return $cell !== '' && preg_match('/^[0-9a-zа-яё]+$/uD', $cell) === 1;
}

// The text shown on the key of cell $cell; '' for the service keys with pictures.
/**
 * @param string $cell
 * @param string $lang
 * @return string
 */
function mel_srch_cell_label($cell, $lang)
{
    if (substr($cell, 0, 3) === 'sw:')
        return mel_srch_switch_label(strval(substr($cell, 3)), $lang);
    if ($cell === 'space' || $cell === 'del')
        return '';
    return mel_srch_is_alnum($cell) ? mb_strtoupper($cell, 'UTF-8') : $cell;
}

// The caption of the item of a key (for the shell): the text of the key or the name of its picture key.
/**
 * @param string $cell
 * @param string $lang
 * @return string
 */
function mel_srch_cell_caption($cell, $lang)
{
    if ($cell === 'space')
        return mel_tr($lang, 'srch_key_space');
    if ($cell === 'del')
        return mel_tr($lang, 'srch_key_del');
    return mel_srch_cell_label($cell, $lang);
}

// The name of the icon of a service key, '' for the other cells.
/**
 * @param string $cell
 * @return string
 */
function mel_srch_cell_icon($cell)
{
    return $cell === 'space' ? 'k_icon_space' : ($cell === 'del' ? 'k_icon_delete' : '');
}

// The font size of a key: 30 for a letter or a sign, 24 for a switch key.
/**
 * @param string $cell
 * @return int
 */
function mel_srch_cell_px($cell)
{
    return substr($cell, 0, 3) === 'sw:' ? MEL_K_PX_CAPTION : MEL_K_PX_ROW;
}

// The colour of a key: letters, digits and pictures text 1, signs and switch keys text 2.
/**
 * @param string $cell
 * @return string
 */
function mel_srch_cell_color($cell)
{
    if (substr($cell, 0, 3) === 'sw:')
        return MEL_K_C_TEXT2;
    return mel_srch_is_alnum($cell) || mel_srch_cell_icon($cell) !== '' ? MEL_K_C_TEXT1 : MEL_K_C_TEXT2;
}

/**
 * @param int $r
 * @param int $c
 * @return string
 */
function mel_srch_key_id($r, $c)
{
    return "k_{$r}_{$c}";
}

// The long form of sel_state with the focus on key $id (as KB rows--selection: row kb<r>, the item and pri:1).
/**
 * @param string $id
 * @return string
 */
function mel_srch_sel($id)
{
    $r = substr($id, 2, 1);
    return "1\n0\n\nkb$r\n$id\npri:1\n$id\n1\n1\n";
}

// The query line as a kit row (width of columns 1..12 of a wide page): the magnifier, the query with the cursor or
// the grey placeholder, at the right the grey hint about voice or "Searching…" ($busy) in its place. Its line is at 0;
// the screen moves it by the grid and the rhythm.
/**
 * @param string $q
 * @param bool $busy
 * @param string $lang
 * @return MelKitItem
 */
function mel_srch_qitem($q, $busy, $lang)
{
    list(, $w) = MelKit::span('wide', 1, 12);
    $hint = mel_tr($lang, $busy ? 'pick_busy' : 'srch_voice');
    $vw = MelKit::w($hint, MEL_K_PX_SECONDARY);
    $icon = MelKit::icon_slot('k_icon_search', MEL_K_ICON_SEARCH, MEL_K_C_TEXT2);
    $cursor = MelKit::rect(MEL_K_C_ACCENT, MEL_K_SRCH_CURSOR_W, MEL_K_PX_PAGE_TITLE, array('id' => 'srch_cursor'));
    $vt = MelKit::text($hint, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3);
    if ($q !== '')
    {
        $room = max(0, $w - MEL_K_ICON_SEARCH - MEL_K_ICON_GAP_BUTTON - MEL_K_SRCH_CURSOR_W - 2 * MEL_K_GAP_XS - $vw);
        $t = MelKit::text(MelKit::cut($q, MEL_K_PX_PAGE_TITLE, MEL_K_FACE_REGULAR, $room), MEL_K_PX_PAGE_TITLE,
            MEL_K_C_TEXT1);
        $items = array($icon, $t, $cursor, MelKit::spring(), $vt);
    }
    else
    {
        $t = MelKit::text(mel_tr($lang, 'srch_placeholder'), MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT3);
        $items = array($icon, $cursor, $t, MelKit::spring(), $vt);
    }
    $row = MelKit::row($items, array(MEL_K_ICON_GAP_BUTTON, MEL_K_GAP_XS, MEL_K_GAP_XS), 'srch_qline', array('w' => $w));
    return MelKit::cell($row, $w, 'left');
}

// The kit row of row $r (1..3) of layout $layout: twelve keys, id k_<r>_<c>, each with its focusable component,
// and the invisible focusable guards at its edges, id mel_srch_guard_id (MelKit::key_guarded_row): each guard is a
// key box shifted 1 px outward from the edge key (left x = first key x - 1, right x = last key x + 1).
/**
 * @param string $layout
 * @param int $r
 * @param string $lang
 * @return MelKitItem
 */
function mel_srch_kb_item($layout, $r, $lang)
{
    $layouts = mel_srch_layouts();
    if (!isset($layouts[$layout]))
        $layout = 'cyr';
    $items = array();
    foreach ($layouts[$layout][$r - 1] as $c => $cell)
    {
        $id = mel_srch_key_id($r, $c);
        $icon = mel_srch_cell_icon($cell);
        $items[] = MelKit::key_cap($icon === '' ? mel_srch_cell_label($cell, $lang) : '', $icon,
            mel_srch_cell_px($cell), mel_srch_cell_color($cell), MEL_K_SRCH_KEY, MEL_K_SRCH_KEY, array('id' => $id));
    }
    return MelKit::key_guarded_row($items, MEL_K_GAP_XS, MEL_K_SRCH_KEY, MEL_K_SRCH_KEY,
        mel_srch_guard_id($r, 'L'), mel_srch_guard_id($r, 'R'), 'kb' . $r);
}

// A row of GComps for a screen of rows.
/**
 * @param string $id
 * @param list<MelGcComp> $defs
 * @param int $h
 * @param bool|null $focusable
 * @param array<string, mixed>|null $ui
 * @return array<string, mixed>
 */
function mel_srch_gcomps_row($id, $defs, $h, $focusable = null, $ui = null)
{
    return array(
        PluginRow::type => PLUGIN_ROW_TYPE_GCOMPS,
        PluginRow::id => $id,
        PluginRow::title => null,
        PluginRow::ui_level => 0,
        PluginRow::height => $h,
        PluginRow::inactive_height => $h,
        PluginRow::focusable => $focusable,
        PluginRow::data => array(
            PluginGCompsRow::defs => $defs,
            PluginGCompsRow::ui_state => $ui,
            PluginGCompsRow::width => 1920));
}

/**
 * @param int $h
 * @return array<string, mixed>
 */
function mel_srch_vgap($h)
{
    return array(PluginRow::type => PLUGIN_ROW_TYPE_VGAP, PluginRow::height => $h, PluginRow::inactive_height => $h);
}

// The id of the screen and the revision of its media_url from "srch:<id>" or "srch:<id>.<rev>": array(id, rev).
/**
 * @param string $media_url
 * @return array{string, int}
 */
function mel_srch_url_parts($media_url)
{
    $rest = strval(substr($media_url, strlen('srch:')));
    $dot = strpos($rest, '.');
    if ($dot === false)
        return array($rest, 0);
    return array(substr($rest, 0, $dot), intval(substr($rest, $dot + 1)));
}

// The id of the screen by its media_url ("srch:<id>" or "srch:<id>.<rev>").
/**
 * @param string $media_url
 * @return string
 */
function mel_srch_id($media_url)
{
    $p = mel_srch_url_parts($media_url);
    return $p[0];
}

// The guard of row $r at the edge $side ('L' or 'R'): k_<r>_L, k_<r>_R.
/**
 * @param int $r
 * @param string $side
 * @return string
 */
function mel_srch_guard_id($r, $side)
{
    return "k_{$r}_{$side}";
}

// What key id $id means on layout $layout: array($r, $c, $side) of a key k_<r>_<c> (side '') or a guard k_<r>_L /
// k_<r>_R (side 'L' or 'R', $c the far key of the row on $layout); null if $id is no key and no guard.
/**
 * @param string $id
 * @param string $layout
 * @return array{int, int, string}|null
 */
function mel_srch_key_parts($id, $layout)
{
    if (!preg_match('/^k_([1-3])_([0-9]{1,2}|[LR])$/D', $id, $m))
        return null;
    $r = intval($m[1]);
    if ($m[2] === 'L' || $m[2] === 'R')
    {
        $lays = mel_srch_layouts();
        if (!isset($lays[$layout]))
            $layout = 'cyr';
        return array($r, $m[2] === 'L' ? count($lays[$layout][$r - 1]) - 1 : 0, $m[2]);
    }
    return array($r, intval($m[2]), '');
}

// The row of guard id $id (k_<row>_L / k_<row>_R): 1..3, or 0 if $id is not a guard.
/**
 * @param string $id
 * @return int
 */
function mel_srch_guard_row($id)
{
    return preg_match('/^k_([1-3])_[LR]$/D', $id, $m) === 1 ? intval($m[1]) : 0;
}

// The target key of guard $side ('L' or 'R') of row $r on $layout when the focus came from $from (the tick T and
// ENTER on a guard): the near key of the row (key_left from the right guard, key_right from the left) when $from is
// not empty and not a key k_<r>_<col> of the same row (a poster or a key of another row); the far key round the row
// when $from is empty or a key of the same row. -> array($col, $id, $to_near).
/**
 * @param int $r
 * @param string $side
 * @param string $layout
 * @param string $from
 * @return array{int, string, bool}
 */
function mel_srch_guard_target($r, $side, $layout, $from)
{
    $layouts = mel_srch_layouts();
    $lay = isset($layouts[$layout]) ? $layout : 'cyr';
    $n = count($layouts[$lay][$r - 1]);
    $far = $side === 'L' ? $n - 1 : 0;
    $near = $side === 'L' ? 0 : $n - 1;
    $to_near = $from !== '' && preg_match('/^k_' . $r . '_[0-9]{1,2}$/D', $from) !== 1;
    $col = $to_near ? $near : $far;
    return array($col, mel_srch_key_id($r, $col), $to_near);
}

// The state of a new screen: empty query, Cyrillic layout, no view and no search yet, revision $rev of the media_url,
// the time of the last action now.
/**
 * @param int $rev
 * @return MelSrchScreen
 */
function mel_srch_state($rev = 0)
{
    return array('q' => '', 'layout' => 'cyr', 'view' => 0, 'sid' => '', 'searched' => '',
        'rev' => intval($rev), 'jump' => '', 't_last' => mel_now(), 'focus' => '', 'guard' => '', 'streak' => 0,
        'idle' => false, 'job' => 0, 'job_q' => '', 'note' => '');
}

// Moves the screen $id to the end of MelSrch::$screens (the last used; no reference to its state is kept here).
// Never call it while holding a reference to the state ($s = &MelSrch::$screens[$id]): unset detaches that reference
// from the entry written back.
/**
 * @param string $id
 * @return void
 */
function mel_srch_touch($id)
{
    if (!isset(MelSrch::$screens[$id]))
        return;
    $s = MelSrch::$screens[$id];
    unset(MelSrch::$screens[$id]);
    MelSrch::$screens[$id] = $s;
}

// Drops the search of screen state $s: its sid with its listings (no result rows); no sid - nothing.
/**
 * @param MelSrchScreen $s
 * @return void
 */
function mel_srch_drop_sid(&$s)
{
    if ($s['sid'] !== '')
    {
        mel_catv_search_drop($s['sid']);
        $s['sid'] = '';
    }
}

// The background job of screen state $s let go (its number dropped): a reply of it is never taken.
/**
 * @param MelSrchScreen $s
 * @param string $why
 * @return void
 */
function mel_srch_bg_forget(&$s, $why)
{
    $gen = intval($s['job']);
    $s['job'] = 0;
    $s['job_q'] = '';
    if ($gen !== 0)
        mel_srch_bg_abandon($gen, $why);
}

// Sets the query of screen state $s to $q as is (the typed text); mel_cat_query tells whether the normalized query
// changed: then the job of the screen is let go only if the query became shorter than MEL_SRCH_MIN (no rows then, spec
// section 3; a longer query keeps the job of its own query), searched and note reset, the time of the last action now
// (for the idle). -> changed.
/**
 * @param MelSrchScreen $s
 * @param string $q
 * @return bool
 */
function mel_srch_set_query(&$s, $q)
{
    $q = strval($q);
    $was = mel_cat_query($s['q']);
    $s['q'] = $q;
    $now = mel_cat_query($q);
    if ($now === $was)
        return false;
    if ($s['job'] !== 0 && mb_strlen($now, 'UTF-8') < MEL_SRCH_MIN)
        mel_srch_bg_forget($s, 'a short query');
    $s['searched'] = '';
    $s['note'] = '';
    $s['t_last'] = mel_now();
    return true;
}

// A query shorter than MEL_SRCH_MIN: no results, the old search dropped, the job of the screen (if any) let go,
// searched = query, no note. A line of the log when the state changed (or not the tick). -> changed.
/**
 * @param MelSrchScreen $s
 * @param string $what
 * @return bool
 */
function mel_srch_short(&$s, $what)
{
    $q = mel_cat_query($s['q']);
    $changed = $s['searched'] !== $q || $s['sid'] !== '' || $s['note'] !== '';
    mel_srch_bg_forget($s, 'a short query');
    mel_srch_drop_sid($s);
    $s['searched'] = $q;
    $s['note'] = '';
    if ($changed || $what !== 'tick')
        mel_log(sprintf('search: %s: len %d, short, no rows', $what, mb_strlen($q, 'UTF-8')));
    return $changed;
}

// Adds a new empty state of screen $id (media_url revision $rev) and keeps at most MEL_SRCH_SCREENS screens: the
// oldest used is dropped with its search.
/**
 * @param string $id
 * @param int $rev
 * @return void
 */
function mel_srch_add($id, $rev)
{
    MelSrch::$screens[$id] = mel_srch_state($rev);
    while (count(MelSrch::$screens) > MEL_SRCH_SCREENS)
    {
        reset(MelSrch::$screens);
        $old = strval(key(MelSrch::$screens));
        mel_srch_drop_sid(MelSrch::$screens[$old]);
        mel_srch_bg_forget(MelSrch::$screens[$old], 'the screen gone');
        unset(MelSrch::$screens[$old]);
    }
}

// Opens the search screen: a new id ("srch:<id>"), a new state; $q the initial query (empty: the empty screen). With
// $q the search starts at once through mel_srch_launch (an answer in the cache, the background job with "Ищу…" and
// the poll on the view timer, or synchronously with no background). At most MEL_SRCH_SCREENS screens stay in
// memory: the oldest used is dropped with its search. -> the action that opens the screen over the current one.
/**
 * @param string $q
 * @return MelAction
 */
function mel_srch_open($q = '')
{
    do
    {
        $id = substr(mel_rid(), 0, 8);
    }
    while (isset(MelSrch::$screens[$id]));
    $q = $q === '' ? '' : mel_cat_query($q);
    mel_srch_add($id, 0);
    $s = &MelSrch::$screens[$id];
    mel_srch_set_query($s, $q);
    $lang = mel_catv_lang();
    mel_log(sprintf('search: open, len %d, layout cyr', mb_strlen($q, 'UTF-8')));
    if ($q !== '')
        mel_srch_launch($id, $lang, 'open');
    return mel_catv_open_act('srch:' . $id, mel_tr($lang, 'cat_search'));
}

// The search of screen $id by its query after mel_cat_query: shorter than MEL_SRCH_MIN leaves no results; an answer
// ready in the cache (mel_srch_cache_found: for each type a fresh first page of catalog.php or a fresh mark of an empty
// answer) is the rows at once without a request; else the job of the background (mel_srch_bg_start: "Ищу…" on the
// view, the poll on the view timer), with no background (or it died) the search synchronously (mel_srch_search).
// Called by the tick, the open with a query and the tick after the background died. $what: for the log ("open",
// "tick"). -> the number of rows.
/**
 * @param string $id
 * @param string $lang
 * @param string $what
 * @return int
 */
function mel_srch_launch($id, $lang, $what)
{
    if (!isset(MelSrch::$screens[$id]))
        return 0;
    $s = &MelSrch::$screens[$id];
    $q = mel_cat_query($s['q']);
    if (mb_strlen($q, 'UTF-8') < MEL_SRCH_MIN)
    {
        mel_srch_short($s, $what);
        return 0;
    }
    $found = mel_srch_cache_found($q, $lang);
    if ($found !== null)
        return mel_srch_apply($id, $lang, $found, 'cache');
    // A new job or the synchronous search replaces the note of the previous answer (its old rows stay under "Ищу…").
    $s['note'] = '';
    mel_srch_bg_forget($s, 'a new search');
    if (mel_srch_bg_why() === '')
    {
        $gen = mel_srch_bg_start($q);
        if ($gen !== 0)
        {
            $s['job'] = $gen;
            $s['job_q'] = $q;
            return 0;
        }
    }
    return mel_srch_search($id, $lang, $what);
}

// Whether the synchronous search of query $q of state $s must wait for the pause MEL_SRCH_SYNC_PAUSE_MS after the last
// action $now: true with no background (mel_srch_bg_why non-empty, the same check as mel_srch_launch), no answer in
// the cache and less than the pause since t_last (a letter or a focus change); false with the background, an answer in
// the cache (it shows at once even with no background) or the pause passed.
/**
 * @param MelSrchScreen $s
 * @param string $q
 * @param string $lang
 * @param float $now
 * @return bool
 */
function mel_srch_sync_wait($s, $q, $lang, $now)
{
    if (mel_srch_bg_why() === '')
        return false;
    if (($now - floatval($s['t_last'])) * 1000 >= MEL_SRCH_SYNC_PAUSE_MS)
        return false;
    return mel_srch_cache_found($q, $lang) === null;
}

// The search of the state $id of screen synchronously (mel_srch_launch with no background: no php-cgi, exec failed,
// died; also the poll of a dead job): the query after mel_cat_query; the first pages of movies and series by
// mel_cat_search (no fill: the short row as it is, spec decision 9) and their placement into the screen
// (mel_srch_apply: listings, sid, the marks of empty answers, the notes). $what: for the log ("open", "tick"). -> the
// number of rows.
/**
 * @param string $id
 * @param string $lang
 * @param string $what
 * @return int
 */
function mel_srch_search($id, $lang, $what)
{
    if (!isset(MelSrch::$screens[$id]))
        return 0;
    $s = &MelSrch::$screens[$id];
    $q = mel_cat_query($s['q']);
    $start = mel_now();
    $found = mel_cat_search($q, array('movie' => mel_catv_tab_name('movie', $lang),
        'series' => mel_catv_tab_name('series', $lang)), $start);
    return mel_srch_apply($id, $lang, $found, $what);
}

// Whether the answer $found (as mel_cat_search: type => array(st, res)) has at least one tile in some type.
/**
 * @param array<string, array{st: MelCatState, res: MelCatResult}> $found
 * @return bool
 */
function mel_srch_found_has_rows($found)
{
    foreach (array('movie', 'series') as $type)
        if (isset($found[$type]) && $found[$type]['res']['tiles'])
            return true;
    return false;
}

// Takes the results $found of query $q of screen $id (as mel_cat_search: type => array(st, res)) into the screen:
// the previous search of the screen dropped (mel_srch_drop_sid), the listings of the types that answered with tiles in
// MelCat::$lists and MelCat::$searches under a new sid (the oldest searches past MEL_CATV_SEARCHES dropped); a type
// failed (no reply) and no type with tiles - the note cat_search_failed (even when the other type answered empty), a
// type with tiles while one failed - the rows of the answered type; both types answered and no tiles - the note
// cat_search_none; the empty answers kept in MelSrchCache (mel_srch_cache_put: no record for a query with a failed
// type, a hit in the cache keeps the time of the server's answer). $what: for the log ("open", "tick", "bg", "cache").
// $q: the query of the answer (null: the query of the screen; the reply of the job of an older query comes with its
// own). -> the number of rows. A line of the log: the length, the rows, the layout, never the query.
/**
 * @param string $id
 * @param string $lang
 * @param array<string, array{st: MelCatState, res: MelCatResult}> $found
 * @param string $what
 * @param string|null $q
 * @return int
 */
function mel_srch_apply($id, $lang, $found, $what, $q = null)
{
    if (!isset(MelSrch::$screens[$id]))
        return 0;
    $s = &MelSrch::$screens[$id];
    $q = $q === null ? mel_cat_query($s['q']) : mel_cat_query($q);
    mel_srch_drop_sid($s);
    $sid = substr(mel_rid(), 0, 8);
    while (isset(MelCat::$searches[$sid]))
        $sid = substr(mel_rid(), 0, 8);
    $rids = array();
    $failed = false;
    foreach (array('movie', 'series') as $type)
    {
        if (!isset($found[$type]))
        {
            $failed = true;
            continue;
        }
        $f = $found[$type];
        $res = $f['res'];
        if ($res['err'] !== '' && !$res['tiles'])
        {
            $failed = true;
            continue;
        }
        if (!$res['tiles'])
            continue;
        $st = $f['st'];
        $st['row']['sid'] = $sid;
        $rid = mel_catv_rid($st['row']);
        MelCat::$lists[$rid] = mel_catv_list($st, $res['tiles'], $res['stale']);
        $rids[] = $rid;
    }
    if ($rids)
    {
        MelCat::$searches[$sid] = $rids;
        $s['sid'] = $sid;
    }
    while (count(MelCat::$searches) > MEL_CATV_SEARCHES)
    {
        reset(MelCat::$searches);
        mel_catv_search_drop(strval(key(MelCat::$searches)));
    }
    $s['searched'] = $q;
    if ($failed)
        $s['note'] = $rids ? '' : 'cat_search_failed';
    else
        $s['note'] = $rids ? '' : 'cat_search_none';
    mel_srch_cache_put($q, $found);
    $why = $s['note'] === 'cat_search_failed' ? ', failed' : ($s['note'] === 'cat_search_none' ? ', none' : '');
    mel_log(sprintf('search: %s: len %d, rows %d, layout %s%s', $what, mb_strlen($q, 'UTF-8'), count($rids),
        $s['layout'], $why));
    return count($rids);
}

// The rows of the results of the state $s: "Movies", "Series" (mel_catv_row_defs, an empty type hidden); a query
// shorter than MEL_SRCH_MIN has none even before the tick. A completed search with no rows shows its note
// (cat_search_none, cat_search_failed) as one title row without tiles, while the query is the one searched.
/**
 * @param MelSrchScreen $s
 * @param string $lang
 * @return list<array<string, mixed>>
 */
function mel_srch_result_defs($s, $lang)
{
    $defs = array();
    $q = mel_cat_query($s['q']);
    if (mb_strlen($q, 'UTF-8') < MEL_SRCH_MIN)
        return $defs;
    if ($s['note'] !== '' && $s['searched'] === $q)
        return array(mel_catv_title_row('srch_note', mel_tr($lang, $s['note'])));
    $sid = $s['sid'];
    if ($sid === '' || !isset(MelCat::$searches[$sid]))
        return $defs;
    foreach (MelCat::$searches[$sid] as $rid)
    {
        if (!isset(MelCat::$lists[$rid]))
            continue;
        $list = MelCat::$lists[$rid];
        if (!$list['tiles'])
            continue;
        $defs = array_merge($defs, mel_catv_row_defs($list, $lang));
    }
    return $defs;
}

// --- Recent queries (spec section 6).

// The path of the file of the recent queries in data_dir; '' without data_dir.
/**
 * @return string
 */
function mel_srch_recent_path()
{
    $dir = mel_data_dir();
    return $dir !== '' ? $dir . '/' . MEL_SRCH_RECENT_FILE : '';
}

// The recent queries of the file $path: at most MEL_SRCH_RECENT_N, each after mel_cat_query (trimmed, one line, cut),
// no empty and no repeat by mel_cat_query, the order kept. No file, an empty or unreadable file, too big or broken:
// array(), no warning of PHP.
/**
 * @param string $path
 * @return list<string>
 */
function mel_srch_recent_read($path)
{
    if ($path === '')
        return array();
    clearstatcache();
    if (!is_file($path))
        return array();
    $size = @filesize($path);
    if (!is_int($size) || $size <= 0 || $size > MEL_SRCH_RECENT_MAX)
        return array();
    $text = @file_get_contents($path);
    if (!is_string($text))
        return array();
    $j = json_decode($text, true);
    if (!is_array($j) || !isset($j['v'], $j['items']) || $j['v'] !== MEL_SRCH_RECENT_V || !is_array($j['items']))
        return array();
    $out = array();
    foreach ($j['items'] as $v)
    {
        if (!is_string($v))
            continue;
        $q = mel_cat_query($v);
        if ($q === '' || in_array($q, $out, true))
            continue;
        $out[] = $q;
        if (count($out) >= MEL_SRCH_RECENT_N)
            break;
    }
    return $out;
}

// The recent queries of data_dir.
/**
 * @return list<string>
 */
function mel_srch_recent_list()
{
    return mel_srch_recent_read(mel_srch_recent_path());
}

// The recent queries $list (cleaned as mel_srch_recent_read) written as the file (v 1, items) atomically (mel_write_file,
// 0600): '' written, else why not: 'no dir', 'json', 'write'.
/**
 * @param list<string> $list
 * @return string
 */
function mel_srch_recent_save($list)
{
    $path = mel_srch_recent_path();
    if ($path === '')
        return 'no dir';
    $out = array();
    foreach ($list as $v)
    {
        $q = mel_cat_query($v);
        if ($q === '' || in_array($q, $out, true))
            continue;
        $out[] = $q;
        if (count($out) >= MEL_SRCH_RECENT_N)
            break;
    }
    $json = json_encode(array('v' => MEL_SRCH_RECENT_V, 'items' => $out));
    if (!is_string($json))
        return 'json';
    return mel_write_file($path, $json) ? '' : 'write';
}

// The query $q (as typed; trimmed, one line, mel_cat_query) added to the top of the recent queries: the same
// mel_cat_query is moved to the top with the text as typed now, not doubled; at most MEL_SRCH_RECENT_N, the oldest
// dropped; the file written anew (mel_srch_recent_save). -> the list after it (array() if $q is empty). A line of the
// log with its length, never the query.
/**
 * @param string $q
 * @return list<string>
 */
function mel_srch_recent_add($q)
{
    $q = mel_cat_query($q);
    if ($q === '')
        return array();
    $out = array($q);
    foreach (mel_srch_recent_list() as $o)
    {
        if ($o === $q)
            continue;
        $out[] = $o;
        if (count($out) >= MEL_SRCH_RECENT_N)
            break;
    }
    $why = mel_srch_recent_save($out);
    mel_log(sprintf('search: recent: added, len %d, %d entries%s', mb_strlen($q, 'UTF-8'), count($out),
        $why !== '' ? ", not saved ($why)" : ''));
    return $out;
}

// The file of the recent queries removed: no recent queries after it; no warning of PHP. A line of the log (no query).
/**
 * @return void
 */
function mel_srch_recent_clear()
{
    $path = mel_srch_recent_path();
    if ($path !== '')
    {
        clearstatcache();
        if (is_file($path) || is_link($path))
            @unlink($path);
    }
    mel_log('search: recent: cleared');
}

// The number n of a chip id "rc_<n>", or -1 for another id.
/**
 * @param string $id
 * @return int
 */
function mel_srch_chip_index($id)
{
    return preg_match('/^rc_([0-9]{1,2})$/D', $id, $m) === 1 ? intval($m[1]) : -1;
}

// The width of the chip of a recent query $text: the pads, the history icon, its gap and the text at
// MEL_K_PX_SECONDARY (as MelKit::recent_chip builds it).
/**
 * @param string $text
 * @return int
 */
function mel_srch_recent_chip_w($text)
{
    return 2 * MEL_K_SRCH_RECENT_PAD + MEL_K_ICON_HISTORY + MEL_K_SRCH_RECENT_ICON_GAP +
        MelKit::w(mel_clean($text), MEL_K_PX_SECONDARY);
}

// The GComps row of the recent queries $texts (at most MEL_SRCH_RECENT_N, the ids rc_<n> of the indexes of $texts):
// the heading (MEL_K_PX_ROW_TITLE, text 1) over MelKit::recent_row of the chips that fit the width of the wide page
// (MelKit::span('wide', 1, 12)), the stack in the grid moved MEL_K_GAP_L down (a text of the kit has its top under its
// line); ui_state items only for the chips shown. -> array(item, ui_state, height in px), or null when no chip fits.
/**
 * @param list<string> $texts
 * @param string $lang
 * @return array{MelKitItem, array<string, mixed>, int}|null
 */
function mel_srch_recent_row($texts, $lang)
{
    $chips = array();
    foreach ($texts as $i => $t)
        $chips[] = MelKit::recent_chip($t, 'rc_' . $i);
    list(, $max_w) = MelKit::span('wide', 1, 12);
    $row = MelKit::recent_row($chips, $max_w, MEL_SRCH_RECENT_N, 'srch_recent');
    if (!$row['defs'])
        return null;
    $head = MelKit::text(mel_tr($lang, 'srch_recent_title'), MEL_K_PX_ROW_TITLE, MEL_K_C_TEXT1, array('w' => $max_w));
    $item = MelKit::in_grid(MelKit::stack(array($head, $row), 'm', 'srch_recent'), 'wide', 1, 12, MEL_K_GAP_L);
    $ui = array();
    foreach ($row['ids'] as $id)
    {
        $i = mel_srch_chip_index($id);
        if ($i < 0 || !isset($texts[$i]))
            continue;
        $ui[] = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => $id,
            GCompItemDef::caption => $texts[$i], GCompItemDef::icon_url => null);
    }
    return array($item, array(GCompUiStateDef::items => $ui, GCompUiStateDef::title => null,
        GCompUiStateDef::bg_url => null, GCompUiStateDef::poster_url => null, GCompUiStateDef::view_params => null),
        intval(ceil($item['bottom'])));
}

// The kb3 key nearest by x to chip $n of the recent queries $texts, as MelKit::recent_row lays them out (the chips that
// do not fit are skipped, the ids are the indexes of $texts); the nearest of the twelve columns by the centre of the
// chip and the centre of the key, a tie to the left key. -> k_3_<col>, '' when that chip is not shown.
/**
 * @param list<string> $texts
 * @param int $n
 * @return string
 */
function mel_srch_recent_key($texts, $n)
{
    list($left, $max_w) = MelKit::span('wide', 1, 12);
    $used = 0;
    $fit = 0;
    $centre = null;
    foreach ($texts as $i => $t)
    {
        if ($fit >= MEL_SRCH_RECENT_N)
            break;
        $w = mel_srch_recent_chip_w($t);
        $gap = $fit > 0 ? MEL_K_SRCH_RECENT_GAP : 0;
        if ($used + $gap + $w > $max_w)
            continue;
        if ($i === $n)
        {
            $centre = $left + $used + $gap + $w / 2;
            break;
        }
        $used += $gap + $w;
        $fit++;
    }
    if ($centre === null)
        return '';
    $best = 0;
    $best_d = null;
    for ($c = 0; $c < 12; $c++)
    {
        $kx = $left + $c * (MEL_K_SRCH_KEY + MEL_K_GAP_XS) + MEL_K_SRCH_KEY / 2;
        $d = abs($centre - $kx);
        if ($best_d === null || $d < $best_d)
        {
            $best_d = $d;
            $best = $c;
        }
    }
    return mel_srch_key_id(3, $best);
}

// ENTER on chip $chip ("rc_<n>") of screen $url: its query into the query line (mel_srch_set_query), the search at
// once (mel_srch_launch: cache, background, synchronously with no background; no pause - it is not typing), the
// layout stays, the focus on the kb3 key nearest by x to the chip via plugin_replace_path (the revision of the
// media_url, own sel_state on the key as the jump from a guard). -> the action; null for no such chip, the screen
// anew by invalidate_folders when the chip is not shown (a stale view).
/**
 * @param string $url
 * @param string $chip
 * @param string $lang
 * @return MelAction|null
 */
function mel_srch_chip($url, $chip, $lang)
{
    list($id, $rev) = mel_srch_url_parts($url);
    $n = mel_srch_chip_index($chip);
    if ($n < 0)
        return null;
    if (!isset(MelSrch::$screens[$id]))
        mel_srch_add($id, $rev);
    else
        mel_srch_touch($id);
    $s = &MelSrch::$screens[$id];
    $texts = mel_srch_recent_list();
    if (!isset($texts[$n]))
        return mel_catv_invalidate($url);
    $key = mel_srch_recent_key($texts, $n);
    if ($key === '')
        return mel_catv_invalidate($url);
    $s['idle'] = false;
    mel_srch_set_query($s, $texts[$n]);
    $s['t_last'] = mel_now();
    mel_srch_launch($id, $lang, 'chip');
    return mel_srch_jump($s, $id, $lang, $chip, $key);
}

// POP UP of screen "srch:<id>" (mel_catv_input): on a chip "rc_<n>" of the recent queries one item "Clear recent"
// (cat_srch_clear); on anything else as before (mel_catv_menu: a title of the results its items, a key none). The log:
// the chip id, never its text.
/**
 * @param stdClass $in
 * @param string $from
 * @return MelAction|null
 */
function mel_srch_menu($in, $from)
{
    $item = mel_catv_in($in, 'selected_item_id');
    if ($item === '')
        $item = mel_catv_in($in, 'selected_media_url');
    $n = mel_srch_chip_index($item);
    if ($n >= 0)
    {
        $texts = mel_srch_recent_list();
        if (!isset($texts[$n]))
            return null;
        $lang = mel_catv_lang();
        mel_log("search: POP UP: chip $item");
        return array(
            GuiAction::handler_string_id => SHOW_POPUP_MENU_ACTION_ID,
            GuiAction::data => array(ShowPopupMenuActionData::menu_items => array(array(
                GuiMenuItemDef::caption => mel_tr($lang, 'srch_recent_clear'),
                GuiMenuItemDef::action => mel_input('cat_srch_clear', array('from' => $from))))));
    }
    return mel_catv_menu($in, $from);
}

// cat_srch_clear: the file of the recent queries removed (mel_srch_recent_clear); the view anew without the chips and
// the focus on "A" (k_2_3, own sel_state of the view); the query and its rows stay. -> invalidate_folders of $url.
// The log: no query.
/**
 * @param string $url
 * @return MelAction
 */
function mel_srch_clear($url)
{
    $id = mel_srch_id($url);
    mel_srch_recent_clear();
    if (isset(MelSrch::$screens[$id]))
    {
        $s = &MelSrch::$screens[$id];
        $s['jump'] = 'k_2_3';
        $s['focus'] = 'k_2_3';
        $s['guard'] = '';
        $s['streak'] = 0;
        $s['idle'] = false;
        $s['t_last'] = mel_now();
    }
    return mel_catv_invalidate($url);
}

// The actions of the view of screen $url with the number $view: ENTER on a key or a tile of the results (cat_srch_key),
// the menu, the info panel, the tick of the view timer (cat_srch_tick with the number of the view), the egg keys; a
// change_behaviour of the tick re-arms the view with this map and the screen keys (mel_screen_key_acts).
/**
 * @param string $url
 * @param int $view
 * @return array<string, MelAction>
 */
function mel_srch_acts($url, $view)
{
    $p = array('from' => $url);
    $info = mel_input('cat_info');
    $info[GuiAction::data] = null;
    $tick = mel_input('cat_srch_tick', array('from' => $url, 'view' => strval($view)));
    $tick[GuiAction::data] = null;
    return array(
        GUI_EVENT_KEY_ENTER => mel_input('cat_srch_key', $p, MEL_CARD_DELAY),
        GUI_EVENT_KEY_POPUP_MENU => mel_input('cat_menu', $p),
        GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE => $info,
        GUI_EVENT_TIMER => $tick) + mel_egg_acts();
}

// Applies the cell of key $r, column $c of the layout of state $s to its query $q: a letter or a sign goes to the end
// of the query, "del" removes the last character, "space" adds a space (not at the start, not a second one in a row),
// a switch key changes the layout; the query is at most MEL_CAT_QUERY_MAX characters. false if no such key.
/**
 * @param MelSrchScreen $s
 * @param int $r
 * @param int $c
 * @param string $q
 * @param-out string $q
 * @return bool
 */
function mel_srch_apply_key(&$s, $r, $c, &$q)
{
    $layouts = mel_srch_layouts();
    if (!isset($layouts[$s['layout']][$r - 1][$c]))
        return false;
    $cell = $layouts[$s['layout']][$r - 1][$c];
    if (substr($cell, 0, 3) === 'sw:')
        $s['layout'] = strval(substr($cell, 3));
    else
    {
        $len = mb_strlen($q, 'UTF-8');
        if ($cell === 'del')
            $q = $len > 0 ? mb_substr($q, 0, $len - 1, 'UTF-8') : '';
        elseif ($cell === 'space')
        {
            if ($q !== '' && $len < MEL_CAT_QUERY_MAX && mb_substr($q, $len - 1, 1, 'UTF-8') !== ' ')
                $q .= ' ';
        }
        elseif ($len < MEL_CAT_QUERY_MAX)
            $q .= $cell;
    }
    return true;
}

// The action run_default of key event $event with $post after it (ActionFactory::run_default of the firmware: the
// screen of rows applies the key as its own and then runs $post). The action and the key events are of the r22 API.
/**
 * @param string $event
 * @param MelAction|null $post
 * @return MelAction
 */
function mel_srch_run_default($event, $post)
{
    return array(
        GuiAction::handler_string_id => RUN_DEFAULT_ACTION_ID,
        GuiAction::data => array(
            RunDefaultActionData::event => $event,
            RunDefaultActionData::post_action => $post));
}

// The jump from guard $guard to key $far of the row of screen $id: the revision of its media_url goes up
// (srch:<id>.<rev>), the next view takes own sel_state on the far key; the idle counts anew, the screen is active.
// -> plugin_replace_path (erase_count 1, as probe 8h) of the same screen. In no log: the query, only its length.
/**
 * @param MelSrchScreen $s
 * @param string $id
 * @param string $lang
 * @param string $guard
 * @param string $far
 * @return MelAction
 */
function mel_srch_jump(&$s, $id, $lang, $guard, $far)
{
    $s['rev'] = intval($s['rev']) + 1;
    $s['jump'] = $far;
    if ($s['focus'] !== $far)
        $s['focus'] = $far;
    $s['t_last'] = mel_now();
    $s['idle'] = false;
    $url = 'srch:' . $id . '.' . $s['rev'];
    mel_log(sprintf('search: jump %s -> %s, replace, rev %d, len %d', $guard, $far, $s['rev'],
        mb_strlen($s['q'], 'UTF-8')));
    return mel_replace_act($url, mel_tr($lang, 'cat_search'));
}

// The timer of the views of the screen: MEL_SRCH_TICK_MS, or MEL_SRCH_IDLE_MS in idle, reset on a keypress (one
// timer for the guards, the search and the idle; the poll of the background search joins it).
/**
 * @param MelSrchScreen $s
 * @return array<string, mixed>
 */
function mel_srch_timer($s)
{
    return array(GuiTimerDef::delay_ms => $s['job'] === 0 && $s['idle'] ? MEL_SRCH_IDLE_MS : MEL_SRCH_TICK_MS,
        GuiTimerDef::reset_on_keypress => true);
}

// Gives the view its timer again (change_behaviour with the map of the screen and its keys): the tick of the last view
// keeps coming; in idle (the time of the last action MEL_SRCH_IDLE_AFTER_MS ago) the timer is MEL_SRCH_IDLE_MS long,
// else MEL_SRCH_TICK_MS. The transition to idle is logged once.
/**
 * @param MelSrchScreen $s
 * @param string $url
 * @param float $now
 * @return MelAction
 */
function mel_srch_rearm(&$s, $url, $now)
{
    if ($s['job'] === 0 && !$s['idle'] && ($now - $s['t_last']) * 1000 >= MEL_SRCH_IDLE_AFTER_MS)
    {
        $s['idle'] = true;
        mel_log(sprintf('search: idle, delay %d', MEL_SRCH_IDLE_MS));
    }
    return array(
        GuiAction::handler_string_id => CHANGE_BEHAVIOUR_ACTION_ID,
        GuiAction::data => array(
            ChangeBehaviourActionData::actions => mel_srch_acts($url, intval($s['view'])) +
                mel_screen_key_acts($url),
            ChangeBehaviourActionData::timer => mel_srch_timer($s)));
}

// get_folder_view of screen "srch:<id>" (or "srch:<id>.<rev>" after a jump of the keyboard): the query line, the
// three rows of keys with the invisible guards past their edges, the results under them; the view timer
// ({MEL_SRCH_TICK_MS or MEL_SRCH_IDLE_MS, reset_on_keypress: true} always); sel_state: own on the far key after a jump,
// else the shell sent back (the focus stays on the key), else on "A" (k_2_3). The screen is moved to the end of
// MelSrch::$screens; an unknown id (evicted while in the stack) gets a new empty state with the revision of $media_url.
/**
 * @param string $media_url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_srch_folder_view($media_url, $sel_state)
{
    list($id, $rev) = mel_srch_url_parts($media_url);
    if (!isset(MelSrch::$screens[$id]))
        mel_srch_add($id, $rev);
    else
        mel_srch_touch($id);
    $s = &MelSrch::$screens[$id];
    $s['view']++;
    $view = $s['view'];
    $lang = mel_catv_lang();
    MelCat::$lang = $lang;
    $layouts = mel_srch_layouts();
    $rows = array();
    $rows[] = mel_srch_vgap(MEL_K_GRID_TOP);
    $q = MelKit::in_grid(mel_srch_qitem($s['q'], $s['job'] !== 0, $lang), 'wide', 1, 12, MEL_K_GAP_L + MEL_K_GAP_XS);
    $rows[] = mel_srch_gcomps_row('srch_query', $q['defs'], MEL_K_SRCH_QUERY_H);
    for ($r = 1; $r <= 3; $r++)
    {
        $item = MelKit::in_grid(mel_srch_kb_item($s['layout'], $r, $lang), 'wide', 1, 12, 0);
        $ui = array();
        $ui[] = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => mel_srch_guard_id($r, 'L'),
            GCompItemDef::caption => '', GCompItemDef::icon_url => null);
        foreach ($layouts[$s['layout']][$r - 1] as $c => $cell)
        {
            $ui[] = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => mel_srch_key_id($r, $c),
                GCompItemDef::caption => mel_srch_cell_caption($cell, $lang), GCompItemDef::icon_url => null);
        }
        $ui[] = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => mel_srch_guard_id($r, 'R'),
            GCompItemDef::caption => '', GCompItemDef::icon_url => null);
        $ui_state = array(GCompUiStateDef::items => $ui, GCompUiStateDef::title => null,
            GCompUiStateDef::bg_url => null, GCompUiStateDef::poster_url => null, GCompUiStateDef::view_params => null);
        $h = $r < 3 ? MEL_K_SRCH_KEY + MEL_K_GAP_XS : MEL_K_SRCH_KEY;
        $rows[] = mel_srch_gcomps_row('kb' . $r, $item['defs'], $h, true, $ui_state);
    }
    $rows[] = mel_srch_vgap(MEL_K_GAP_L * 2);
    // The recent queries under the keyboard when the query is shorter than MEL_SRCH_MIN: one GComps row (the heading
    // and the chips); no records - no row. While the query is shorter, there are no result rows.
    if (mb_strlen(mel_cat_query($s['q']), 'UTF-8') < MEL_SRCH_MIN)
    {
        $recent = mel_srch_recent_list();
        $rec = $recent ? mel_srch_recent_row($recent, $lang) : null;
        if ($rec !== null)
            $rows[] = mel_srch_gcomps_row('srch_recent', $rec[0]['defs'], $rec[2], true, $rec[1]);
    }
    $y2 = count($rows);
    $defs = mel_srch_result_defs($s, $lang);
    $rows = array_merge($rows, $defs);
    $rows[] = mel_srch_vgap(MEL_K_GAP_L * 2);
    $url = $media_url;
    $r = mel_catv_pane_r(mel_catv_rows_titles($defs, $url));
    $pane = array(
        PluginRowsPane::rows => $rows,
        'row_dup_map' => null,
        PluginRowsPane::focus => array(
            GCompFocusDef::type => GCOMP_FOCUS_DEFAULT_CUT_IMAGE,
            GCompFocusDef::type2 => GCOMP_FOCUS_DEFAULT_RECT),
        PluginRowsPane::bg => null,
        PluginRowsPane::header_enabled => false,
        PluginRowsPane::single_list_navigation => false,
        PluginRowsPane::initial_focus_header => -1,
        PluginRowsPane::initial_focus_item_id => 'k_2_3',
        PluginRowsPane::initial_focus_row_id => 'kb2',
        PluginRowsPane::horizontal_focus_freedom_factor => 0.89,
        PluginRowsPane::horizontal_focus_end_min_offset => 130,
        PluginRowsPane::vertical_focus_freedom_factor => 0.0,
        PluginRowsPane::vertical_focus_gravity => -0.2,
        PluginRowsPane::vertical_focus_end_min_offset => 50,
        PluginRowsPane::screen_r => array('w' => 1920, 'h' => 1080, 'x' => 0, 'y' => 0),
        PluginRowsPane::screen_y2 => 600,
        PluginRowsPane::min_row_index_for_y2 => $y2,
        PluginRowsPane::info_r => $r['info_r'],
        PluginRowsPane::vod_r => $r['vod_r'],
        PluginRowsPane::up_arrow_dy => 1080,
        PluginRowsPane::regular_item_params_templates => array('common' => mel_catv_item_tpl(array(3, 3, 3, 4))));
    $acts = mel_srch_acts($url, $view);
    if ($s['jump'] !== '')
    {
        $sel = mel_srch_sel($s['jump']);
        $s['jump'] = '';
    }
    else
        $sel = is_string($sel_state) && $sel_state !== '' ? $sel_state : mel_srch_sel('k_2_3');
    $timer = mel_srch_timer($s);
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_ROWS,
        PluginFolderView::data => array(
            PluginRowsFolderView::pane => $pane,
            PluginRowsFolderView::sel_state => $sel,
            PluginRowsFolderView::actions => $acts,
            PluginRowsFolderView::timer => $timer));
}

// ENTER on key $key (k_<row>_<col>, or a guard k_<row>_L/R) of screen $url: a letter or a sign goes to the end of the
// query, "del" removes the last character, "space" adds a space (not at the start, not a second one in a row), a
// switch key changes the layout; the query is at most MEL_CAT_QUERY_MAX characters. ENTER on a guard is the action of
// the target key of the guard (as the tick T: the near key from a poster or a key of another row, the far key round
// the row from an empty focus or a key of the same row; mel_srch_guard_target) and the jump to it (mel_srch_jump).
// When the normalized query (mel_cat_query) changes, the last search and note are dropped; the job on its way is
// kept (let go only if the query becomes shorter than
// MEL_SRCH_MIN), a trailing space keeps them. -> invalidate_folders of
// the screen; null on an unknown key. An unknown screen (evicted while in the stack) gets a new empty state and the
// key works on it.
/**
 * @param string $url
 * @param string $key
 * @param string $lang
 * @return MelAction|null
 */
function mel_srch_key($url, $key, $lang)
{
    list($id, $rev) = mel_srch_url_parts($url);
    $layout = isset(MelSrch::$screens[$id]) ? MelSrch::$screens[$id]['layout'] : 'cyr';
    $parts = mel_srch_key_parts($key, $layout);
    if ($parts === null)
        return null;
    list($r, $c, $side) = $parts;
    $layouts = mel_srch_layouts();
    if (!isset($layouts[$layout]))
        $layout = 'cyr';
    if ($c >= count($layouts[$layout][$r - 1]))
        return null;
    if (!isset(MelSrch::$screens[$id]))
    {
        mel_srch_add($id, $rev);
        mel_log('search: key, screen gone, reset');
    }
    else
        mel_srch_touch($id);
    $s = &MelSrch::$screens[$id];
    $was_idle = $s['idle'];
    $far = '';
    if ($side !== '')
    {
        // ENTER on a guard goes to the same key as the tick of the guard (T): the near key from a poster or a key of
        // another row, the far key round the row from an empty focus or a key of the same row.
        list($c, $far) = mel_srch_guard_target($r, $side, $layout, $s['focus']);
    }
    $s['guard'] = '';
    $s['streak'] = 0;
    $s['idle'] = false;
    $s['t_last'] = mel_now();
    $q = $s['q'];
    if (!mel_srch_apply_key($s, $r, $c, $q))
        return null;
    mel_srch_set_query($s, $q);
    $s['focus'] = $far === '' ? $key : $far;
    mel_log(sprintf('search: key, len %d, layout %s, view %d', mb_strlen($s['q'], 'UTF-8'), $s['layout'],
        $s['view']));
    if ($was_idle)
        mel_log('search: active after key');
    if ($far === '')
        return mel_catv_invalidate($url);
    return mel_srch_jump($s, $id, $lang, $key, $far);
}

// The tick of the view timer of screen $url from view $in->view: of an older view - null; an unknown screen (evicted
// while in the stack) gets a new empty state and invalidate_folders; a job of the screen on its way (mel_srch_bg_poll,
// by the query of the job): wait - the timer again (a dead sid of the screen invalidates with "Ищу…" and no old
// rows), a reply - the results taken into the screen by their own query, null (past MEL_SRCH_BG_DEAD_S the background
// died) - the query of the screen synchronously, with no background not before MEL_SRCH_SYNC_PAUSE_MS since the last
// action (the pause holds a death of a job of the same query too); when a new letter came while the job was on its
// way, the reply of the job of the older query goes to the screen at once (its rows; an empty answer or an error of
// the older query is not shown, the previous rows stay) and the query of the screen starts in the same tick (the
// cache at once or its own job - one job in flight); the sid of the screen gone from MelCat::$searches - the marks
// dropped and the same query searches again: at once with the background or an answer in the cache, with no
// background and no answer in the cache not before MEL_SRCH_SYNC_PAUSE_MS since the last action; a tick on a guard
// jumps: run_default to the target key of the row (the near key from a poster or a key of another row, the far key
// round the row), the next tick on a guard of the same row (either side, no key focused between them)
// plugin_replace_path to the target key of the first guard of the row (the side of the repeat does not change it), at
// most MEL_SRCH_JUMP_MAX attempts in a row from the row (then the timer again, no jump; the limit is logged once; a
// changed state jumps with replace_path at once, a job on its way goes on, the view invalidated with "Ищу…" and no
// old rows); the focus moved since the previous tick - the idle counts from now; a short query - the old search
// dropped and invalidate_folders; the query to search (not searched yet, no job on its way) - mel_srch_launch at
// once with the background or the answer in the cache, with no background and no answer in the cache not before
// MEL_SRCH_SYNC_PAUSE_MS since the last action (only the timer again); else the view timer again (change_behaviour,
// less often in idle without a job).
/**
 * @param string $url
 * @param stdClass $in
 * @param string $lang
 * @return MelAction|null
 */
function mel_srch_tick($url, $in, $lang)
{
    list($id, $rev) = mel_srch_url_parts($url);
    $view_in = intval(mel_catv_in($in, 'view'));
    if (!isset(MelSrch::$screens[$id]))
    {
        mel_srch_add($id, $rev);
        mel_log(sprintf('search: tick, screen gone, reset, view %d', $view_in));
        return mel_catv_invalidate($url);
    }
    mel_srch_touch($id);
    $s = &MelSrch::$screens[$id];
    if ($view_in !== intval($s['view']))
    {
        mel_log(sprintf('search: tick stale view %s of %d, skipped', mel_catv_in($in, 'view'), $s['view']));
        return null;
    }
    $now = mel_now();
    $item = mel_catv_in($in, 'selected_item_id');
    $force = false;
    $changed = false;
    // The sid of the screen is gone from MelCat::$searches: the marks are dropped; the same query searches again
    // below, with no background and no answer in the cache not before the pause MEL_SRCH_SYNC_PAUSE_MS after the
    // last action.
    if ($s['sid'] !== '' && !isset(MelCat::$searches[$s['sid']]))
    {
        mel_srch_drop_sid($s);
        $s['searched'] = '';
        $force = true;
    }
    $q_now = mel_cat_query($s['q']);
    $sync_defer = false;
    if ($s['job'] !== 0)
    {
        $job_q = $s['job_q'] !== '' ? $s['job_q'] : $q_now;
        $poll = mel_srch_bg_poll(intval($s['job']), $job_q, $lang);
        if ($poll === 'wait')
        {
            if ($force)
                $changed = true;
        }
        else
        {
            $s['job'] = 0;
            $s['job_q'] = '';
            $changed = true;
            if ($poll === null)
            {
                if (mel_srch_sync_wait($s, $q_now, $lang, $now))
                    $sync_defer = true;
                else
                    mel_srch_search($id, $lang, 'tick');
            }
            elseif ($job_q === $q_now)
                mel_srch_apply($id, $lang, $poll, 'bg', $job_q);
            else
            {
                if (mel_srch_found_has_rows($poll))
                    mel_srch_apply($id, $lang, $poll, 'bg', $job_q);
                if (mb_strlen($q_now, 'UTF-8') >= MEL_SRCH_MIN && $s['searched'] !== $q_now)
                {
                    if (mel_srch_sync_wait($s, $q_now, $lang, $now))
                        $sync_defer = true;
                    else
                        mel_srch_launch($id, $lang, 'tick');
                }
            }
        }
        if ($changed)
        {
            if (!$sync_defer)
                $s['t_last'] = $now;
            $s['idle'] = false;
        }
    }
    $parts = mel_srch_key_parts($item, $s['layout']);
    if ($parts !== null && $parts[2] !== '')
    {
        $r = $parts[0];
        $same_row = mel_srch_guard_row($s['guard']) === $r;
        if ($same_row && $s['streak'] >= MEL_SRCH_JUMP_MAX)
        {
            if (mel_srch_guard_row($s['focus']) !== $r)
                mel_log(sprintf('search: jump limit, %d in a row from %s, skipped', $s['streak'], $item));
            $s['focus'] = $item;
            if ($changed)
                return mel_catv_invalidate($url);
            return mel_srch_rearm($s, $url, $now);
        }
        // T: the focus came from a poster or a key of another row - to the near key of the row; empty or a key of
        // the same row - round the keyboard. A repeat on the other side of the row keeps the side and the target of
        // the first guard of the row ($s['guard']) and does not overwrite it: the focus stays on the starting key of
        // the jumped row, the row goes round by one step.
        $side = $same_row ? substr($s['guard'], -1) : $parts[2];
        list(, $target, $to_near) = mel_srch_guard_target($r, $side, $s['layout'], $s['focus']);
        if (!$same_row && !$changed)
        {
            // The first tick on a guard row moves the focus with run_default in the same rows fragment: the scroll of
            // the result rows stays. The next tick on a guard of the same row (either side) rolls back to
            // plugin_replace_path below.
            $s['guard'] = $item;
            $s['streak'] = 1;
            $s['t_last'] = $now;
            $s['idle'] = false;
            mel_log(sprintf('search: jump %s -> %s, run_default, len %d', $item, $target,
                mb_strlen($s['q'], 'UTF-8')));
            $post = mel_srch_rearm($s, $url, $now);
            if ($to_near)
                return mel_srch_run_default($parts[2] === 'R' ? GUI_EVENT_KEY_LEFT : GUI_EVENT_KEY_RIGHT, $post);
            if ($parts[2] === 'R')
                return mel_srch_run_default(GUI_EVENT_KEY_REW, mel_srch_run_default(GUI_EVENT_KEY_RIGHT, $post));
            return mel_srch_run_default(GUI_EVENT_KEY_FWD, mel_srch_run_default(GUI_EVENT_KEY_LEFT, $post));
        }
        $s['streak'] = $same_row ? $s['streak'] + 1 : 1;
        if (!$same_row)
            $s['guard'] = $item;
        return mel_srch_jump($s, $id, $lang, $item, $target);
    }
    if ($s['guard'] !== '')
    {
        $s['guard'] = '';
        $s['streak'] = 0;
    }
    if ($item !== '' && $s['focus'] !== '' && $s['focus'] !== $item)
    {
        $was_idle = $s['idle'];
        $s['focus'] = $item;
        $s['t_last'] = $now;
        $s['idle'] = false;
        if ($was_idle)
            mel_log('search: active, focus changed');
    }
    elseif ($item !== '')
        $s['focus'] = $item;
    if ($s['job'] !== 0)
        return $changed ? mel_catv_invalidate($url) : mel_srch_rearm($s, $url, $now);
    $q = mel_cat_query($s['q']);
    if (mb_strlen($q, 'UTF-8') < MEL_SRCH_MIN)
    {
        if (mel_srch_short($s, 'tick'))
            $changed = true;
    }
    elseif ($s['searched'] !== $q)
    {
        // Also after the dropped sid: with no background and no answer in the cache the synchronous search waits for
        // the pause after the last action.
        if (!mel_srch_sync_wait($s, $q, $lang, $now))
        {
            $s['idle'] = false;
            mel_srch_launch($id, $lang, 'tick');
            $changed = true;
        }
    }
    if ($changed)
        return mel_catv_invalidate($url);
    return mel_srch_rearm($s, $url, $now);
}

// Input of the screen: cat_srch_key (a key or a guard k_*, a chip rc_<n> of the recent queries, or a tile of the
// results as ENTER of the catalog: the query is remembered when a tile opens its card, not on "Show all", a key or a
// chip), cat_srch_tick, cat_srch_clear (the recent queries cleared). A key of an unknown screen (evicted while in the
// stack) gets a new empty state (mel_srch_key).
/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_srch_input($in, $control)
{
    $from = mel_catv_in($in, 'from');
    if (strpos($from, 'srch:') !== 0)
        return null;
    if ($control === 'cat_srch_key')
    {
        $key = mel_catv_in($in, 'selected_item_id');
        $id = mel_srch_id($from);
        $layout = isset(MelSrch::$screens[$id]) ? MelSrch::$screens[$id]['layout'] : 'cyr';
        if (mel_srch_key_parts($key, $layout) !== null)
            return mel_srch_key($from, $key, mel_catv_lang());
        if (mel_srch_chip_index($key) >= 0)
            return mel_srch_chip($from, $key, mel_catv_lang());
        $tile = mel_catv_tile_of($key, $from) !== null;
        $a = mel_catv_enter($in);
        if ($tile && $a !== null && (!isset($a[GuiAction::handler_string_id]) ||
            $a[GuiAction::handler_string_id] !== PLUGIN_SHOW_ERROR_ACTION_ID))
        {
            if (isset(MelSrch::$screens[$id]))
                mel_srch_recent_add(MelSrch::$screens[$id]['q']);
        }
        return $a;
    }
    if ($control === 'cat_srch_tick')
        return mel_srch_tick($from, $in, mel_catv_lang());
    if ($control === 'cat_srch_clear')
        return mel_srch_clear($from);
    return null;
}

// Whether screen "srch:<id>" (or "srch:<id>.<rev>") has more than one result row (the strip of the row titles of the
// info panel, as mel_catv_key_titles of a "cat_search:<id>").
/**
 * @param string $url
 * @return bool
 */
function mel_srch_titles($url)
{
    $id = mel_srch_id($url);
    $sid = isset(MelSrch::$screens[$id]) ? MelSrch::$screens[$id]['sid'] : '';
    $groups = 0;
    foreach (isset(MelCat::$searches[$sid]) ? MelCat::$searches[$sid] : array() as $rid)
        $groups += isset(MelCat::$lists[$rid]) ? 1 : 0;
    return $groups > 1;
}
