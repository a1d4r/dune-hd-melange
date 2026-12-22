<?php
// The screen "Show all" of the catalog (view_catalog.php): its listing and rows (r25), the grid of r24 and its pages
// (mel_catv_range_op of get_regular_folder_items), the tick and the open of its address. Needs view_catalog.php,
// lists.php (mel_lines_view, mel_expired_item), catalog.php, library.php, view_my_list.php, egg.php, main.php.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon.

// The listing of a screen "Show all" ("cat_grid:<rid>", of a search "cat_grid:<rid>:<id of
// the search>"), or null: a search no more in memory (it goes with its screen, MEL_CATV_SEARCHES) gets nothing. $anew:
// a row of the manifest not in memory gets a new listing, from the first page on, and so does a
// listing restored from a copy older than MEL_CAT_FRESH (mel_catv_list_restore): a first page
// hours old would begin the grid, the titles gone from a row of trends since then missing in it;
// its tiles stay to the screen it came from (MelCat::$on_screen). Not $anew, for the rows of a
// screen already shown (the listing anew may differ): the listing in memory, else restored.
/**
 * @param string $url
 * @param bool $anew
 * @return MelCatList|null
 */
function mel_catv_all_list($url, $anew)
{
    $p = explode(':', strval(substr($url, strlen('cat_grid:'))));
    $rid = $p[0];
    $list = isset(MelCat::$lists[$rid]) ? MelCat::$lists[$rid] : null;
    if (count($p) === 2)
        return isset(MelCat::$searches[$p[1]]) && in_array($rid, MelCat::$searches[$p[1]], true) ? $list : null;
    if (count($p) > 2 || ($list && isset($list['st']['row']['q'])))
        return null;
    if (!$anew)
        return $list ? $list : mel_catv_list_restore($rid);
    if ($list && !empty($list['restored']) && !mel_cat_state_fresh($list['st']))
    {
        mel_catv_on_screen_add($rid, $list['tiles']);
        $list = null;
    }
    if ($list)
        return $list;
    $row = mel_catv_row_by_rid($rid);
    if (!$row)
        return null;
    MelCat::$lists[$rid] = mel_catv_list(mel_cat_row_state($row), array(), false);
    return MelCat::$lists[$rid];
}

// Listing $list of $rid, a row of the search screen (srch), before its "Show all" is built: a title once
// (mel_srch_uniq; two tiles of the suggestions known for one title by a next page, mel_srch_merge_next). Not while the pages
// go on: the shell counts the tiles by their places. The tiles taken out stay for the screens built before.
/**
 * @param MelCatList $list
 * @param string $rid
 * @param-out MelCatList $list
 * @return void
 */
function mel_catv_all_uniq(&$list, $rid)
{
    if (!isset($list['st']['row']['srch']))
        return;
    $tiles = mel_srch_uniq($list['tiles']);
    mel_catv_on_screen_add($rid, array_diff_key($list['tiles'], $tiles));
    $list['tiles'] = $tiles;
    MelCat::$lists[$rid] = $list;
}

// The items of the grid from $from on, by their place in all the tiles so far: the shell
// counts from_ndx itself and a reply may be shorter than it thinks. No listing in memory:
// a new one, from the first page to $from. A failure: what there is; with nothing, the
// list ends for now, so the shell does not ask in a loop. ENTER on "Show all" goes on from
// there. Out of time with nothing, only repeats so far: more to come; such a call took all
// of MEL_CATV_GRID_S, so it is no fast loop.
/**
 * @param string $url
 * @param int $from
 * @return array<string, mixed>
 */
function mel_catv_range($url, $from)
{
    $list = mel_catv_all_list($url, true);
    $items = array();
    $more = false;
    if ($list)
    {
        $rid = mel_catv_rid($list['st']['row']);
        if ($from === 0)
            mel_catv_all_uniq($list, $rid);
        $out_of_time = mel_catv_fill($list, $rid, $from + 1, MEL_CATV_GRID_S, mel_now()) === 'out of time';
        $lang = mel_catv_ui_lang();
        foreach (array_slice($list['tiles'], $from, MEL_CATV_GRID_PORTION, true) as $k => $t)
            $items[] = mel_catv_grid_item($rid, $t, $lang, strval($k));
        $more = $items ? $list['st']['end'] === '' || count($list['tiles']) > $from + count($items) : $out_of_time;
    }
    return array(
        PluginRegularFolderRange::total => $from + count($items),
        PluginRegularFolderRange::more_items_available => $more,
        PluginRegularFolderRange::from_ndx => $from,
        PluginRegularFolderRange::count => count($items),
        PluginRegularFolderRange::items => $items);
}

// get_regular_folder_items: only the grid has more pages.
/**
 * @param string $media_url
 * @param int $from
 * @return array<string, mixed>|null
 */
function mel_catv_range_op($media_url, $from)
{
    return strpos($media_url, 'cat_grid:') === 0 ? mel_catv_range($media_url, $from) : null;
}

/**
 * @param string $url
 * @return array<string, mixed>
 */
function mel_catv_grid_view($url)
{
    $range = mel_catv_range($url, 0);
    if (!$range[PluginRegularFolderRange::items])
    {
        mel_log('catalog: grid: nothing to show');
        return mel_lines_view(array(mel_expired_item()));
    }
    return mel_catv_grid_pane($range, mel_egg_acts(array(GUI_EVENT_KEY_ENTER => mel_input('cat_enter'))));
}

// --- r25 "Show all": as the expanded row of the Dune (movies/movie_list_screen.php), rows
// "row<k>" of 9 with the info panel, all of them in the view; the shell asks for the tiles.

// The end of the listing for "Show all": known, or past the last row the screen has.
/**
 * @param MelCatList $list
 * @return bool
 */
function mel_catv_all_end($list)
{
    return $list['st']['end'] !== '' || count($list['tiles']) >= MEL_CATV_ALL_COLS * MEL_CATV_ALL_ROWS;
}

// r24 has neither get_folder_rows nor dup rows: the grid there.
/**
 * @return bool
 */
function mel_catv_all_ok()
{
    return defined('PLUGIN_OP_GET_FOLDER_ROWS') && defined('PLUGIN_ROW_TYPE_DUP') && defined('PLUGIN_ROW_OPT_LOADING') &&
        defined('PLUGIN_ROW_OPT_OPTIMIZE_INVISIBLE');
}

// A row as add_row of movie_list_screen.php r25 makes it: no title, one group.
/**
 * @param string $id
 * @param list<array<string, mixed>> $items
 * @param int $options
 * @return array<string, mixed>
 */
function mel_catv_all_def($id, $items, $options = 0)
{
    return array(
        PluginRow::type => PLUGIN_ROW_TYPE_REGULAR,
        PluginRow::id => $id,
        PluginRow::data => array(
            PluginRegularRow::items => $items,
            PluginRegularRow::item_params_template_id => 'common',
            PluginRegularRow::width => 1920,
            PluginRegularRow::left_padding => 90,
            PluginRegularRow::inactive_left_padding => 120,
            PluginRegularRow::right_padding => 120,
            PluginRegularRow::hide_captions => false,
            PluginRegularRow::hide_icons => false),
        PluginRow::group_id => 'all',
        PluginRow::height => 302,
        PluginRow::inactive_height => -1,
        PluginRow::focusable => true,
        PluginRow::options => $options);
}

// Row $k: the tiles 9k..9k+8 of the listing, fewer at its end, none past it. The listing only
// grows at its end, without repeats, so a row once shown never changes. The ids of the
// tiles are those of the rows of the catalog: the panel and ENTER work the same.
/**
 * @param string $rid
 * @param int $k
 * @param MelCatList $list
 * @return array<string, mixed>
 */
function mel_catv_all_row($rid, $k, $list)
{
    $items = array();
    mel_lib_tile_start();
    foreach (array_slice($list['tiles'], MEL_CATV_ALL_COLS * $k, MEL_CATV_ALL_COLS, true) as $key => $t)
        $items[] = mel_catv_title_item($rid, $t, strval($key));
    return mel_catv_all_def("row$k", $items);
}

// A row to ask for, a copy of "ld" of row_dup_map; the type a literal, the r24 API has no such constant.
/**
 * @param int $k
 * @return array<string, mixed>
 */
function mel_catv_all_stub($k)
{
    return array(
        PluginRow::type => 'row_dup',
        PluginRow::data => 'ld',
        PluginRow::id => "row$k",
        PluginRow::options => mel_catv_loading_flag() | (defined('PLUGIN_ROW_OPT_OPTIMIZE_INVISIBLE') ? PLUGIN_ROW_OPT_OPTIMIZE_INVISIBLE : 0));
}

// The view of "Show all" $url (or "Продолжить", "Мой список": mel_mlv_tick) again with its timer in $ms:
// change_behaviour by mel_catv_again_act (its actions whole with the tick and the Fav and search keys).
/**
 * @param string $url
 * @param int $ms
 * @return MelAction
 */
function mel_catv_all_again($url, $ms)
{
    return mel_catv_again_act($url, $ms);
}

// The actions of "Show all"; with a timer ($tick: of the stubs, or of "Продолжить", "Мой список"), its tick too.
/**
 * @param string $url
 * @param bool $tick
 * @return array<string, MelAction>
 */
function mel_catv_all_actions($url, $tick)
{
    $actions = mel_catv_actions($url);
    if ($tick)
        $actions[GUI_EVENT_TIMER] = mel_catv_tick($url);
    return $actions;
}

// The screen of the rows $rows: the pane of get_rows_pane of movie_list_screen.php r25, the
// panel and the template of the catalog. $dup: row_dup_map, null without stubs. $timer_ms: its timer in that many ms
// (of the stubs MEL_CATV_ALL_TICK_MS; "Продолжить", "Мой список": mel_mlv_view), 0 none.
/**
 * @param list<array<string, mixed>> $rows
 * @param array<string, array<string, mixed>>|null $dup
 * @param mixed $sel_state
 * @param string $url
 * @param int $timer_ms
 * @return array<string, mixed>
 */
function mel_catv_all_pane($rows, $dup, $sel_state, $url, $timer_ms = 0)
{
    array_unshift($rows, array(PluginRow::type => PLUGIN_ROW_TYPE_VGAP, PluginRow::height => 20, PluginRow::id => 'top_vgap'));
    $r = mel_catv_pane_r(false);
    $pane = array(
        PluginRowsPane::rows => $rows,
        'row_dup_map' => $dup,
        PluginRowsPane::focus => array(
            GCompFocusDef::type => GCOMP_FOCUS_DEFAULT_CUT_IMAGE,
            GCompFocusDef::type2 => GCOMP_FOCUS_DEFAULT_RECT),
        PluginRowsPane::bg => null,
        PluginRowsPane::header_enabled => false,
        PluginRowsPane::single_list_navigation => true,
        PluginRowsPane::initial_focus_header => -1,
        PluginRowsPane::initial_focus_item_id => null,
        PluginRowsPane::initial_focus_row_id => null,
        PluginRowsPane::horizontal_focus_freedom_factor => 0.84,
        PluginRowsPane::horizontal_focus_end_min_offset => 0,
        PluginRowsPane::vertical_focus_freedom_factor => 0.0,
        PluginRowsPane::vertical_focus_gravity => -0.6,
        PluginRowsPane::vertical_focus_end_min_offset => 50,
        PluginRowsPane::screen_r => array('w' => 1920, 'h' => 1080, 'x' => 0, 'y' => 0),
        PluginRowsPane::screen_y2 => 600,
        PluginRowsPane::min_row_index_for_y2 => 0,
        PluginRowsPane::info_r => $r['info_r'],
        PluginRowsPane::vod_r => $r['vod_r'],
        PluginRowsPane::up_arrow_dy => 0,
        PluginRowsPane::regular_item_params_templates => array('common' => mel_catv_item_tpl(array(8, 4, 4, 6))));
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_ROWS,
        PluginFolderView::data => array(
            PluginRowsFolderView::pane => $pane,
            PluginRowsFolderView::sel_state => is_string($sel_state) && $sel_state !== '' ? $sel_state : null,
            PluginRowsFolderView::actions => mel_catv_all_actions($url, $timer_ms > 0),
            PluginRowsFolderView::timer => $timer_ms > 0 ? array(GuiTimerDef::delay_ms => $timer_ms) : null));
}

// The screen "Show all" (mel_catv_all_list). Its first row is never flagged (a flagged
// first row covered the rows under it, 0.50.0) and never changes: the end not known, it is
// filled to 9 tiles here, in MEL_CATV_GRID_S. The end known: its rows only, the last one
// short. Else the full rows in memory, then stubs up to MEL_CATV_ALL_ROWS, and the timer. No
// tile at all: one tile "empty"; the first row not filled: its tiles and "did not load", ENTER
// on it opens the screen anew. After a failure of get_folder_rows (mel_catv_all_rows) the same
// from memory, its full rows and "did not load", no stubs, no timer: no request till ENTER on it.
/**
 * @param string $url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_catv_all_view($url, $sel_state)
{
    $start = mel_now();
    $lang = mel_catv_lang();
    MelCat::$lang = $lang;
    $list = mel_catv_all_list($url, true);
    if (!$list)
    {
        mel_log('catalog: show all: nothing to show');
        return mel_lines_view(array(mel_expired_item()));
    }
    $rid = mel_catv_rid($list['st']['row']);
    mel_catv_all_uniq($list, $rid);
    $failed = isset(MelCat::$all_failed[$rid]);
    if (!$failed)
        mel_catv_fill($list, $rid, MEL_CATV_ALL_COLS, MEL_CATV_GRID_S, $start);
    $n = count($list['tiles']);
    $end = mel_catv_all_end($list);
    $rows = array();
    $dup = null;
    if ($n === 0 && $end)
    {
        $row = mel_catv_all_row($rid, 0, $list);
        $row[PluginRow::data][PluginRegularRow::items][] = mel_catv_note_item($rid, 'cat_row_empty', $lang);
        $rows[] = $row;
    }
    else if ($end)
    {
        for ($k = 0; $k < min(MEL_CATV_ALL_ROWS, intval(ceil($n / MEL_CATV_ALL_COLS))); $k++)
            $rows[] = mel_catv_all_row($rid, $k, $list);
    }
    else if ($failed || $n < MEL_CATV_ALL_COLS)
    {
        // "Did not load" after the last tile, a new row after a full one.
        $full = intval($n / MEL_CATV_ALL_COLS);
        for ($k = 0; $k <= $full; $k++)
            $rows[] = mel_catv_all_row($rid, $k, $list);
        $rows[$full][PluginRow::data][PluginRegularRow::items][] = mel_catv_note_item($rid, 'cat_row_failed', $lang);
    }
    else
    {
        $full = intval($n / MEL_CATV_ALL_COLS);
        for ($k = 0; $k < MEL_CATV_ALL_ROWS; $k++)
            $rows[] = $k < $full ? mel_catv_all_row($rid, $k, $list) : mel_catv_all_stub($k);
        // As add_loading_movie_ritem of movie_helper.php r25: no caption.
        $items = array();
        for ($j = 0; $j < MEL_CATV_ALL_COLS; $j++)
            $items[] = array(PluginRegularItem::id => ".$j", PluginRegularItem::icon_url => MEL_CATV_ICONS . 'loading_movie_poster_noalpha.png');
        // The shell puts the id of the dup row before the ids of its tiles: "row<k>.<j>".
        $dup = array('ld' => mel_catv_all_def('loading', $items, mel_catv_loading_flag()));
    }
    if ($dup)
    {
        MelCat::$all_stubs[$rid] = true;
        // The ticks of this screen from #1 in the log.
        MelCat::$all_ticks = 0;
        MelCat::$all_tick_last = '';
    }
    else
        unset(MelCat::$all_stubs[$rid]);
    mel_log(sprintf('catalog: show all: %d tiles, %d rows%s, %.0f ms', $n, count($rows), $end ? ', the end' : ($failed ? ', failed' : ''),
        (mel_now() - $start) * 1000));
    return mel_catv_all_pane($rows, $dup, $sel_state, $url, $dup !== null ? MEL_CATV_ALL_TICK_MS : 0);
}

// get_folder_rows of "Show all": the rows asked that are full; once the end is known also the
// last short row and 0 tiles for every row past it, asked or not, in every reply (the shell
// throws away a reply it cancelled; it does not draw a row of 0 tiles). Before that the next
// pages, in MEL_CATV_ROW_S, up to the row after the first one asked and MEL_CATV_ALL_AHEAD tiles
// more, not to the last one: the opening asks row1..row11 at once, the rest of them the shell
// asks again by itself in a few ms, the screen below the first row is not empty for seconds. The
// listing goes to memory page by page, so a repeat of a cancelled call is at once. No row asked
// filled (a failure, out of time): "did not load" after the last tile and the rows past it closed
// as at the end, in every reply until the view anew; no request till then. Never an empty
// reply: the shell would ask again at once. php_server restarted: the listing goes on from the copy
// of the first page (mel_catv_all_list); no listing (no copy, a search out of memory): 0 tiles from
// the first row asked on; an id not of a row of the screen: 0 tiles with that id.
/**
 * @param string $url
 * @param array<mixed> $ids
 * @return non-empty-list<array<string, mixed>>
 */
function mel_catv_all_rows($url, $ids)
{
    $start = mel_now();
    $list = mel_catv_all_list($url, false);
    // Restored from a copy older than MEL_CAT_STATE_TTL: mel_cat_more would begin it anew, its first page
    // after the tiles on the screen, the titles again. As with no listing.
    if ($list && !empty($list['restored']) && mel_cat_expired($list['st']))
        $list = null;
    $asked = array();
    $bad = array();
    foreach ($ids as $id)
    {
        if (!is_string($id))
            continue;
        if (preg_match('/^row([0-9]{1,3})$/D', $id, $m) && intval($m[1]) < MEL_CATV_ALL_ROWS)
            $asked[] = intval($m[1]);
        else
            $bad[] = mel_catv_all_def($id, array());
    }
    $out = array();
    if (!$list)
    {
        mel_log('catalog: show all: rows: no listing');
        for ($k = $asked ? min($asked) : MEL_CATV_ALL_ROWS; $k < MEL_CATV_ALL_ROWS; $k++)
            $out[] = mel_catv_all_def("row$k", array());
    }
    else
    {
        $rid = mel_catv_rid($list['st']['row']);
        $cap = MEL_CATV_ALL_COLS * MEL_CATV_ALL_ROWS;
        $want = $asked ? min($cap, MEL_CATV_ALL_COLS * (min($asked) + 2) + MEL_CATV_ALL_AHEAD) : 0;
        $was = count($list['tiles']);
        $failed = isset(MelCat::$all_failed[$rid]);
        $err = $failed ? '' : mel_catv_fill($list, $rid, $want, MEL_CATV_ROW_S, $start);
        $n = count($list['tiles']);
        $end = mel_catv_all_end($list);
        foreach ($asked as $k)
        {
            if ($end || MEL_CATV_ALL_COLS * ($k + 1) <= $n)
                $out[] = mel_catv_all_row($rid, $k, $list);
        }
        if (!$end && !$failed && $asked && !$out)
        {
            $failed = true;
            MelCat::$all_failed[$rid] = true;
            mel_log(sprintf('catalog: show all: rows: failed (%s), %d tiles', $err, $n));
        }
        if ($end || $failed)
        {
            $full = intval($n / MEL_CATV_ALL_COLS);
            for ($k = $full; $k < MEL_CATV_ALL_ROWS; $k++)
            {
                if (in_array($k, $asked, true) && $end)
                    continue;
                $row = mel_catv_all_row($rid, $k, $list);
                if ($failed && $k === $full)
                    $row[PluginRow::data][PluginRegularRow::items][] = mel_catv_note_item($rid, 'cat_row_failed', mel_catv_ui_lang());
                $out[] = $row;
            }
        }
        if ($n > $was)
            mel_log(sprintf('catalog: show all: rows: %d tiles, %d new%s, %.0f ms', $n, $n - $was, $end ? ', the end' : '',
                (mel_now() - $start) * 1000));
    }
    $out = array_merge($out, $bad);
    // No id at all: a row the screen does not have, the shell drops it.
    return $out ? $out : array(mel_catv_all_def('none', array()));
}

// The tick of the timer of "Show all" $url, memory only. The view of stubs and the end known or
// a failure (its tail closed, the focus on a stub lost): the view anew without stubs and timer;
// else the timer again (update_next_movie of main_entry_handler.php r25). No listing or stubs:
// no more ticks. The log: only a tick that gives other than the last one.
/**
 * @param string $url
 * @return MelAction|null
 */
function mel_catv_all_tick($url)
{
    $n = ++MelCat::$all_ticks;
    $list = mel_catv_all_list($url, false);
    $act = null;
    $rid = $list ? mel_catv_rid($list['st']['row']) : '';
    if (!$list || !isset(MelCat::$all_stubs[$rid]))
    {
        $what = 'null';
        $why = $list ? 'no stubs' : 'no listing';
    }
    else
    {
        $tiles = count($list['tiles']);
        $end = mel_catv_all_end($list);
        $failed = isset(MelCat::$all_failed[$rid]);
        $why = ($end ? 'the end, ' : ($failed ? 'failed, ' : '')) . "$tiles tiles";
        if ($end || $failed)
        {
            $what = 'invalidate';
            $act = mel_catv_invalidate($url);
        }
        else
        {
            $what = 'change_behaviour';
            $act = mel_catv_all_again($url, MEL_CATV_ALL_TICK_MS);
        }
    }
    if ($what !== MelCat::$all_tick_last)
        mel_log("catalog: show all: tick #$n: $why, $what");
    MelCat::$all_tick_last = $what;
    return $act;
}

// Opens the screen "Show all" $url (mel_catv_more_url), named after its row.
/**
 * @param string $url
 * @return MelAction
 */
function mel_catv_all_open($url)
{
    $list = mel_catv_all_list($url, false);
    return mel_catv_open_act($url, $list ? $list['st']['row']['name'] : mel_tr(mel_catv_lang(), 'cat_title'));
}
